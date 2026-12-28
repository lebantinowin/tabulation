<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Contestant;
use App\Models\Criteria;
use App\Models\Event;
use App\Models\Score;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class RecordDeletion
{
    public function deleteMany(string $resource, array $ids, bool $force, ?int $eventId): void
    {
        DB::transaction(function () use ($resource, $force, $ids, $eventId) {
            $query = match ($resource) {
                'events' => Event::query(),
                'judges' => User::where('role', 'judge'),
                'contestants' => Contestant::query(),
                'criteria' => Criteria::query(),
                'system-admins' => User::where('role', 'admin'),
                'scores' => Score::query(),
            };

            if ($force) {
                $query->onlyTrashed();
            } elseif ($eventId && in_array($resource, ['judges', 'contestants', 'criteria'], true)) {
                $query->where('event_id', $eventId);
            }

            $records = $query->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            if ($records->count() !== count($ids)) {
                throw ValidationException::withMessages([
                    'ids' => 'Some selected items are no longer available. Nothing was deleted. Refresh and try again.',
                ])->errorBag('bulk');
            }

            if ($resource === 'judges') {
                $events = Event::withTrashed()->whereKey($records->pluck('event_id')->filter()->unique()->all())
                    ->orderBy('id')->lockForUpdate()->get();
                abort_if($events->contains('results_locked', true), 423, 'Reopen results before deleting judges.');
            }

            foreach ($records as $record) {
                if ($force) {
                    $this->forceDelete($record);
                } else {
                    $this->delete($record);
                }
            }
        }, 3);
    }

    public function delete(Event|Contestant|Criteria|User $record): void
    {
        [$action, $label, $file] = match (true) {
            $record instanceof Event => ['event_deleted', 'event', null],
            $record instanceof Contestant => ['contestant_deleted', 'contestant', null],
            $record instanceof Criteria => ['criteria_deleted', 'criteria', null],
            $record->isJudge() => ['judge_deleted', 'judge', $record->image],
            $record->role === 'admin' => ['admin_account_deleted', 'admin account', null],
            default => abort(403),
        };

        $record->delete();
        AuditLog::log($action, "Deleted {$label}: {$record->name}");

        // A later item can still fail and roll back the entire selection.
        if ($file) {
            DB::afterCommit(fn () => Storage::disk('public')->delete($file));
        }
    }

    public function forceDelete(Event|Contestant|User|Score $record): void
    {
        abort_unless($record->trashed(), 404);
        [$action, $description] = match (true) {
            $record instanceof Event => ['event_force_deleted', "event: {$record->name}"],
            $record instanceof Contestant => ['contestant_force_deleted', "contestant: {$record->name}"],
            $record instanceof Score => ['score_force_deleted', "score ID: {$record->id}"],
            $record->isJudge() => ['judge_force_deleted', "judge: {$record->name}"],
            default => abort(403),
        };

        $record->forceDelete();
        AuditLog::log($action, "Permanently deleted {$description}");

        // Restorable events and later rounds can share the same banner.
        if ($record instanceof Event && $record->banner) {
            $banner = $record->banner;
            DB::afterCommit(function () use ($banner) {
                if (! Event::withTrashed()->where('banner', $banner)->exists()) {
                    Storage::disk('public')->delete($banner);
                }
            });
        }
    }
}
