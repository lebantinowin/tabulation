<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AdminSignature;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PrivateProvisioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_normal_seeding_creates_no_privileged_login(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_explicit_provisioning_creates_a_hashed_login_but_never_resets_it(): void
    {
        $email = 'provisioning@example.test';
        $secret = Str::password(32);
        $this->artisan('db:seed', ['--class' => AdminUserSeeder::class])
            ->expectsQuestion('New superadmin email', $email)
            ->expectsQuestion('New password (16 to 72 bytes)', $secret)
            ->expectsQuestion('Confirm password', $secret)
            ->assertSuccessful();

        $admin = User::where('email', $email)->sole();
        $this->assertTrue($admin->isSuperAdmin());
        $this->assertTrue(Hash::check($secret, $admin->password));
        $this->artisan('db:seed', ['--class' => AdminUserSeeder::class])
            ->expectsQuestion('New superadmin email', $email)
            ->assertSuccessful();
        $this->assertSame($admin->password, $admin->fresh()->password);
    }

    public function test_provisioning_never_promotes_a_recycled_judge(): void
    {
        $judge = User::factory()->create(['role' => 'judge']);
        $judge->delete();
        $this->artisan('db:seed', ['--class' => AdminUserSeeder::class])
            ->expectsQuestion('New superadmin email', $judge->email)
            ->assertSuccessful();
        $this->assertSoftDeleted($judge);
        $this->assertSame('judge', $judge->fresh()->role);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_provisioning_cannot_add_a_second_superadmin_with_another_email(): void
    {
        $owner = User::factory()->create(['role' => 'superadmin']);
        $this->artisan('db:seed', ['--class' => AdminUserSeeder::class])
            ->expectsQuestion('New superadmin email', 'another@example.test')
            ->expectsOutput('A superadmin already exists. No changes made.')
            ->assertSuccessful();
        $this->assertTrue(User::sole()->is($owner));
    }

    public function test_a_private_signature_is_used_only_for_its_authenticated_owner(): void
    {
        $disk = Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Signer']);
        $other = User::factory()->create(['role' => 'superadmin', 'name' => 'Signer']);
        $judge = User::factory()->create(['role' => 'judge', 'name' => 'Signer']);
        $image = "\x89PNG\r\n\x1a\n".random_bytes(12);
        $disk->put('admin-signatures/'.$admin->id.'.png', $image);
        $disk->put('admin-signatures/'.$judge->id.'.png', $image);
        $this->assertNull(AdminSignature::dataUri('Signer'));
        $this->actingAs($other);
        $this->assertNull(AdminSignature::dataUri('Signer'));
        $this->actingAs($judge);
        $this->assertNull(AdminSignature::dataUri('Signer'));
        $this->actingAs($admin);
        $this->assertNull(AdminSignature::dataUri('Someone else'));
        $this->assertSame('data:image/png;base64,'.base64_encode($image), AdminSignature::dataUri('Signer'));
        $this->assertFileDoesNotExist(public_path('signature.png'));
        $this->assertFileDoesNotExist(public_path('signature.svg'));
    }
}
