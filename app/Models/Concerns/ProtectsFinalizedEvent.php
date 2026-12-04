<?php

namespace App\Models\Concerns;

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
            $events = Event::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            abort_if($events->contains('results_locked', true), 423, 'Reopen results before changing event participants or criteria.');

            return $change();
        }, 3);
    }
}
