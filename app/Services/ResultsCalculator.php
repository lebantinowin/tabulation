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
                $weighted = ($average / max(1, $criterion->max_points)) * $criterion->weight;
                $total += $criterionId ? $average : $weighted;
                $breakdown[$criterion->id] = ['criteria' => $criterion, 'average' => $average, 'weighted' => $weighted, 'total' => $cellScores->sum('score'), 'scores' => $cellScores];
            }
            $override = $overrides->get($contestant->id);
            $overridden = ! $criterionId && ! $judgeId && $override?->total_score !== null;
            $complete = $criteria->isEmpty() ? 0 : $judges->filter(fn ($judge) => $ownScores->where('judge_id', $judge->id)->count() === $criteria->count())->count();
            $results[] = [
                'contestant' => $contestant, 'total_score' => round($overridden ? $override->total_score : $total, 2),
                'average_score' => $ownScores->avg('score') ?? 0, 'criteria_scores' => $breakdown,
                'scores' => $ownScores, 'is_overridden' => $overridden, 'message' => $override?->message,
                'has_scores' => $overridden || $ownScores->isNotEmpty(), 'completed_judges' => $complete,
                'total_assigned_judges' => $judges->count(),
            ];
        }

        return [$this->rank($results, 'total_score'), $criteria, $judges];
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
        $scoresValid = collect($results)->every(fn ($result) => collect($result['criteria_scores'])->every(
            fn ($cell) => $cell['scores']->every(fn ($score) => $score->score >= 0 && $score->score <= $cell['criteria']->max_points)
        ));
        $rows = $judges->map(function ($judge) use ($results, $expected) {
            $scores = collect($results)->flatMap(fn ($row) => $row['scores']->where('judge_id', $judge->id)->values());

            return ['judge' => $judge, 'submitted' => $scores->count(), 'locked' => $scores->where('is_locked', true)->count(),
                'expected' => $expected, 'missing' => max(0, $expected - $scores->count()),
                'percent' => $expected ? (int) round($scores->count() / $expected * 100) : 0,
                'last_saved_at' => $scores->max('updated_at')];
        });

        return ['judges' => $rows, 'expected' => $expected * $judges->count(),
            'submitted' => $rows->sum('submitted'), 'locked' => $rows->sum('locked'),
            'ready' => $scoresValid && $expected > 0 && $judges->isNotEmpty() && $rows->every(fn ($row) => $row['submitted'] === $expected && $row['locked'] === $expected),
            'scores_valid' => $scoresValid,
            'weights_valid' => abs($criteria->sum('weight') - 100) < 0.001 && $criteria->every(fn ($criterion) => $criterion->weight >= 0 && $criterion->max_points > 0)];
    }
}
