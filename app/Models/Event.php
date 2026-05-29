<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Event extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'description',
        'banner',
        'date',
        'status',
        'is_archived',
        'current_contestant_id',
        'parent_id',
    ];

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
