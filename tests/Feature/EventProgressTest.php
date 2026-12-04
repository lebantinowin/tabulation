<?php

namespace Tests\Feature;

use App\Livewire\EventProgress;
use App\Models\Contestant;
use App\Models\Criteria;
use App\Models\Event;
use App\Models\Score;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EventProgressTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_progress_refreshes_after_score_submission(): void
    {
        $event = Event::create(['name' => 'Show', 'date' => '2026-12-04']);
        $judge = User::factory()->create(['role' => 'judge', 'event_id' => $event->id]);
        $admin = User::factory()->create(['role' => 'admin']);
        $contestant = Contestant::create(['name' => 'Contestant', 'number' => 1, 'event_id' => $event->id]);
        $criteria = Criteria::create(['name' => 'Criterion', 'event_id' => $event->id, 'weight' => 100]);
        $component = Livewire::actingAs($admin)->test(EventProgress::class, ['eventId' => $event->id]);
        $component->assertSee('0 of 1 scores saved');
        Score::create(['contestant_id' => $contestant->id, 'criteria_id' => $criteria->id, 'judge_id' => $judge->id, 'score' => 90]);
        $component->call('$refresh')->assertSee('1 of 1 scores saved')->assertSee('Awaiting finalization');
    }

    public function test_judge_cannot_access_admin_progress_component(): void
    {
        $judge = User::factory()->create(['role' => 'judge']);
        Livewire::actingAs($judge)->test(EventProgress::class, ['eventId' => 1])->assertForbidden();
    }
}
