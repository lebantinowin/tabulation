<?php

namespace Tests\Feature;

use App\Models\Contestant;
use App\Models\Criteria;
use App\Models\Event;
use App\Models\Score;
use App\Models\Tabulation;
use App\Models\User;
use App\Services\ResultsCalculator;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScoringIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    private User $judge;

    private Contestant $contestant;

    private Criteria $criteria;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        $this->event = Event::create(['name' => 'Show', 'date' => '2026-12-04']);
        $this->judge = User::factory()->create(['role' => 'judge', 'event_id' => $this->event->id, 'is_active' => true]);
        $this->contestant = Contestant::create(['event_id' => $this->event->id, 'name' => 'First', 'number' => 1]);
        $this->criteria = Criteria::create(['event_id' => $this->event->id, 'name' => 'Performance', 'weight' => 100, 'max_points' => 50]);
        $this->actingAs($this->judge);
    }

    private function payload(array $extra = []): array
    {
        return array_merge(['contestant_id' => $this->contestant->id, 'criteria_id' => $this->criteria->id, 'score' => 40], $extra);
    }

    private function submit(array $extra = []): Score
    {
        $this->postJson(route('scores.store'), $this->payload($extra))->assertOk();

        return Score::where('judge_id', $this->judge->id)->where('contestant_id', $extra['contestant_id'] ?? $this->contestant->id)
            ->where('criteria_id', $extra['criteria_id'] ?? $this->criteria->id)->sole();
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'is_active' => true]);
    }

    public function test_database_prevents_duplicate_score_cells(): void
    {
        $score = $this->submit();
        $this->expectException(QueryException::class);
        $score->replicate()->save();
    }

    public function test_deleted_score_is_reused_without_duplicate_rows(): void
    {
        $score = $this->submit();
        $score->delete();
        $replacement = $this->submit(['score' => 45]);
        $this->assertSame($score->id, $replacement->id);
        $this->assertSame(1, Score::withTrashed()->count());
        $this->assertNull($replacement->finalized_at);
    }

    public function test_inactive_judges_cannot_write(): void
    {
        $this->judge->update(['is_active' => false]);
        $this->postJson(route('scores.store'), $this->payload())->assertForbidden();
    }

    public function test_precision_is_validated_before_database_rounding(): void
    {
        $this->postJson(route('scores.store'), $this->payload(['score' => 40.123]))->assertUnprocessable();
        $this->assertDatabaseCount('scores', 0);
    }

    public function test_incomplete_score_sheets_cannot_be_finalized(): void
    {
        $score = $this->submit();
        Criteria::create(['event_id' => $this->event->id, 'name' => 'Missing', 'weight' => 0]);
        $this->postJson(route('scores.finalize'))->assertUnprocessable();
        $this->assertNull($score->fresh()->finalized_at);
    }

    public function test_results_require_all_judges_and_criteria_before_finalization(): void
    {
        $this->submit();
        $this->actingAs($this->admin())->postJson(route('tabulation.lock'), ['event_id' => $this->event->id])->assertUnprocessable();
        $this->assertFalse($this->event->fresh()->results_locked);
    }

    public function test_finalized_results_block_score_writes_unlocks_deletes_and_overrides(): void
    {
        $score = $this->submit();
        $this->post(route('scores.finalize'))->assertSessionHas('success');
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('tabulation.lock'), ['event_id' => $this->event->id])->assertSessionHas('success');
        $this->assertTrue($this->event->fresh()->results_locked);
        $this->postJson(route('tabulation.override'), ['contestant_id' => $this->contestant->id, 'total_score' => 99])->assertStatus(423);
        $this->postJson(route('events.resetScores', $this->event))->assertStatus(423);
        $this->deleteJson(route('contestants.destroy', $this->contestant))->assertStatus(423);
        $this->deleteJson(route('criteria.destroy', $this->criteria))->assertStatus(423);
        $this->actingAs($this->judge);
        $this->postJson(route('scores.store'), $this->payload(['score' => 45]))->assertStatus(423);
        $this->putJson(route('scores.update', $score), $this->payload(['score' => 45]))->assertStatus(423);
        $this->deleteJson(route('scores.destroy', $score))->assertStatus(423);
        $this->assertEquals(40, $score->fresh()->score);
        $this->actingAs($admin)->post(route('tabulation.unlock'), ['event_id' => $this->event->id])->assertSessionHas('success');
        $this->actingAs($this->judge)->postJson(route('scores.store'), $this->payload())->assertStatus(423);
        $this->actingAs($admin)->post(route('events.resetScores', $this->event))->assertSessionHas('success');
        $this->assertNull(Score::withTrashed()->findOrFail($score->id)->finalized_at);
        $this->assertSoftDeleted($score);
        $this->actingAs($this->judge)->postJson(route('scores.store'), $this->payload(['score_revision' => 0]))
            ->assertJsonValidationErrors('score');
        $this->assertDatabaseMissing('scores', ['id' => $score->id, 'deleted_at' => null]);
        $replacement = $this->submit(['score' => 45, 'score_revision' => 1]);
        $this->assertNull($replacement->finalized_at);
        $this->postJson(route('scores.finalize'), ['score_revision' => 0])->assertJsonValidationErrors('score');
        $this->post(route('scores.finalize'), ['score_revision' => 1])->assertSessionHas('success');
    }

    public function test_weights_must_total_100_before_finalization(): void
    {
        $this->submit();
        $this->post(route('scores.finalize'));
        $this->criteria->update(['weight' => 80]);
        $this->actingAs($this->admin())->postJson(route('tabulation.lock'), ['event_id' => $this->event->id])->assertUnprocessable();
    }

    public function test_weighting_normalizes_each_criteria_maximum(): void
    {
        $this->criteria->update(['weight' => 40]);
        $other = Criteria::create(['event_id' => $this->event->id, 'name' => 'Presentation', 'weight' => 60, 'max_points' => 20]);
        $this->submit(['score' => 25]);
        $this->submit(['criteria_id' => $other->id, 'score' => 20]);
        [$results] = app(ResultsCalculator::class)->calculate($this->event);
        $this->assertEquals(80, $results[0]['total_score']);
        $this->assertEquals(20, $results[0]['criteria_scores'][$this->criteria->id]['weighted']);
        $this->assertEquals(60, $results[0]['criteria_scores'][$other->id]['weighted']);
        $this->actingAs($this->admin())->get(route('results.show', $this->event))->assertOk()
            ->assertSee('20.00%')->assertSee('60.00%');
    }

    public function test_changed_criteria_limits_cannot_finalize_invalid_existing_scores(): void
    {
        $this->submit();
        $this->post(route('scores.finalize'));
        $this->criteria->update(['max_points' => 30]);
        $progress = app(ResultsCalculator::class)->progress($this->event);
        $this->assertFalse($progress['scores_valid']);
        $this->assertFalse($progress['ready']);
        $this->actingAs($this->admin())->postJson(route('tabulation.lock'), ['event_id' => $this->event->id])->assertUnprocessable();
    }

    public function test_ties_use_competition_ranking_and_unscored_rows_have_no_rank(): void
    {
        $second = Contestant::create(['event_id' => $this->event->id, 'name' => 'Second', 'number' => 2]);
        $third = Contestant::create(['event_id' => $this->event->id, 'name' => 'Third', 'number' => 3]);
        Contestant::create(['event_id' => $this->event->id, 'name' => 'Unscored', 'number' => 4]);
        $this->submit();
        $this->submit(['contestant_id' => $second->id]);
        $this->submit(['contestant_id' => $third->id, 'score' => 20]);
        [$results] = app(ResultsCalculator::class)->calculate($this->event);
        $this->assertSame([1, 1, 3, null], array_column($results, 'rank'));
        $categories = app(ResultsCalculator::class)->categoryResults($results, $this->criteria);
        $this->assertSame([1, 1, 3, null], array_column($categories, 'rank'));
        $this->assertSame(['First', 'Second', 'Third', 'Unscored'], array_map(fn ($r) => $r['contestant']->name, $results));
    }

    public function test_progress_ignores_foreign_criteria_and_distinguishes_saved_from_finalized(): void
    {
        $this->submit();
        $otherEvent = Event::create(['name' => 'Other', 'date' => '2026-12-04']);
        $other = Criteria::create(['event_id' => $otherEvent->id, 'name' => 'Foreign']);
        Score::create($this->payload(['judge_id' => $this->judge->id, 'criteria_id' => $other->id]));
        $progress = app(ResultsCalculator::class)->progress($this->event);
        $this->assertSame(1, $progress['submitted']);
        $this->assertFalse($progress['ready']);
        $this->post(route('scores.finalize'));
        $this->assertTrue(app(ResultsCalculator::class)->progress($this->event)['ready']);
    }

    public function test_overrides_do_not_replace_individual_judge_scores(): void
    {
        $this->submit();
        Tabulation::create(['contestant_id' => $this->contestant->id, 'total_score' => 99]);
        [$overall] = app(ResultsCalculator::class)->calculate($this->event);
        [$individual] = app(ResultsCalculator::class)->calculate($this->event, null, $this->judge->id);
        $this->assertEquals(99, $overall[0]['total_score']);
        $this->assertEquals(80, $individual[0]['total_score']);
    }
}
