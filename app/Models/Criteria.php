<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Criteria extends Model
{
    use HasFactory, \App\Models\Concerns\ProtectsFinalizedEvent;

    protected $table = 'criteria';

    protected $fillable = [
        'event_id',
        'name',
        'weight',
        'max_points',
        'description',
    ];

    public function scaleLabel(Event $event): string
    {
        return $event->usesPoints() ? $this->max_points.' points' : $this->weight.'%';
    }

    public function contribution(float $score, Event $event): float
    {
        return $event->usesPoints() ? $score : ($score / max(1, $this->max_points)) * $this->weight;
    }

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    public function scores()
    {
        return $this->hasMany(Score::class);
    }
}
