<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Contestant;
use App\Models\Criteria;
use App\Models\Event;
use App\Models\Score;
use App\Models\User;
use Closure;
use Illuminate\Support\Collection;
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

            abort_unless(User::whereKey($judge->id)->where('event_id', $event->id)
                ->where('role', 'judge')->where('is_active', true)->exists(), 403);

            return $callback($event);
        }, 3);
    }

    public function save(User $judge, array $data, ?Score $original = null): Score
    {
        return $this->change($judge, function (Event $event) use ($judge, $data, $original) {
            $this->checkRevision($event, $data['score_revision'] ?? null);
            unset($data['score_revision']);
            $contestant = Contestant::where('event_id', $event->id)->findOrFail($data['contestant_id']);
            $criteria = Criteria::where('event_id', $event->id)->findOrFail($data['criteria_id']);
            if ($data['score'] > $criteria->max_points) {
                throw ValidationException::withMessages(['score' => 'The score exceeds the current criterion maximum.']);
            }
            if ($original) {
                abort_unless($original->judge_id == $judge->id, 403);
                if ($original->contestant_id != $contestant->id || $original->criteria_id != $criteria->id) {
                    throw ValidationException::withMessages(['score' => 'Edit the score for its original contestant and criterion.']);
                }
            }

            $score = Score::withTrashed()->where('judge_id', $judge->id)
                ->where('contestant_id', $contestant->id)->where('criteria_id', $criteria->id)
                // Some older installations have an active score and an older recycled copy.
                ->orderByRaw('CASE WHEN deleted_at IS NULL THEN 0 ELSE 1 END')->orderByDesc('id')
                ->lockForUpdate()->first();
            $creating = ! $score || $score->trashed();
            abort_if($score && ! $score->trashed() && $score->finalized_at, 423, 'Cannot update a finalized score.');
            if (! $score) {
                $score = new Score(['judge_id' => $judge->id]);
            }
            if ($score->trashed()) {
                $score->finalized_at = null;
                $score->deleted_at = null;
            }
            $score->fill($data)->save();
            AuditLog::log($creating ? 'score_created' : 'score_update', 'Saved score for contestant "'.$contestant->name.'" criteria "'.$criteria->name.'"');

            return $score;
        });
    }

    private function checkRevision(Event $event, ?int $revision): void
    {
        if ($revision !== null && $revision !== (int) $event->score_revision) {
            throw ValidationException::withMessages(['score' => 'An administrator reset these scores. Reload the sheet before scoring again.']);
        }
    }

    public function isFinalized(User $judge, Event $event, ?Collection $scores = null): bool
    {
        $expected = $event->criteria->count() * $event->contestants->count();
        if (! $expected) {
            return false;
        }
        $scores ??= Score::where('judge_id', $judge->id)
            ->whereIn('criteria_id', $event->criteria->modelKeys())
            ->whereIn('contestant_id', $event->contestants->modelKeys())->get();

        return $scores->count() === $expected && $scores->every(fn ($score) => $score->finalized_at !== null)
            && $scores->unique(fn ($score) => $score->contestant_id.':'.$score->criteria_id)->count() === $expected;
    }

    public function finalize(User $judge, ?int $revision = null): void
    {
        $this->change($judge, function (Event $event) use ($judge, $revision) {
            $this->checkRevision($event, $revision);
            $criteria = $event->criteria;
            $contestants = $event->contestants;
            if (! SantiagoRounds::validSetup($event, $criteria, $contestants->count())) {
                throw ValidationException::withMessages(['scores' => 'Ask the administrator to check the round setup before finalizing.']);
            }

            $expected = $criteria->count() * $contestants->count();
            $scores = Score::where('judge_id', $judge->id)
                ->whereIn('criteria_id', $criteria->modelKeys())
                ->whereIn('contestant_id', $contestants->modelKeys())
                ->lockForUpdate()->get();

            // Count distinct cells so two submissions cannot stand in for a missing score.
            if (! $expected || $scores->count() !== $expected
                || $scores->unique(fn ($score) => $score->contestant_id.':'.$score->criteria_id)->count() !== $expected) {
                throw ValidationException::withMessages(['scores' => 'Save one score for every contestant and criterion before finalizing.']);
            }
            $limits = $criteria->pluck('max_points', 'id');
            if ($scores->contains(fn ($score) => $score->score < 0 || $score->score > $limits[$score->criteria_id])) {
                throw ValidationException::withMessages(['scores' => 'Correct scores outside the criterion limits before finalizing.']);
            }

            $pending = $scores->whereNull('finalized_at');
            if ($pending->isNotEmpty()) {
                Score::whereKey($pending->modelKeys())->update(['finalized_at' => now()]);
                AuditLog::log('scores_finalized', 'Finalized '.$expected.' scores for event '.$event->id);
            }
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
            abort_if($scores->whereNotNull('finalized_at')->isNotEmpty(), 423, 'Cannot delete a finalized score.');

            foreach ($scores as $score) {
                $score->delete();
                AuditLog::log('score_deleted', 'Deleted score '.$score->id);
            }
        });
    }
}
