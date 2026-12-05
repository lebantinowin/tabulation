<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class JudgeFeedback extends Model
{
    use HasFactory;

    protected $table = 'judge_feedback';

    protected $fillable = [
        'judge_id',
        'event_id',
        'rating',
        'suggestion',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
        ];
    }

    public function judge()
    {
        return $this->belongsTo(User::class, 'judge_id');
    }

    public function event()
    {
        return $this->belongsTo(Event::class);
    }
}
