<?php

namespace App\Models\Concerns;

use App\Models\Criteria;
use App\Models\Event;
use Closure;
use Illuminate\Support\Facades\DB;

trait ProtectsFinalizedEvent
{
    public function save(array $options = [])
    {
        return $this->withinUnlockedEvent(fn () => parent::save($options));
    }

    public function delete()
    {
        return $this->withinUnlockedEvent(fn () => parent::delete());
    }

    private function withinUnlockedEvent(Closure $change): mixed
    {
        return DB::transaction(function () use ($change) {
            $ids = array_filter([$this->event_id, $this->getOriginal('event_id')]);
            $events = Event::withTrashed()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            abort_if($events->contains('results_locked', true), 423, 'Reopen results before changing event participants or criteria.');

            // A criterion deletion cascades to scores, including finalized judge sheets.
            if ($this instanceof Criteria) {
                abort_if($events->contains(fn (Event $event) => $event->criteriaAreLocked()), 423, 'Finalized Miss Santiago score sheets cannot be changed.');
            }

            return $change();
        }, 3);
    }
}
