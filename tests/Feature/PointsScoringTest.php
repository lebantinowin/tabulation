<?php

namespace Tests\Feature;

use App\Models\Contestant;
use App\Models\Criteria;
use App\Models\Event;
use App\Models\Score;
use App\Models\User;
use App\Services\ResultsCalculator;
use App\Services\SantiagoRounds;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PointsScoringTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private array $fields = ['name' => 'Show', 'date' => '2026-12-04', 'status' => 'ongoing'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        $this->admin = User::factory()->create(['role' => 'superadmin', 'is_active' => true]);
        $this->actingAs($this->admin);
    }

    private function judge(Event $event): User
    {
        return User::factory()->create(['role' => 'judge', 'event_id' => $event->id, 'is_active' => true]);
    }

    private function fillSheet(Event $event, User $judge, array $totals): void
    {
        foreach ($event->contestants as $index => $contestant) {
            foreach ($event->criteria as $criterion) {
                Score::create([
                    'judge_id' => $judge->id, 'contestant_id' => $contestant->id,
                    'criteria_id' => $criterion->id, 'score' => $totals[$index] / $event->criteria->count(),
                ]);
            }
        }
        $this->actingAs($judge)->post(route('scores.finalize'))->assertSessionHas('success');
        $this->actingAs($this->admin);
    }

    public function test_percentage_remains_default_and_points_do_not_require_weights(): void
    {
        $this->get(route('events.create'))->assertOk()->assertSee('Percentage-Based');
        $this->post(route('events.store'), $this->fields)->assertSessionHas('success');
        $event = Event::sole();
        $this->assertSame('percentage', $event->scoring_method);
        $criterion = ['event_id' => $event->id, 'name' => 'Talent', 'max_points' => 75];
        $this->postJson(route('criteria.store'), $criterion)->assertJsonValidationErrors('weight');
        $this->putJson(route('events.update', $event), $this->fields + ['scoring_method' => 'invalid'])->assertJsonValidationErrors('scoring_method');
        $this->put(route('events.update', $event), $this->fields + ['scoring_method' => 'points'])->assertSessionHas('success');
        $this->get(route('criteria.create', ['event_id' => $event->id]))->assertOk()->assertSee('id="weight-field"  hidden', false);
        $this->post(route('criteria.store'), $criterion)->assertSessionHas('success');
        $saved = Criteria::sole();
        $this->get(route('criteria.edit', $saved))->assertOk();
        $this->put(route('criteria.update', $saved), $criterion + ['weight' => 80])->assertSessionHas('success');
        $this->assertEquals(0, $saved->fresh()->weight);
        $this->get(route('criteria.show', $saved))->assertOk()->assertSee('75')->assertDontSee('Weight</label>', false);
        $this->get(route('events.show', $event))->assertOk()->assertSee('POINTS-BASED')->assertDontSee('75 points possible')->assertDontSee('Criteria weights must total');
        $this->put(route('events.update', $event), $this->fields)->assertSessionHas('success');
        $this->assertTrue($event->fresh()->usesPoints());
        $judge = $this->judge($event);
        $contestant = $event->contestants()->create(['name' => 'A', 'number' => 1]);
        $payload = ['contestant_id' => $contestant->id, 'criteria_id' => $saved->id];
        $this->actingAs($judge)->postJson(route('scores.store'), $payload + ['score' => 75.01])->assertJsonValidationErrors('score');
        $this->postJson(route('scores.store'), $payload + ['score' => 74.25])->assertOk();
        $this->actingAs($this->admin)->get(route('events.edit', $event))->assertOk()->assertSee('scoring method is fixed');
        $this->putJson(route('events.update', $event), $this->fields + ['scoring_method' => 'percentage'])->assertJsonValidationErrors('scoring_method');
        $this->postJson(route('tabulation.override'), ['contestant_id' => $contestant->id, 'total_score' => 75.01])->assertJsonValidationErrors('total_score');
        $this->postJson(route('tabulation.lock'), ['event_id' => $event->id])->assertUnprocessable();
        $this->assertTrue($event->fresh()->usesPoints());
        $this->assertEquals(74.25, app(ResultsCalculator::class)->calculate($event->fresh())[0][0]['total_score']);
    }

    public function test_points_average_unscaled_judge_totals_and_use_the_same_limits_in_reports(): void
    {
        $event = Event::create($this->fields + ['scoring_method' => 'points']);
        $event->contestants()->create(['name' => 'Alex', 'number' => 1]);
        foreach (range(1, 5) as $number) {
            $event->criteria()->create(['name' => 'Category '.$number, 'max_points' => 10, 'weight' => 99]);
        }
        foreach ([43, 45, 47] as $total) {
            $this->fillSheet($event, $judge = $this->judge($event), [$total]);
        }
        $this->post(route('tabulation.lock'), ['event_id' => $event->id])->assertSessionHas('success');
        $event->refresh();
        $this->assertTrue($event->results_locked);
        $this->get(route('results.show', $event))->assertOk()->assertSee('45.00 / 50')->assertSee('9.00 / 10')->assertDontSee('99.00%');
        $this->get(route('tabulation.results', ['event_id' => $event->id]))->assertOk()->assertSee('45.00 / 50');
        $this->actingAs($judge)->get(route('results.show', $event))->assertOk()->assertSee('47.00 / 50')->assertDontSee('45.00 / 50');
        $this->get(route('scores.index'))->assertOk()->assertSee('POINTS-BASED')->assertDontSee('50 points possible')->assertDontSee('Weight 99');
        $this->actingAs($this->admin);
        $csv = $this->get(route('tabulation.export', ['event_id' => $event->id]))->assertOk()->streamedContent();
        $this->assertStringContainsString('Total Score / 50', $csv);
        $this->assertStringContainsString('9.00,9.00,9.00,9.00,9.00,45.00', $csv);
        $criterion = $event->criteria->first();
        $csv = $this->get(route('tabulation.export-category', $criterion))->assertOk()->streamedContent();
        $this->assertStringContainsString('Category 1 (10 points)', $csv);
        $this->assertStringContainsString('Alex,9.00', $csv);
        foreach ([
            route('tabulation.print', ['event_id' => $event->id]),
            route('tabulation.print-judge', [$event->id, $judge->id]),
            route('tabulation.print-category', $criterion),
        ] as $route) {
            $pdf = $this->get($route)->assertOk()->streamedContent();
            $this->assertStringStartsWith('%PDF-', $pdf);
        }
    }

    public function test_locked_custom_points_event_can_open_part_two_with_ranked_contestants(): void
    {
        $event = Event::create($this->fields + ['scoring_method' => 'points']);
        $event->criteria()->create(['name' => 'Performance', 'max_points' => 100, 'weight' => 0]);
        foreach (range(1, 6) as $number) {
            $event->contestants()->create(['name' => 'Contestant '.$number, 'number' => $number]);
        }
        $this->fillSheet($event, $this->judge($event), [60, 100, 90, 80, 70, 50]);
        $event->forceFill(['results_locked' => true])->save();

        $this->get(route('events.part2', $event))
            ->assertOk()
            ->assertSee('The highest scores are preselected.')
            ->assertSee('Rank 1 · 100.00 / 100')
            ->assertSee('Contestant 6');
    }

    public function test_follow_up_round_from_locked_event_starts_unlocked_and_clones_contestants(): void
    {
        $event = Event::create($this->fields + ['scoring_method' => 'points']);
        $contestant = $event->contestants()->create(['name' => 'Finalist', 'number' => 1]);
        $judge = $this->judge($event);
        $event->forceFill(['results_locked' => true, 'score_revision' => 7])->save();

        $this->post(route('events.storePart2', $event), [
            'name' => 'Next Round', 'contestants' => [$contestant->id], 'judges' => [$judge->id],
        ])->assertSessionHas('success');

        $child = $event->children()->sole();
        $this->assertFalse($child->results_locked);
        $this->assertSame(0, $child->score_revision);
        $this->assertSame(['Finalist'], $child->contestants->pluck('name')->all());
        $this->assertTrue($event->fresh()->results_locked);
    }

    public function test_miss_santiago_advancement_and_official_tie_decisions_keep_scores_intact(): void
    {
        $this->postJson(route('events.store'), $this->fields + ['scoring_preset' => SantiagoRounds::PRELIMS])
            ->assertJsonValidationErrors('scoring_preset');
        $this->post(route('events.store'), $this->fields + [
            'scoring_method' => 'points', 'scoring_preset' => SantiagoRounds::PRELIMS,
        ])->assertSessionHas('success');
        $event = Event::sole();
        $this->assertSame(50, $event->maximumScore());
        $this->assertSame(SantiagoRounds::CRITERIA[SantiagoRounds::PRELIMS], $event->criteria->pluck('name')->all());
        foreach (range(1, 7) as $number) {
            $event->contestants()->create(['number' => $number, 'name' => 'Entry '.$number]);
        }
        $judge = $this->judge($event);
        $ids = $event->contestants->modelKeys();
        $next = ['name' => 'Final', 'judges' => [$judge->id], 'contestants' => [$ids[0], $ids[1], $ids[2], $ids[3], $ids[5]]];
        $this->postJson(route('events.storePart2', $event), $next)->assertJsonValidationErrors('contestants');
        $this->fillSheet($event, $judge, [44, 49, 48, 47, 39, 39, 34]);
        $this->actingAs($judge)->deleteJson(route('scores.destroy', Score::first()))->assertStatus(423);
        $this->actingAs($this->admin)->postJson(route('tabulation.override'), ['contestant_id' => $ids[0], 'total_score' => 50])->assertStatus(423);
        $this->deleteJson(route('criteria.destroy', $event->criteria->first()))->assertStatus(423);
        $this->post(route('tabulation.lock'), ['event_id' => $event->id])->assertSessionHas('success');
        $this->get(route('events.part2', $event))->assertOk()->assertSee('Tie at the Top 5 cutoff')->assertSee('49.00 / 50');
        $this->postJson(route('events.storePart2', $event), ['contestants' => [$ids[0], $ids[1], $ids[2], $ids[3], $ids[6]]] + $next)->assertJsonValidationErrors('contestants');
        $this->postJson(route('events.storePart2', $event), ['judges' => [$this->admin->id]] + $next)->assertJsonValidationErrors('judges');
        $this->post(route('events.storePart2', $event), $next)->assertSessionHas('success');
        $final = $event->children()->sole();
        $this->assertSame([1, 2, 3, 4, 6], $final->contestants->pluck('number')->all());
        $this->assertTrue($final->usesPoints());
        $this->assertFalse($final->results_locked);
        $this->assertSame(20, $final->maximumScore());
        $this->assertSame(SantiagoRounds::CRITERIA[SantiagoRounds::FINAL], $final->criteria->pluck('name')->all());
        $this->assertSame($final->id, $judge->refresh()->event_id);
        $calculator = app(ResultsCalculator::class);
        $this->assertSame(0, $calculator->progress($final)['submitted']);
        $this->assertTrue($event->fresh()->results_locked);
        $this->assertEquals(49, $calculator->calculate($event->fresh())[0][0]['total_score']);
        $this->fillSheet($final, $judge, [18.5, 18.5, 18, 17, 16]);
        $this->get(route('events.show', $final))->assertOk()->assertSee('Official tie decisions');
        $this->get(route('results.show', $final))->assertOk()->assertDontSee('1st Runner-Up</strong>', false);
        $lock = ['event_id' => $final->id];
        [$first, $second] = $final->contestants->modelKeys();
        $this->postJson(route('tabulation.lock'), $lock)->assertJsonValidationErrors('placements');
        $this->postJson(route('tabulation.lock'), $lock + ['placements' => [$first => 1, $second => 1]])->assertUnprocessable();
        $this->postJson(route('tabulation.lock'), $lock + ['placements' => [$first => 3, $second => 1]])->assertUnprocessable();
        $this->post(route('tabulation.lock'), $lock + ['placements' => [$first => 2, $second => 1]])->assertSessionHas('success');
        [$results] = $calculator->calculate($final->fresh());
        $this->assertSame([1, 2, 3, 4, 5], array_column($results, 'rank'));
        $this->assertSame($second, $results[0]['contestant']->id);
        $this->assertEquals(18.5, $results[0]['total_score']);
        $this->assertEquals(18.5, $results[1]['total_score']);
        $this->assertSame(array_values(SantiagoRounds::PLACEMENTS), array_column($results, 'placement'));
        $this->get(route('results.show', $final))->assertOk()->assertSee('18.50 / 20')->assertSee('4th Runner-Up');
        $this->assertSame([1, 1, 3, 4, 5], array_column($calculator->calculate($final->fresh(), null, $judge->id)[0], 'rank'));
        $this->assertDatabaseCount('scores', 45);
        $this->postJson(route('events.resetScores', $final))->assertStatus(423);
        $this->post(route('tabulation.unlock'), $lock)->assertSessionHas('success');
        $this->post(route('events.resetScores', $final))->assertSessionHas('success');
        $this->assertSame(0, $calculator->progress($final->fresh())['finalized']);
        $this->assertSame(35, $calculator->progress($event->fresh())['finalized']);
    }

    public function test_public_rankings_support_both_methods_without_an_admin_session(): void
    {
        foreach (['points' => '8.00 / 10', 'percentage' => '80.00%'] as $method => $display) {
            $event = Event::create($this->fields + ['scoring_method' => $method]);
            $event->criteria()->create(['name' => 'Skill', 'max_points' => 10, 'weight' => 100]);
            $event->contestants()->create(['name' => 'Contestant', 'number' => 1]);
            $this->fillSheet($event, $this->judge($event), [8]);
            auth()->logout();
            $this->get(route('results.show', $event))->assertOk()->assertSee($display)->assertDontSee('Configure PDF Signatories');
        }
    }

    public function test_template_can_be_applied_once_to_an_empty_event(): void
    {
        $event = Event::create($this->fields);
        $this->get(route('events.edit', $event))->assertOk()->assertSee('Criteria template');
        $data = $this->fields + ['scoring_method' => 'points', 'scoring_preset' => SantiagoRounds::PRELIMS];
        $this->put(route('events.update', $event), $data)->assertSessionHas('success');
        $this->assertSame(50, $event->fresh()->maximumScore());
        $this->putJson(route('events.update', $event), $data)->assertJsonValidationErrors('scoring_preset');
        $this->assertDatabaseCount('criteria', 5);
    }

    public function test_points_are_rounded_only_after_averaging_the_full_score_sheets(): void
    {
        $event = Event::create($this->fields + ['scoring_method' => 'points']);
        $contestant = $event->contestants()->create(['name' => 'A', 'number' => 1]);
        $event->criteria()->create(['name' => 'One', 'weight' => 0, 'max_points' => 50]);
        $event->criteria()->create(['name' => 'Two', 'weight' => 0, 'max_points' => 100]);
        foreach ([88, 88.02, 88] as $total) {
            $this->fillSheet($event, $this->judge($event), [$total]);
        }
        $this->assertSame(150, $event->maximumScore());
        $this->assertEquals(88.01, app(ResultsCalculator::class)->calculate($event)[0][0]['total_score']);
        $this->post(route('tabulation.override'), ['contestant_id' => $contestant->id, 'total_score' => 120.5])->assertSessionHas('success');
        $this->get(route('results.show', $event))->assertOk()->assertSee('120.50 / 150');
    }

    public function test_percentage_events_keep_manual_part_two_and_weighted_results(): void
    {
        $event = Event::create($this->fields);
        $entrant = $event->contestants()->create(['name' => 'Z', 'number' => 1]);
        $event->criteria()->create(['name' => 'Performance', 'weight' => 100, 'max_points' => 20]);
        $judge = $this->judge($event);
        $this->fillSheet($event, $judge, [15]);
        $this->putJson(route('events.update', $event), $this->fields + ['scoring_method' => 'points'])->assertJsonValidationErrors('scoring_method');
        $this->post(route('events.storePart2', $event), ['name' => 'Next', 'contestants' => [$entrant->id], 'judges' => [$judge->id]])->assertSessionHas('success');
        $this->assertFalse($event->children()->sole()->usesPoints());
        $this->get(route('results.show', $event))->assertOk()->assertSee('75.00%');
        $this->post(route('tabulation.lock'), ['event_id' => $event->id])->assertSessionHas('success');
    }
}
