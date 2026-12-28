<?php

namespace Tests\Feature;

use App\Models\Contestant;
use App\Models\Criteria;
use App\Models\Event;
use App\Models\Score;
use App\Models\User;
use App\Services\BulkSelection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BulkDeleteTest extends TestCase
{
    use RefreshDatabase;

    private User $superadmin;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->superadmin = User::factory()->create(['role' => 'superadmin']);
        $this->actingAs($this->superadmin);
        $this->event = Event::create(['name' => 'Show', 'date' => '2026-12-04']);
    }

    public function test_only_selected_judges_are_deleted_and_the_filtered_list_is_preserved(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('judges/test.jpg', 'photo');
        $judges = User::factory(3)->create(['role' => 'judge', 'event_id' => $this->event->id]);
        $judges[0]->update(['image' => 'judges/test.jpg']);

        $this->get(route('judges.index'))->assertOk()->assertSee('id="bulk-judges"', false);
        $this->delete(route('bulk.destroy', 'judges'), [
            'ids' => [$judges[0]->id, $judges[2]->id],
            'filter_event_id' => $this->event->id,
        ])->assertRedirectToRoute('judges.index', ['event_id' => $this->event->id])
            ->assertSessionHas('success', '2 judges deleted successfully.');

        $this->assertSoftDeleted($judges[0]);
        $this->assertSoftDeleted($judges[2]);
        $this->assertNotSoftDeleted($judges[1]);
        $this->assertDatabaseCount('audit_logs', 2);
        Storage::disk('public')->assertMissing('judges/test.jpg');
    }

    public function test_bulk_routes_reject_wrong_roles_mixed_accounts_and_incomplete_selections(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $judge = User::factory()->create(['role' => 'judge']);
        $url = route('bulk.destroy', 'judges');

        $this->actingAs($admin)->get(route('judges.index'))->assertOk()->assertDontSee('id="bulk-judges"', false);
        $this->deleteJson($url, ['ids' => [$judge->id]])->assertForbidden();
        $this->deleteJson(route('trash.bulk-destroy', 'judges'), ['ids' => [$judge->id]])->assertForbidden();
        $this->actingAs($judge)->deleteJson($url, ['ids' => [$judge->id]])->assertForbidden();

        $this->actingAs($this->superadmin);
        foreach ([[], [$judge->id, $admin->id], [$judge->id, $judge->id], [$judge->id, 99999]] as $ids) {
            $this->deleteJson($url, ['ids' => $ids])->assertUnprocessable();
        }
        $this->deleteJson($url, ['ids' => [$judge->id], 'selected_count' => 2])->assertUnprocessable();
        $this->deleteJson(route('bulk.destroy', 'system-admins'), [
            'ids' => [$admin->id, $this->superadmin->id],
        ])->assertUnprocessable();
        $this->assertNotSoftDeleted($admin);
        $this->assertNotSoftDeleted($judge);
        $this->assertNotSoftDeleted($this->superadmin);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_events_can_be_bulk_deleted_and_restored_without_changing_their_results_locks(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('banners/show.png', 'banner');
        $this->event->update(['banner' => 'banners/show.png']);
        $locked = Event::create(['name' => 'Final', 'date' => '2026-10-12']);
        $locked->forceFill(['results_locked' => true])->save();

        $selection = ['ids' => [$this->event->id, $locked->id]];
        $this->delete(route('bulk.destroy', 'events'), $selection)
            ->assertSessionHas('success', '2 events deleted successfully.');
        $this->assertSoftDeleted($this->event);
        $this->assertSoftDeleted($locked);
        $this->assertTrue($locked->fresh()->results_locked);
        $this->assertDatabaseCount('audit_logs', 2);
        Storage::disk('public')->assertExists('banners/show.png');

        $this->post(route('trash.bulk-restore', 'events'), $selection)
            ->assertSessionHas('success', '2 events restored successfully.');
        $this->assertNotSoftDeleted($this->event);
        $this->assertNotSoftDeleted($locked);
        $this->assertFalse($this->event->fresh()->results_locked);
        $this->assertTrue($locked->fresh()->results_locked);
        $this->assertDatabaseCount('audit_logs', 4);
        Storage::disk('public')->assertExists('banners/show.png');
    }

    public function test_a_trashed_finalized_event_still_protects_its_participants_and_criteria(): void
    {
        $other = Event::create(['name' => 'Other', 'date' => '2026-10-12']);
        $open = Contestant::create(['name' => 'Alex', 'event_id' => $other->id, 'number' => 1]);
        $locked = Contestant::create(['name' => 'Ben', 'event_id' => $this->event->id, 'number' => 1]);
        $judge = User::factory()->create(['role' => 'judge', 'event_id' => $this->event->id]);
        $criteria = Criteria::create(['name' => 'Performance', 'event_id' => $this->event->id, 'weight' => 100]);
        $this->event->forceFill(['results_locked' => true])->save();
        $this->delete(route('events.destroy', $this->event))->assertSessionHas('success');

        $this->assertSame([$open->id], BulkSelection::eligibleIds('contestants', false, null));
        $this->assertSame([], BulkSelection::eligibleIds('judges', false, null));
        $this->deleteJson(route('bulk.destroy', 'contestants'), ['ids' => [$open->id, $locked->id]])->assertStatus(423);
        $this->deleteJson(route('bulk.destroy', 'judges'), ['ids' => [$judge->id]])->assertStatus(423);
        $this->deleteJson(route('bulk.destroy', 'criteria'), ['ids' => [$criteria->id]])->assertStatus(423);
        $this->assertNotSoftDeleted($open);
        $this->assertNotSoftDeleted($locked);
        $this->assertNotSoftDeleted($judge);
        $this->assertModelExists($criteria);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_event_tabs_restrict_selection_to_the_current_event_and_protect_finalized_results(): void
    {
        $other = Event::create(['name' => 'Other', 'date' => '2026-10-12']);
        $judge = User::factory()->create(['role' => 'judge', 'event_id' => $other->id]);
        $criteria = Criteria::create(['name' => 'Performance', 'event_id' => $this->event->id, 'weight' => 50]);
        $second = Criteria::create(['name' => 'Style', 'event_id' => $this->event->id, 'weight' => 50]);
        $contestant = Contestant::create(['name' => 'Alex', 'event_id' => $this->event->id, 'number' => 1]);

        $this->deleteJson(route('bulk.destroy', 'judges'), [
            'event_id' => $this->event->id, 'ids' => [$judge->id],
        ])->assertUnprocessable();
        $this->assertNotSoftDeleted($judge);
        $this->event->forceFill(['results_locked' => true])->save();
        $this->deleteJson(route('bulk.destroy', 'contestants'), ['ids' => [$contestant->id]])->assertStatus(423);
        $this->deleteJson(route('bulk.destroy', 'criteria'), ['ids' => [$criteria->id]])->assertStatus(423);
        $this->event->forceFill(['results_locked' => false])->save();

        $this->delete(route('bulk.destroy', 'criteria'), [
            'ids' => [$criteria->id, $second->id], 'event_id' => $this->event->id,
        ])->assertRedirect(route('events.show', $this->event).'#criteria');
        $this->assertDatabaseCount('criteria', 0);
        $this->assertNotSoftDeleted($contestant);
    }

    public function test_bulk_delete_and_permanent_delete_are_separate_for_each_recycle_bin_tab(): void
    {
        $other = Event::create(['name' => 'Other', 'date' => '2026-12-05']);
        $judges = User::factory(2)->create(['role' => 'judge']);
        $admins = User::factory(2)->create(['role' => 'admin']);
        $contestants = collect([1, 2])->map(fn ($number) => Contestant::create([
            'name' => 'Contestant '.$number, 'number' => $number, 'event_id' => $this->event->id,
        ]));
        $criteria = Criteria::create(['name' => 'Style', 'event_id' => $this->event->id, 'weight' => 100]);
        $scores = $contestants->map(fn ($contestant) => Score::create([
            'judge_id' => $judges[0]->id, 'contestant_id' => $contestant->id, 'criteria_id' => $criteria->id, 'score' => 40,
        ]));
        foreach ($scores as $score) {
            $score->delete();
        }
        $lists = ['judges' => $judges, 'contestants' => $contestants, 'events' => collect([$this->event, $other])];

        foreach ($lists + ['system-admins' => $admins] as $type => $records) {
            $this->get(route($type.'.index'))->assertOk()->assertSee('id="bulk-'.$type.'"', false);
            $this->delete(route('bulk.destroy', $type), ['ids' => $records->pluck('id')->all()])
                ->assertRedirectToRoute($type.'.index');
            foreach ($records as $record) {
                $this->assertSoftDeleted($record);
            }
        }

        $this->get(route('trash.index'))->assertOk()->assertSee('Permanently delete selected');
        $active = User::factory()->create(['role' => 'judge']);
        $this->deleteJson(route('trash.bulk-destroy', 'judges'), [
            'ids' => [$active->id, $judges[0]->id],
        ])->assertUnprocessable();
        $this->assertNotSoftDeleted($active);
        $this->assertSoftDeleted($judges[0]);

        foreach (['scores' => $scores] + $lists as $type => $records) {
            $this->delete(route('trash.bulk-destroy', $type), ['ids' => $records->pluck('id')->all()])
                ->assertRedirectToRoute('trash.index', ['tab' => $type]);
            foreach ($records as $record) {
                $this->assertModelMissing($record);
            }
        }
    }

    public function test_judge_can_only_bulk_delete_own_unfinalized_scores(): void
    {
        $judges = User::factory(2)->create(['role' => 'judge', 'event_id' => $this->event->id, 'is_active' => true]);
        $contestant = Contestant::create(['name' => 'Alex', 'number' => 1, 'event_id' => $this->event->id]);
        $scores = collect([0, 1, 2])->map(function ($index) use ($judges, $contestant) {
            $criterion = Criteria::create(['name' => 'Round '.$index, 'event_id' => $this->event->id, 'weight' => 30]);

            return Score::create(['judge_id' => $judges[$index === 2 ? 1 : 0]->id,
                'contestant_id' => $contestant->id, 'criteria_id' => $criterion->id, 'score' => 45]);
        });
        $url = route('scores.bulk-destroy');
        $this->actingAs($judges[0])->deleteJson($url, ['ids' => [$scores[0]->id, $scores[2]->id]])->assertForbidden();
        $scores[1]->update(['finalized_at' => now()]);
        $selection = ['ids' => [$scores[0]->id, $scores[1]->id]];
        $this->deleteJson($url, $selection)->assertStatus(423);
        $this->assertNotSoftDeleted($scores[0]);
        $scores[1]->update(['finalized_at' => null]);
        $this->delete($url, $selection)->assertRedirectToRoute('scores.index');
        $this->assertSoftDeleted($scores[0]);
        $this->assertSoftDeleted($scores[1]);
        $this->assertNotSoftDeleted($scores[2]);
    }
}
