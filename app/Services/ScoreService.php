<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Contestant;
use App\Models\Criteria;
use App\Models\Event;
use App\Models\Score;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ScoreService
{
    private function change(User $judge, Closure $callback): mixed
    {
        return DB::transaction(function () use ($judge, $callback) {
            abort_unless($judge->isJudge() && $judge->is_active && $judge->event_id, 403);
            // The same event row is locked by result finalization, so a save cannot race it.
            $event = Event::whereKey($judge->event_id)->lockForUpdate()->firstOrFail();
            abort_if($event->results_locked || $event->is_archived || $event->status === 'completed', 423, 'This event is closed for scoring.');

            return $callback($event);
        }, 3);
    }

    public function save(User $judge, array $data, ?Score $original = null): Score
    {
        return $this->change($judge, function (Event $event) use ($judge, $data, $original) {
            $contestant = Contestant::where('event_id', $event->id)->findOrFail($data['contestant_id']);
            $criteria = Criteria::where('event_id', $event->id)->findOrFail($data['criteria_id']);
            if ($original) {
                abort_unless($original->judge_id == $judge->id, 403);
                if ($original->contestant_id != $contestant->id || $original->criteria_id != $criteria->id) {
                    throw ValidationException::withMessages(['score' => 'Edit the score for its original contestant and criterion.']);
                }
            }

            $score = Score::withTrashed()->where('judge_id', $judge->id)
                ->where('contestant_id', $contestant->id)->where('criteria_id', $criteria->id)
                ->lockForUpdate()->first();
            $creating = ! $score || $score->trashed();
            abort_if($score && ! $score->trashed() && $score->is_locked, 423, 'Cannot update a locked score.');
            if (! $score) {
                $score = new Score(['judge_id' => $judge->id]);
            }
            if ($score->trashed()) {
                $score->is_locked = false;
                $score->locked_at = null;
                $score->deleted_at = null;
            }
            $score->fill($data)->save();
            AuditLog::log($creating ? 'score_created' : 'score_update', 'Saved score for contestant "'.$contestant->name.'" criteria "'.$criteria->name.'"');

            return $score;
        });
    }

    public function lock(User $judge, ?array $ids = null): void
    {
        $this->change($judge, function (Event $event) use ($judge, $ids) {
            $criteriaIds = $event->criteria()->pluck('id');
            $contestantIds = $event->contestants()->pluck('id');
            $all = Score::where('judge_id', $judge->id)->whereIn('criteria_id', $criteriaIds)
                ->whereIn('contestant_id', $contestantIds)->lockForUpdate()->get();
            $selected = $ids === null ? $all : $all->whereIn('id', $ids);
            abort_if($ids !== null && $selected->count() !== count($ids), 403);
            $requiredContestants = $ids === null ? $contestantIds : $selected->pluck('contestant_id')->unique();
            if ($criteriaIds->isEmpty() || $requiredContestants->isEmpty()) {
                throw ValidationException::withMessages(['score_ids' => 'No complete score sheets are available to finalize.']);
            }
            foreach ($requiredContestants as $id) {
                if ($all->where('contestant_id', $id)->count() !== $criteriaIds->count()) {
                    throw ValidationException::withMessages(['score_ids' => 'Score every criterion before finalizing.']);
                }
            }
            Score::whereIn('id', $selected->pluck('id'))->update(['is_locked' => true, 'locked_at' => now()]);
            AuditLog::log('score_locked', 'Finalized '.$selected->count().' scores');
        });
    }

    public function unlock(User $judge, Score $score): void
    {
        $this->change($judge, function (Event $event) use ($judge, $score) {
            $this->assertOwned($judge, $event, $score);
            $score->update(['is_locked' => false, 'locked_at' => null]);
            AuditLog::log('score_unlocked', 'Unlocked score '.$score->id);
        });
    }

    public function delete(User $judge, Score $score): void
    {
        $this->deleteMany($judge, [$score->id]);
    }

    public function deleteMany(User $judge, array $ids): void
    {
        $this->change($judge, function (Event $event) use ($judge, $ids) {
            $scores = Score::whereKey($ids)->where('judge_id', $judge->id)
                ->whereHas('contestant', fn ($query) => $query->where('event_id', $event->id))
                ->whereHas('criteria', fn ($query) => $query->where('event_id', $event->id))
                ->orderBy('id')->lockForUpdate()->get();
            abort_unless($scores->count() === count($ids), 403);
            abort_if($scores->contains('is_locked', true), 423, 'Cannot delete a locked score.');

            foreach ($scores as $score) {
                $score->delete();
                AuditLog::log('score_deleted', 'Deleted score '.$score->id);
            }
        });
    }

    private function assertOwned(User $judge, Event $event, Score $score): void
    {
        $score->refresh();
        abort_unless($score->judge_id == $judge->id && $score->contestant?->event_id == $event->id && $score->criteria?->event_id == $event->id, 403);
    }
}
