<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Score extends Model
{
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return ['is_locked' => 'boolean', 'locked_at' => 'datetime', 'finalized_at' => 'datetime', 'score' => 'decimal:2'];
    }

    protected $fillable = [
        'contestant_id',
        'criteria_id',
        'judge_id',
        'score',
        'remarks',
        'is_locked',
        'locked_at',
        'finalized_at',
    ];

    public function contestant()
    {
        return $this->belongsTo(Contestant::class);
    }

    public function criteria()
    {
        return $this->belongsTo(Criteria::class);
    }

    public function judge()
    {
        return $this->belongsTo(User::class, 'judge_id');
    }
}
