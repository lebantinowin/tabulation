<?php

namespace App\Services;

use App\Models\Contestant;
use App\Models\Event;
use App\Models\Score;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class BulkSelection
{
    /** The same list, before pagination, for rendering and selecting records. */
    public static function listing(string $resource, bool $trash = false, ?int $filterEventId = null): Builder
    {
        $query = match ($resource) {
            'events' => Event::query(),
            'judges' => User::where('role', 'judge'),
            'contestants' => Contestant::query(),
            'system-admins' => User::where('role', 'admin'),
            'scores' => Score::query(),
            default => abort(404),
        };

        // A finalized event still protects its records while in the Recycle Bin.
        if (in_array($resource, ['judges', 'contestants', 'scores'], true)) {
            $relation = $resource === 'scores' ? 'criteria.event' : 'event';
            $query->with([$relation => fn ($event) => $event->withTrashed()]);
        }

        if ($trash) {
            return $query->onlyTrashed();
        }
        if ($resource === 'events') {
            return $query->whereNull('parent_id');
        }
        if ($filterEventId && in_array($resource, ['judges', 'contestants'], true)) {
            $eventIds = Event::where('parent_id', $filterEventId)->pluck('id')->push($filterEventId);
            $query->where(function (Builder $list) use ($resource, $eventIds, $filterEventId) {
                $list->whereIn('event_id', $eventIds);
                if ($resource === 'judges') {
                    // Include judges who scored this event before moving to a later round.
                    $list->orWhereHas('scores.contestant', fn ($q) => $q->where('event_id', $filterEventId));
                }
            });
        }

        return $query;
    }

    public static function eligibleIds(string $resource, bool $trash, ?int $filterEventId): array
    {
        $query = self::listing($resource, $trash, $filterEventId);
        $locked = fn ($event) => $event->withTrashed()->where('results_locked', true);
        match ($resource) {
            'judges', 'contestants' => $query->whereDoesntHave('event', $locked),
            'scores' => $query->whereDoesntHave('criteria.event', $locked),
            default => null,
        };

        return $query->orderBy('id')->pluck('id')->all();
    }

    public static function version(array $ids): string
    {
        // Keep the full ID list on the server. A count alone cannot detect replaced rows.
        return hash('sha256', implode(',', $ids));
    }
}
