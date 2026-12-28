<?php

namespace App\Services;

use App\Models\Criteria;
use App\Models\Event;
use App\Models\Score;
use App\Models\Tabulation;
use App\Models\User;

class ResultsCalculator
{
    public function calculate(Event $event, ?int $criterionId = null, ?int $judgeId = null): array
    {
        $contestants = $event->contestants()->get();
        $criteria = Criteria::where('event_id', $event->id)->when($criterionId, fn ($q) => $q->whereKey($criterionId))->get();
        $scores = Score::whereIn('contestant_id', $contestants->modelKeys())->whereIn('criteria_id', $criteria->modelKeys())->get();
        $judges = User::withTrashed()->where('role', 'judge')->where(function ($query) use ($event, $scores) {
            $query->where(fn ($q) => $q->where('event_id', $event->id)->whereNull('deleted_at'))
                ->orWhereIn('id', $scores->pluck('judge_id'));
        })->orderBy('judge_number')->orderBy('name')->get();
        if ($judgeId) {
            $judges = $judges->where('id', $judgeId)->values();
        }
        $scores = $scores->whereIn('judge_id', $judges->modelKeys());
        $overrides = Tabulation::whereIn('contestant_id', $contestants->modelKeys())->get()->keyBy('contestant_id');
        $results = [];
        foreach ($contestants as $contestant) {
            $ownScores = $scores->where('contestant_id', $contestant->id);
            $breakdown = [];
            $total = 0;
            foreach ($criteria as $criterion) {
                $cellScores = $ownScores->where('criteria_id', $criterion->id);
                $average = $cellScores->avg('score') ?? 0;
                // Keep unrounded contributions until the full panel total is calculated.
                $weighted = $criterion->contribution($average, $event);
                $total += $criterionId ? $average : $weighted;
                $breakdown[$criterion->id] = ['criteria' => $criterion, 'average' => $average, 'weighted' => $weighted, 'total' => $cellScores->sum('score'), 'scores' => $cellScores];
            }
            $override = $overrides->get($contestant->id);
            $overridden = ! $criterionId && ! $judgeId && $override?->total_score !== null;
            $complete = $criteria->isEmpty() ? 0 : $judges->filter(function ($judge) use ($ownScores, $criteria) {
                $sheet = $ownScores->where('judge_id', $judge->id);

                return $sheet->count() === $criteria->count() && $sheet->pluck('criteria_id')->unique()->count() === $criteria->count();
            })->count();
            $results[] = [
                'contestant' => $contestant, 'total_score' => round($overridden ? $override->total_score : $total, 2),
                'average_score' => $ownScores->avg('score') ?? 0, 'criteria_scores' => $breakdown,
                'scores' => $ownScores, 'is_overridden' => $overridden, 'message' => $override?->message,
                'has_scores' => $overridden || $ownScores->isNotEmpty(), 'completed_judges' => $complete,
                'total_assigned_judges' => $judges->count(),
            ];
        }

        $results = $this->rank($results, 'total_score');
        if (! $criterionId && ! $judgeId && $event->results_locked && $event->scoring_preset === SantiagoRounds::FINAL) {
            foreach ($results as &$row) {
                $row['rank'] = $overrides->get($row['contestant']->id)?->rank ?? $row['rank'];
                $row['placement'] = SantiagoRounds::PLACEMENTS[$row['rank']] ?? null;
            }
            unset($row);
            usort($results, fn ($a, $b) => $a['rank'] <=> $b['rank']);
        }

        return [$results, $criteria, $judges];
    }

    public function categoryResults(array $results, Criteria $criterion): array
    {
        $rows = array_map(function ($result) use ($criterion) {
            $cell = $result['criteria_scores'][$criterion->id];

            return ['contestant' => $result['contestant'], 'average' => $cell['average'], 'total' => $cell['total'],
                'weighted' => round($cell['weighted'], 2), 'scores' => $cell['scores'], 'scores_count' => $cell['scores']->count(),
                'weight' => $criterion->weight, 'max_points' => $criterion->max_points, 'has_scores' => $cell['scores']->isNotEmpty()];
        }, $results);

        return $this->rank($rows, 'weighted');
    }

    private function rank(array $results, string $field): array
    {
        usort($results, fn ($a, $b) => ($b['has_scores'] <=> $a['has_scores'])
            ?: ($b[$field] <=> $a[$field]) ?: ($a['contestant']->number <=> $b['contestant']->number));
        $previous = null;
        $rank = null;
        foreach ($results as $index => &$row) {
            if ($row['has_scores'] && $row[$field] !== $previous) {
                $rank = $index + 1;
                $previous = $row[$field];
            }
            $row['rank'] = $row['has_scores'] ? $rank : null;
        }
        unset($row);

        return $results;
    }

    public function progress(Event $event): array
    {
        [$results, $criteria, $judges] = $this->calculate($event);
        $expected = count($results) * $criteria->count();
        $maximum = $criteria->sum('max_points');
        $scoresValid = collect($results)->every(fn ($result) =>
            (! $event->usesPoints() || ($result['total_score'] >= 0 && $result['total_score'] <= $maximum))
            && collect($result['criteria_scores'])->every(fn ($cell) =>
                $cell['scores']->pluck('judge_id')->duplicates()->isEmpty()
                && $cell['scores']->every(fn ($score) => $score->score >= 0 && $score->score <= $cell['criteria']->max_points)
            )
        );
        $rows = $judges->map(function ($judge) use ($results, $expected) {
            $scores = collect($results)->flatMap(fn ($row) => $row['scores']->where('judge_id', $judge->id)->values())
                ->unique(fn ($score) => $score->contestant_id.':'.$score->criteria_id);

            return ['judge' => $judge, 'submitted' => $scores->count(), 'finalized' => $scores->whereNotNull('finalized_at')->count(),
                'expected' => $expected, 'missing' => max(0, $expected - $scores->count()),
                'percent' => $expected ? (int) round($scores->count() / $expected * 100) : 0,
                'last_saved_at' => $scores->max('updated_at')];
        });

        return ['judges' => $rows, 'expected' => $expected * $judges->count(),
            'submitted' => $rows->sum('submitted'), 'finalized' => $rows->sum('finalized'),
            'ready' => $scoresValid && $expected > 0 && $judges->isNotEmpty() && $rows->every(fn ($row) => $row['submitted'] === $expected && $row['finalized'] === $expected),
            'scores_valid' => $scoresValid,
            'setup_valid' => SantiagoRounds::validSetup($event, $criteria, count($results)),
            'maximum' => $event->usesPoints() ? $maximum : 100,
            'weights_valid' => $criteria->isNotEmpty()
                && $criteria->every(fn ($criterion) => $criterion->max_points > 0)
                && ($event->usesPoints() || (abs($criteria->sum('weight') - 100) < 0.001
                    && $criteria->every(fn ($criterion) => $criterion->weight >= 0))),
            'ties' => $event->scoring_preset === SantiagoRounds::FINAL && ! $event->results_locked
                ? collect($results)->whereNotNull('rank')->groupBy('rank')->filter(fn ($group) => $group->count() > 1)
                : collect(),
        ];
    }
}
