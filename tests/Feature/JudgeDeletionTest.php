<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JudgeDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_a_judge_whose_event_is_in_trash_returns_to_the_judges_list(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);
        $event = Event::create(['name' => 'Show', 'date' => '2026-12-04']);
        $judge = User::factory()->create(['role' => 'judge', 'event_id' => $event->id]);
        $event->delete();

        $this->actingAs($admin)->from(route('judges.index'))->followingRedirects()
            ->delete(route('judges.destroy', $judge))
            ->assertOk()
            ->assertViewIs('admin.judges.index')
            ->assertSee('Judge deleted successfully.');

        $this->assertSoftDeleted($judge);
    }

    public function test_deleting_an_assigned_judge_returns_to_the_judges_list_with_a_success_message(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);
        $event = Event::create(['name' => 'Show', 'date' => '2026-12-04']);
        $judge = User::factory()->create(['role' => 'judge', 'event_id' => $event->id]);

        $this->actingAs($admin)->from(route('judges.index'))
            ->delete(route('judges.destroy', $judge))
            ->assertRedirectToRoute('judges.index')
            ->assertSessionHas('success', 'Judge deleted successfully.');

        $this->assertSoftDeleted($judge);
        $this->get(route('judges.index'))->assertOk()->assertSee('Judge deleted successfully.');
    }
}
