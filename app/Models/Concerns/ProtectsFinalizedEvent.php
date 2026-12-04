<?php

namespace App\Models\Concerns;

use App\Models\Event;
use Illuminate\Database\Eloquent\Model;

trait ProtectsFinalizedEvent
{
    protected static function bootProtectsFinalizedEvent(): void
    {
        $guard = function (Model $model) {
            $ids = array_filter([$model->event_id, $model->getOriginal('event_id')]);
            abort_if(Event::whereIn('id', $ids)->where('results_locked', true)->exists(), 423, 'Reopen results before changing event participants or criteria.');
        };
        static::saving($guard);
        static::deleting($guard);
    }
}
