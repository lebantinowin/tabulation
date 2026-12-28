<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EventDeletionTest extends TestCase
{
    use RefreshDatabase;

    private const BANNER = 'banners/show.jpg';

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => 'superadmin']));
        Storage::fake('public')->put(self::BANNER, 'banner');
    }

    private function round(?Event $parent = null): Event
    {
        return Event::create([
            'name' => $parent ? 'Show - Part 2' : 'Show',
            'parent_id' => $parent?->id,
            'date' => '2026-12-28',
            'status' => 'upcoming',
            'scoring_method' => 'points',
            'banner' => self::BANNER,
        ]);
    }

    public function test_deleting_a_finalized_round_keeps_its_lock_and_parent_event(): void
    {
        $parent = $this->round();
        $child = $this->round($parent);
        $child->forceFill(['results_locked' => true, 'score_revision' => 2])->save();

        $this->get(route('events.show', $child))->assertOk()
            ->assertSee('Results finalized')->assertSee('title="Delete Event"', false)
            ->assertDontSee('Reopen results before deleting this event.');
        $this->deleteJson(route('events.destroy', $child))->assertRedirectToRoute('events.index')
            ->assertSessionHas('success', 'Event deleted successfully.');
        $this->assertSoftDeleted($child);
        $this->assertTrue($child->fresh()->results_locked);
        $this->assertEquals(2, $child->fresh()->score_revision);
        $this->assertNotSoftDeleted($parent);
        $this->assertDatabaseHas('audit_logs', ['action' => 'event_deleted', 'description' => 'Deleted event: Show - Part 2']);
        Storage::disk('public')->assertExists(self::BANNER);
    }

    public function test_a_finalized_event_can_be_deleted_and_restored_with_its_lock_and_banner(): void
    {
        $event = $this->round();
        $event->forceFill(['results_locked' => true])->save();
        $this->get(route('events.index'))->assertOk()->assertSee('title="Delete Event"', false);
        $this->delete(route('events.destroy', $event))->assertRedirectToRoute('events.index')
            ->assertSessionHas('success', 'Event deleted successfully.');
        $this->assertSoftDeleted($event);
        $this->assertDatabaseHas('audit_logs', ['action' => 'event_deleted', 'description' => 'Deleted event: Show']);
        Storage::disk('public')->assertExists(self::BANNER);

        $this->post(route('trash.restore.event', $event->id))->assertSessionHas('success');
        $this->assertNotSoftDeleted($event);
        $this->assertTrue($event->fresh()->results_locked);
        Storage::disk('public')->assertExists(self::BANNER);
    }

    public function test_a_shared_banner_is_removed_only_after_the_last_round_is_permanently_deleted(): void
    {
        $parent = $this->round();
        $child = $this->round($parent);
        $child->forceFill(['results_locked' => true])->save();
        $this->delete(route('bulk.destroy', 'events'), ['ids' => [$parent->id]])->assertSessionHas('success');
        $this->delete(route('events.destroy', $child))->assertSessionHas('success');
        $this->delete(route('trash.force-delete.event', $child->id))->assertSessionHas('success');
        Storage::disk('public')->assertExists(self::BANNER);

        $this->delete(route('trash.force-delete.event', $parent->id))->assertSessionHas('success');
        Storage::disk('public')->assertMissing(self::BANNER);
    }
}
