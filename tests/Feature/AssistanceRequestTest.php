<?php

namespace Tests\Feature;

use App\Models\AssistanceRequest;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssistanceRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_superadmin_can_review_and_resolve_a_request_after_the_judge_and_event_are_deleted(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'superadmin']));
        $event = Event::create(['name' => 'Talent Show', 'date' => '2026-12-04']);
        $judge = User::factory()->create([
            'role' => 'judge',
            'event_id' => $event->id,
            'image' => 'judges/removed-photo.jpg',
        ]);
        $request = AssistanceRequest::create(['judge_id' => $judge->id, 'event_id' => $event->id]);
        $event->delete();
        $judge->delete();

        $this->get(route('superadmin.assistance-requests.index'))
            ->assertOk()
            ->assertSee($judge->name)
            ->assertSee('Deleted judge')
            ->assertDontSee($judge->image)
            ->assertSee($event->name);

        $this->getJson(route('superadmin.assistance-requests.active'))
            ->assertOk()
            ->assertJsonPath('active_requests.0.judge_name', $judge->name)
            ->assertJsonPath('active_requests.0.event_name', $event->name);

        $this->postJson(route('superadmin.assistance-requests.resolve', $request))
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertTrue($request->refresh()->is_confirmed);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'assistance_resolved',
            'description' => "Assistance request from {$judge->name} resolved.",
        ]);
    }
}
