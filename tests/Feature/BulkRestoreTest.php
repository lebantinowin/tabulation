<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Contestant;
use App\Models\Criteria;
use App\Models\Event;
use App\Models\Score;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BulkRestoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_tab_restores_only_selected_records_and_logs_each_restore(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'superadmin']));
        $events = collect([1, 2, 3])->map(fn ($i) => Event::create([
            'name' => "Event $i", 'date' => '2026-12-04',
        ]));
        $judges = User::factory(3)->create(['role' => 'judge', 'event_id' => $events[0]->id]);
        $contestants = collect([1, 2, 3])->map(fn ($i) => Contestant::create([
            'name' => "Contestant $i", 'number' => $i, 'event_id' => $events[0]->id,
        ]));
        $criterion = Criteria::create(['name' => 'Skill', 'weight' => 100, 'event_id' => $events[0]->id]);
        $scores = $contestants->map(fn ($contestant) => Score::create([
            'judge_id' => $judges[0]->id, 'contestant_id' => $contestant->id,
            'criteria_id' => $criterion->id, 'score' => 45,
        ]));
        $tabs = compact('events', 'contestants', 'judges', 'scores');
        foreach ($tabs as $records) {
            foreach ($records as $record) {
                $record->delete();
            }
        }

        $page = $this->get(route('trash.index'))->assertOk();
        foreach ($tabs as $resource => $records) {
            $url = route('trash.bulk-restore', $resource);
            $page->assertSee('formaction="'.$url.'"', false);
            $this->post($url, ['ids' => [$records[0]->id, $records[2]->id], 'selected_count' => '2'])
                ->assertRedirectToRoute('trash.index', ['tab' => $resource])
                ->assertSessionHas('success', "2 $resource restored successfully.");

            $this->assertNotSoftDeleted($records[0]);
            $this->assertSoftDeleted($records[1]);
            $this->assertNotSoftDeleted($records[2]);
            $this->assertSame(2, AuditLog::where('action', substr($resource, 0, -1).'_restored')->count());
        }
    }

    public function test_bulk_restore_rejects_wrong_roles_stale_selections_and_non_judge_accounts(): void
    {
        $judge = User::factory()->create(['role' => 'judge']);
        $judge->delete();
        $active = User::factory()->create(['role' => 'judge']);
        $admin = User::factory()->create(['role' => 'admin']);
        $url = route('trash.bulk-restore', 'judges');

        $this->actingAs($admin)->postJson($url, ['ids' => [$judge->id]])->assertForbidden();
        $this->actingAs($active)->postJson($url, ['ids' => [$judge->id]])->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'superadmin']));
        $admin->delete();
        foreach ([[], [$judge->id, $admin->id], [$judge->id, $active->id], [$judge->id, $judge->id], [$judge->id, 9999]] as $ids) {
            $this->postJson($url, ['ids' => $ids])->assertUnprocessable();
        }
        $this->postJson($url, ['ids' => [$judge->id], 'selected_count' => 2])->assertUnprocessable();
        $this->assertSoftDeleted($judge);
        $this->assertSoftDeleted($admin);
        $this->assertNotSoftDeleted($active);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_finalized_results_prevent_a_partial_restore(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'superadmin']));
        $event = Event::create(['name' => 'Final', 'date' => '2026-12-04']);
        $unassigned = User::factory()->create(['role' => 'judge']);
        $assigned = User::factory()->create(['role' => 'judge', 'event_id' => $event->id]);
        $unassigned->delete();
        $assigned->delete();
        $event->forceFill(['results_locked' => true])->save();

        $this->from(route('trash.index', ['tab' => 'judges']))
            ->post(route('trash.bulk-restore', 'judges'), ['ids' => [$unassigned->id, $assigned->id]])
            ->assertRedirectToRoute('trash.index', ['tab' => 'judges'])
            ->assertSessionHasErrorsIn('bulk', 'ids');
        $this->assertSoftDeleted($assigned);
        $this->assertSoftDeleted($unassigned);
        $this->assertDatabaseCount('audit_logs', 0);
    }
}
