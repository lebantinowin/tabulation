<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EccentriChoiceVote extends Model
{
    protected $fillable = [
        'event_id',
        'contestant_id',
        'voter_key',
    ];

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    public function contestant()
    {
        return $this->belongsTo(Contestant::class);
    }
}
