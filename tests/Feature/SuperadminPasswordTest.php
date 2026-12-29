<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class SuperadminPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_disabled_and_retired_superadmins_cannot_sign_in_or_be_suggested_by_admin_login(): void
    {
        $password = Str::password(24);
        $disabled = User::factory()->create(['role' => 'superadmin', 'is_active' => false, 'password' => $password]);
        $retired = User::factory()->create(['role' => 'superadmin', 'is_active' => true, 'password' => $password]);
        $retired->delete();

        foreach ([$disabled, $retired] as $user) {
            $credentials = ['email' => $user->email, 'password' => $password];
            $this->post(route('superadmin.login.post'), $credentials)->assertSessionHasErrors('email');
            $this->assertGuest();
            $this->postJson(route('admin.verifyEmail'), ['email' => $user->email])
                ->assertJson(['success' => false, 'message' => 'No admin account found with this email.']);
            $this->post(route('admin.login.post'), $credentials)
                ->assertSessionHasErrors(['email' => 'No admin account found with this email.']);
        }
    }

    public function test_only_superadmins_have_the_entry_and_can_access_either_route(): void
    {
        $page = route('superadmin.site-admin');
        $update = route('superadmin.password.update');
        $this->getJson($page)->assertUnauthorized();
        $this->putJson($update)->assertUnauthorized();

        foreach (['admin', 'judge'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->get(route('results.index'))->assertOk()->assertDontSee($page);
            $this->get($page)->assertForbidden();
            $this->put($update)->assertForbidden();
        }

        $this->actingAs(User::factory()->create(['role' => 'superadmin']));
        $this->get(route('results.index'))->assertOk()->assertSee($page);
        $this->get($page)->assertOk()->assertSee('Change Password')->assertSee($update);
    }

    public function test_validation_does_not_change_the_account_or_flash_passwords(): void
    {
        $current = Str::password(24);
        $new = Str::password(24);
        $admin = User::factory()->create(['role' => 'superadmin', 'password' => $current]);
        $this->actingAs($admin)->from(route('superadmin.site-admin'));
        $oversized = str_repeat('ñ', 37);
        foreach ([
            [Str::password(24), $new, $new, 'current_password'],
            [$current, $new, Str::password(24), 'password_confirmation'],
            [$current, $current, $current, 'password'],
            [$current, 'short', 'short', 'password'],
            [$current, $oversized, $oversized, 'password'],
        ] as [$old, $password, $confirmation, $field]) {
            $this->put(route('superadmin.password.update'), [
                'current_password' => $old,
                'password' => $password,
                'password_confirmation' => $confirmation,
            ])->assertRedirectToRoute('superadmin.site-admin')->assertSessionHasErrors($field)
                ->assertSessionMissing('_old_input.current_password')
                ->assertSessionMissing('_old_input.password')
                ->assertSessionMissing('_old_input.password_confirmation');
        }

        $this->putJson(route('superadmin.password.update'))->assertTooManyRequests();
        $this->put(route('superadmin.password.update'))
            ->assertRedirectToRoute('superadmin.site-admin')
            ->assertSessionHasErrors(['current_password' => 'Too many attempts. Wait a minute and try again.']);
        $this->assertSame($admin->password, $admin->fresh()->password);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_change_is_scoped_to_the_signed_in_account_and_revokes_its_other_logins(): void
    {
        config(['session.driver' => 'database']);
        $current = Str::password(24);
        $new = Str::password(32);
        $admin = User::factory()->create(['role' => 'superadmin', 'password' => $current]);
        $other = User::factory()->create(['role' => 'superadmin']);
        foreach ([$admin, $other] as $user) {
            DB::table('sessions')->insert([
                'id' => 'device-'.$user->id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time(),
            ]);
            DB::table('password_reset_tokens')->insert(['email' => $user->email, 'token' => Str::random()]);
        }

        $this->actingAs($admin)->put(route('superadmin.password.update'), [
            'user_id' => $other->id,
            'email' => $other->email,
            'current_password' => $current,
            'password' => $new,
            'password_confirmation' => $new,
        ])->assertRedirectToRoute('superadmin.site-admin')->assertSessionHas('success', 'Password changed successfully.');

        $this->assertAuthenticatedAs($admin);
        $updated = $admin->fresh();
        $this->assertTrue(Hash::check($new, $updated->password));
        $this->assertFalse(Hash::check($current, $updated->password));
        $this->assertNotSame($admin->remember_token, $updated->remember_token);
        $this->assertSame($other->password, $other->fresh()->password);
        $this->assertDatabaseMissing('sessions', ['id' => 'device-'.$admin->id]);
        $this->assertDatabaseHas('sessions', ['id' => 'device-'.$other->id]);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $admin->email]);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $other->email]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id, 'action' => 'password_changed', 'description' => 'Superadmin changed their password',
        ]);
    }
}
