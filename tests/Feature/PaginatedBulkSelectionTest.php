<?php

namespace Tests\Feature;

use App\Models\Contestant;
use App\Models\Criteria;
use App\Models\Event;
use App\Models\Score;
use App\Models\User;
use App\Services\BulkSelection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaginatedBulkSelectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => 'superadmin']));
    }

    private function selection(array $eligible, array $excluded = []): array
    {
        sort($eligible);

        return [
            'selection_mode' => 'all',
            'selection_version' => BulkSelection::version($eligible),
            'selection_ids' => json_encode($excluded),
            'selected_count' => count($eligible) - count($excluded),
        ];
    }

    public function test_all_pages_include_finalized_events_and_exclude_child_rounds_and_unchecked_rows(): void
    {
        $events = collect(range(1, 10))->map(fn ($n) => Event::create(['name' => "Show $n", 'date' => '2026-12-04']));
        $child = Event::create(['parent_id' => $events[0]->id, 'name' => 'Part 2', 'date' => '2026-12-05']);
        $events[1]->forceFill(['results_locked' => true])->save();
        $eligible = $events->pluck('id')->all();

        $this->get(route('events.index', ['page' => 2]))->assertOk()
            ->assertSee('Select all across all pages')->assertSee('data-total="10"', false);
        $this->delete(route('bulk.destroy', 'events'), $this->selection($eligible, [$events[0]->id]))
            ->assertSessionHas('success', '9 events deleted successfully.');
        $this->assertNotSoftDeleted($child);
        $this->assertNotSoftDeleted($events[0]);
        $this->assertSoftDeleted($events[1]);
        $this->assertSame(9, Event::onlyTrashed()->count());

        $trashed = $events->except(0)->pluck('id')->all();
        $this->post(route('trash.bulk-restore', 'events'), $this->selection($trashed))
            ->assertSessionHas('success', '9 events restored successfully.');
        $this->assertSame(0, Event::onlyTrashed()->count());
        $this->assertTrue($events[1]->fresh()->results_locked);
    }

    public function test_filtered_judges_include_later_rounds_and_historical_judges_only_within_the_filter(): void
    {
        $event = Event::create(['name' => 'Show', 'date' => '2026-12-04']);
        $child = Event::create(['name' => 'Final', 'date' => '2026-12-05', 'parent_id' => $event->id]);
        $judges = User::factory(7)->create(['role' => 'judge', 'event_id' => $event->id]);
        $moved = User::factory()->create(['role' => 'judge', 'event_id' => $child->id]);
        $historical = User::factory()->create(['role' => 'judge']);
        $other = User::factory()->create(['role' => 'judge']);
        $contestant = Contestant::create(['name' => 'A', 'number' => 1, 'event_id' => $event->id]);
        $criterion = Criteria::create(['name' => 'Skill', 'event_id' => $event->id, 'weight' => 100]);
        Score::create(['judge_id' => $historical->id, 'contestant_id' => $contestant->id, 'criteria_id' => $criterion->id, 'score' => 80]);

        $ids = [...$judges->modelKeys(), $moved->id, $historical->id];
        $this->get(route('judges.index', ['event_id' => $event->id]))->assertOk()->assertSee('data-total="9"', false);
        $this->delete(route('bulk.destroy', 'judges'), $this->selection($ids) + ['filter_event_id' => $event->id])
            ->assertRedirectToRoute('judges.index', ['event_id' => $event->id]);
        $this->assertSoftDeleted($moved);
        $this->assertSoftDeleted($historical);
        $this->assertNotSoftDeleted($other);
        $this->assertSame(9, User::onlyTrashed()->count());
    }

    public function test_same_count_but_different_records_rejects_old_selection_and_manual_ids_are_checked(): void
    {
        $admins = User::factory(8)->create(['role' => 'admin']);
        $original = $this->selection($admins->modelKeys());
        $admins[0]->delete();
        $new = User::factory()->create(['role' => 'admin']);
        $url = route('bulk.destroy', 'system-admins');
        $this->deleteJson($url, $original)->assertUnprocessable();
        $this->assertNotSoftDeleted($new);
        $this->assertSame(8, User::where('role', 'admin')->count());

        $selection = $this->selection(User::where('role', 'admin')->pluck('id')->all());
        $selection['selection_mode'] = 'individual';
        $selection['selection_ids'] = json_encode([$admins[1]->id, auth()->id()]);
        $selection['selected_count'] = 2;
        $this->deleteJson($url, $selection)->assertUnprocessable();
        $selection['selection_ids'] = json_encode([$admins[1]->id, $new->id]);
        $this->delete($url, $selection)->assertSessionHas('success', '2 admin accounts deleted successfully.');
        $this->assertSoftDeleted($admins[1]);
        $this->assertSoftDeleted($new);
    }

    public function test_recycle_bin_pages_only_target_eligible_records_in_the_chosen_tab(): void
    {
        $event = Event::create(['name' => 'Show', 'date' => '2026-12-04']);
        $judge = User::factory()->create(['role' => 'judge', 'event_id' => $event->id]);
        $criterion = Criteria::create(['name' => 'Skill', 'event_id' => $event->id, 'weight' => 100]);
        $ids = [];
        foreach (range(1, 10) as $i) {
            $contestant = Contestant::create(['name' => "C$i", 'number' => $i, 'event_id' => $event->id]);
            $score = Score::create(['judge_id' => $judge->id, 'contestant_id' => $contestant->id,
                'criteria_id' => $criterion->id, 'score' => 83]);
            $score->delete();
            $ids[] = $score->id;
        }
        $judges = User::factory(9)->create(['role' => 'judge']);
        User::whereKey($judges->modelKeys())->delete();
        $this->get(route('trash.index', ['tab' => 'scores', 'scores_page' => 2]))->assertOk()
            ->assertSee('data-total="10"', false)->assertSee('data-total="9"', false);

        $this->post(route('trash.bulk-restore', 'scores'), $this->selection($ids, [$ids[0]]))
            ->assertSessionHas('success', '9 scores restored successfully.');
        $this->assertSame(9, User::onlyTrashed()->count());
        $this->delete(route('trash.bulk-destroy', 'judges'), $this->selection($judges->modelKeys()))
            ->assertSessionHas('success', '9 judges permanently deleted successfully.');
        $this->assertSame(0, User::onlyTrashed()->count());
        $this->assertSame([$ids[0]], Score::onlyTrashed()->pluck('id')->all());
    }
}
