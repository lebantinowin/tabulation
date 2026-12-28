<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Event extends Model
{
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return ['results_locked' => 'boolean'];
    }

    protected $attributes = [
        'scoring_method' => 'percentage',
    ];

    protected $fillable = [
        'scoring_method',
        'scoring_preset',
        'name',
        'description',
        'banner',
        'date',
        'status',
        'is_archived',
        'current_contestant_id',
        'parent_id',
    ];

    public function usesPoints(): bool
    {
        return $this->scoring_method === 'points';
    }

    public function maximumScore(): int
    {
        return $this->usesPoints() ? $this->criteria->sum('max_points') : 100;
    }

    public function formatScore(float $value, ?int $maximum = null): string
    {
        return number_format($value, 2).($this->usesPoints() ? ' / '.($maximum ?? $this->maximumScore()) : '%');
    }

    public function hasStartedScoring(): bool
    {
        $contestants = $this->contestants()->withTrashed()->reorder()->select('id');

        return $this->results_locked
            || Score::withTrashed()->whereIn('contestant_id', $contestants)->exists()
            || Tabulation::whereIn('contestant_id', $contestants)->whereNotNull('total_score')->exists();
    }

    public function criteriaAreLocked(): bool
    {
        return $this->results_locked || ($this->scoring_preset && $this->hasFinalizedScores());
    }

    public function hasFinalizedScores(): bool
    {
        return Score::whereIn('criteria_id', $this->criteria()->select('id'))->whereNotNull('finalized_at')->exists();
    }

    public function criteria()
    {
        return $this->hasMany(Criteria::class);
    }

    public function contestants()
    {
        return $this->hasMany(Contestant::class)->orderBy('number');
    }

    public function assistanceRequests()
    {
        return $this->hasMany(AssistanceRequest::class);
    }

    public function judges()
    {
        return $this->hasMany(User::class)->where('role', 'judge');
    }

    public function currentContestant()
    {
        return $this->belongsTo(Contestant::class, 'current_contestant_id');
    }

    public function parent()
    {
        return $this->belongsTo(Event::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Event::class, 'parent_id');
    }
}
