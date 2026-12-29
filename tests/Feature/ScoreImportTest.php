<?php

namespace Tests\Feature;

use App\Models\Contestant;
use App\Models\Criteria;
use App\Models\Event;
use App\Models\Score;
use App\Models\User;
use App\Services\ImportSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScoreImportTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;
    private User $judge;
    private User $super;
    private Contestant $row;
    private Criteria $column;

    protected function setUp(): void
    {
        parent::setUp();
        $this->super = User::factory()->create(['role' => 'superadmin']);
        $this->actingAs($this->super);
        $this->event = Event::create(['name' => 'Fall show', 'date' => '2026-12-04', 'scoring_method' => 'points']);
        $this->judge = User::factory()->create(['role' => 'judge', 'is_active' => true, 'event_id' => $this->event->id]);
        $this->row = Contestant::create(['name' => 'One', 'event_id' => $this->event->id, 'number' => 1]);
        $this->column = Criteria::create(['name' => 'Talent', 'event_id' => $this->event->id, 'max_points' => 10, 'weight' => 100]);
    }

    private function url(string $action = 'store'): string
    {
        return route('score-import.'.$action, [$this->event, $this->judge]);
    }

    private function payload(): array
    {
        $sheet = app(ImportSheet::class)->review($this->event->fresh(), $this->judge);

        return [
            'event_id' => $this->event->id, 'score_revision' => $sheet['revision'], 'version' => $sheet['version'],
            'source' => 'image', 'confirmed' => true, 'overwrite' => false,
            'scores' => [['contestant_id' => $this->row->id, 'criteria_id' => $this->column->id, 'score' => '8.25']],
        ];
    }

    public function test_only_superadmins_can_view_print_and_import_for_an_assigned_judge(): void
    {
        $this->get($this->url('show'))->assertOk()->assertSee('Print score sheet');
        $this->get($this->url('print'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('score-import.print', $this->event))->assertOk();
        $data = $this->payload();
        foreach ([$this->judge, User::factory()->create(['role' => 'admin'])] as $user) {
            $this->actingAs($user)->get($this->url('show'))->assertForbidden();
            $this->get($this->url('print'))->assertForbidden();
            $this->postJson($this->url(), $data)->assertForbidden();
        }
        $this->actingAs($this->super);
        $this->judge->update(['is_active' => false]);
        $this->postJson($this->url(), $data)->assertNotFound();
        $this->judge->update(['is_active' => true, 'event_id' => null]);
        $this->postJson($this->url(), $data)->assertNotFound();
        $this->assertDatabaseCount('scores', 0);
    }

    public function test_print_all_paginates_the_entire_roster_for_each_active_judge(): void
    {
        foreach (range(2, 12) as $number) {
            Contestant::create(['event_id' => $this->event->id, 'name' => 'Contestant '.$number, 'number' => $number]);
        }
        foreach (['Swimsuit', 'Evening gown', 'Preliminary question and answer', 'Beauty, poise, and stage presence'] as $name) {
            Criteria::create(['name' => $name, 'event_id' => $this->event->id, 'max_points' => 10, 'weight' => 0]);
        }
        User::factory()->create(['role' => 'judge', 'is_active' => true, 'event_id' => $this->event->id]);
        User::factory()->create(['role' => 'judge', 'is_active' => false, 'event_id' => $this->event->id]);
        $sheet = app(ImportSheet::class)->layout($this->event, $this->judge);
        $this->assertCount(2, $sheet['pages']);
        $this->assertCount(11, $sheet['pages'][0]['rows']);
        $this->assertCount(5, $sheet['pages'][0]['columns']);
        $this->assertSame('12', $sheet['pages'][1]['rows'][0]['number']);
        $this->assertNotSame($sheet['pages'][0]['bits'], $sheet['pages'][1]['bits']);
        $response = $this->get(route('score-import.print', $this->event))->assertOk();
        $this->assertSame(4, preg_match_all('/\/Type\s*\/Page\b/', $response->getContent()));
    }

    public function test_drafts_require_review_replacements_require_consent_and_stale_previews_cannot_overwrite(): void
    {
        $first = $this->payload();
        $this->postJson($this->url(), ['confirmed' => false] + $first)->assertUnprocessable();
        $this->postJson($this->url(), $first)->assertOk()->assertJson(['count' => 1]);
        $this->assertDatabaseHas('scores', ['judge_id' => $this->judge->id, 'score' => 8.25, 'finalized_at' => null]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'scores_imported', 'user_id' => $this->super->id]);
        $this->postJson($this->url(), $first)->assertConflict();
        $update = $this->payload();
        $update['scores'][0]['score'] = '0';
        $update['source'] = 'spreadsheet';
        $this->postJson($this->url(), $update)->assertUnprocessable();
        $this->postJson($this->url(), ['overwrite' => true] + $update)->assertOk();
        $this->assertDatabaseCount('scores', 1);
        $this->assertDatabaseHas('scores', ['score' => 0, 'finalized_at' => null]);
    }

    public function test_the_whole_batch_rolls_back_for_wrong_event_duplicates_and_invalid_values(): void
    {
        $other = Event::create(['name' => 'Elsewhere', 'date' => '2026-12-05']);
        $foreign = Contestant::create(['name' => 'Other', 'event_id' => $other->id, 'number' => 2]);
        $second = Contestant::create(['name' => 'Two', 'event_id' => $this->event->id, 'number' => 2]);
        $data = $this->payload();
        foreach ([[], ['contestant_id' => $foreign->id], ['criteria_id' => 999999],
            ['contestant_id' => $second->id, 'score' => '10.01'], ['score' => '-1'], ['score' => '4.125'],
            ['score' => ''], ['judge_id' => 45], ['finalized_at' => now()]] as $bad) {
            $data['scores'][1] = $bad + $data['scores'][0];
            $this->postJson($this->url(), $data)->assertUnprocessable();
            $this->assertDatabaseCount('scores', 0);
        }
    }

    public function test_closed_finalized_and_reset_sheets_are_protected(): void
    {
        $data = $this->payload();
        $this->postJson($this->url(), $data)->assertOk();
        Score::first()->update(['finalized_at' => now()]);
        $this->postJson($this->url(), $this->payload())->assertStatus(423);
        $this->event->forceFill(['results_locked' => true])->save();
        $this->postJson($this->url(), $this->payload())->assertStatus(423);
        $this->event->forceFill(['results_locked' => false])->save();
        $this->post(route('events.resetScores', $this->event))->assertSessionHas('success');
        $this->postJson($this->url(), $data)->assertUnprocessable();
        $this->assertSame(0, Score::count());
        $this->postJson($this->url(), $this->payload())->assertOk();
        $this->assertDatabaseCount('scores', 1);
        $this->assertNull(Score::first()->finalized_at);
    }

    public function test_finalizing_requires_explicit_confirmation_and_a_complete_sheet_in_one_transaction(): void
    {
        $second = Contestant::create(['name' => 'Two', 'event_id' => $this->event->id, 'number' => 2]);
        $data = $this->payload() + ['finalize' => true];
        $this->postJson($this->url(), $data)->assertJsonValidationErrors('confirm_finalization');
        $data['confirm_finalization'] = true;
        $this->postJson($this->url(), $data)->assertJsonValidationErrors('scores');
        $this->assertDatabaseCount('scores', 0);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'scores_imported']);

        $this->postJson($this->url(), $this->payload())->assertOk();
        $rest = $this->payload() + ['finalize' => true, 'confirm_finalization' => true];
        $rest['scores'][0]['contestant_id'] = $second->id;
        $this->postJson($this->url(), $rest)->assertOk();
        $this->assertSame(2, Score::whereNotNull('finalized_at')->where('judge_id', $this->judge->id)->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'scores_finalized', 'user_id' => $this->super->id]);
        $this->assertFalse($this->event->fresh()->results_locked);
        $this->postJson($this->url(), $this->payload())->assertStatus(423);
    }

    public function test_percentage_scores_remain_raw_and_sheet_codes_change_for_judges_and_criteria(): void
    {
        $this->event->update(['scoring_method' => 'percentage']);
        $this->column->update(['max_points' => 50]);
        $data = $this->payload();
        $data['scores'][0]['score'] = 35;
        $this->postJson($this->url(), $data)->assertOk();
        $this->assertDatabaseHas('scores', ['score' => 35]);
        $sheets = app(ImportSheet::class);
        $other = User::factory()->create(['role' => 'judge', 'event_id' => $this->event->id]);
        $this->assertNotSame($sheets->layout($this->event, $other)['code'], $sheets->layout($this->event, $this->judge)['code']);
        $review = $this->payload();
        $this->column->update(['name' => 'Grace']);
        $this->postJson($this->url(), $review)->assertConflict();
    }
}
