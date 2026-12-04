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
                $total += $criterionId ? $average : ($average / max(1, $criterion->max_points)) * $criterion->weight;
                $breakdown[$criterion->id] = ['criteria' => $criterion, 'average' => $average, 'total' => $cellScores->sum('score'), 'scores' => $cellScores];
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
        usort($results, fn ($a, $b) => ($b['has_scores'] <=> $a['has_scores'])
            ?: ($b['total_score'] <=> $a['total_score']) ?: ($a['contestant']->number <=> $b['contestant']->number));
        $previous = null;
        $rank = null;
        foreach ($results as $index => &$row) {
            if ($row['has_scores'] && $row['total_score'] !== $previous) {
                $rank = $index + 1;
                $previous = $row['total_score'];
            }
            $row['rank'] = $row['has_scores'] ? $rank : null;
        }
        unset($row);

        return [$results, $criteria, $judges];
    }

    public function progress(Event $event): array
    {
        [$results, $criteria, $judges] = $this->calculate($event);
        $expected = count($results) * $criteria->count();
        $rows = $judges->map(function ($judge) use ($results, $expected) {
            $scores = collect($results)->flatMap(fn ($row) => $row['scores']->where('judge_id', $judge->id)->values());

            return ['judge' => $judge, 'submitted' => $scores->count(), 'locked' => $scores->where('is_locked', true)->count(),
                'expected' => $expected, 'missing' => max(0, $expected - $scores->count()),
                'percent' => $expected ? (int) round($scores->count() / $expected * 100) : 0,
                'last_saved_at' => $scores->max('updated_at')];
        });

        return ['judges' => $rows, 'expected' => $expected * $judges->count(),
            'submitted' => $rows->sum('submitted'), 'locked' => $rows->sum('locked'),
            'ready' => $expected > 0 && $judges->isNotEmpty() && $rows->every(fn ($row) => $row['submitted'] === $expected && $row['locked'] === $expected),
            'weights_valid' => abs($criteria->sum('weight') - 100) < 0.001];
    }
}
