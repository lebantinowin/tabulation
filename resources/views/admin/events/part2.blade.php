@extends('layouts.app')

@section('title', 'Create Part 2 - ' . $event->name)

@section('content')
<div class="page-header">
    <h1>Create Part 2 / Advance Round</h1>
    <a href="{{ route('events.show', $event->id) }}" class="btn" title="Back to Event">
        <lucide-icon name="arrow-left"></lucide-icon> Back
    </a>
</div>

<div class="card" style="max-width: 800px; margin: 0 auto;">
    @php
        $official = $event->scoring_preset === 'santiago_prelims';
    @endphp
    @if($errors->any())
        <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
    @endif
    @if($event->usesPoints() && !$event->results_locked)
        <p class="alert alert-warning">Finalize preliminary results on the event page before advancing contestants.</p>
    @elseif($official && $event->children()->where('scoring_preset', 'santiago_final')->exists())
        <p class="alert alert-info">The final round has already been created. Open it from the event page.</p>
    @else
    <p style="margin-bottom: 1.5rem;" class="text-muted">
        Selected contestants start with fresh scores. Their original results stay on this event.
    </p>

    <form action="{{ route('events.storePart2', $event->id) }}" method="POST">
        @csrf
        
        <div class="form-group">
            <label for="name">New Event Name</label>
            <input type="text" name="name" id="name" value="{{ old('name', $event->name.($official ? ' - Final Round' : ' - Part 2')) }}" required class="form-control">
        </div>

        @if($official)
            <p><strong>Miss Santiago 2026 · Final 5</strong></p>
            <ul style="padding-left: 1.5rem">
                @foreach(\App\Services\SantiagoRounds::CRITERIA[\App\Services\SantiagoRounds::FINAL] as $criterion)
                    <li>{{ $criterion }} · 10 points</li>
                @endforeach
            </ul>
            <p>Total possible · 20 points</p>
        @elseif($selection && $event->scoring_preset !== 'santiago_final' && $contestants->count() >= 5)
            <label><input type="checkbox" name="santiago_final" value="1" @checked(old('santiago_final'))>
                Use the Miss Santiago 2026 final template (Top 5 · two 10-point criteria)
            </label>
        @endif
        <div style="margin-top: 2rem;">
            <h3><lucide-icon name="users"></lucide-icon> Select Contestants to Advance</h3>
            <p style="font-size: 0.9rem; color: var(--color-muted); margin-bottom: 1rem;">@if($official)
                Review the five qualifying contestants before creating the final.
            @elseif($selection)
                The highest scores are preselected. Review and adjust the selection for your round.
            @else
                Choose which contestants should proceed to the next round.
            @endif</p>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 1rem;">
                @if(!empty($selection['tied']))
                    <p class="alert alert-warning" style="grid-column: 1 / -1">Tie at the Top 5 cutoff. Use the official decision to choose {{ 5 - count($selection['required']) }} of the tied contestants.</p>
                @endif
                @foreach($contestants as $contestant)
                @php
                    $required = in_array($contestant->id, $selection['required'] ?? []);
                    $tied = in_array($contestant->id, $selection['tied'] ?? []);
                    $row = $ranked[$contestant->id] ?? null;
                @endphp
                <label style="display: flex; align-items: center; gap: 0.5rem; padding: 0.75rem; border: 1px solid var(--color-border); border-radius: 8px; cursor: pointer;">
                    @if($official && $required)
                        <input type="hidden" name="contestants[]" value="{{ $contestant->id }}">
                    @endif
                    <input type="checkbox" name="contestants[]" value="{{ $contestant->id }}"
                        @checked(($official && $required) || in_array($contestant->id, old('contestants', $selection['required'] ?? [])))
                        @disabled($official && !$tied)>
                    <span>#{{ $contestant->number }} - {{ $contestant->name }}
                        @if($row)
                            <br><small>Rank {{ $row['rank'] }} · {{ $event->formatScore($row['total_score']) }}</small>
                            @if($tied)<br><strong>Cutoff tie</strong>@endif
                        @endif
                    </span>
                </label>
                @endforeach
            </div>
        </div>

        <div style="margin-top: 2rem;">
            <h3><lucide-icon name="gavel"></lucide-icon> Judges to Carry Over</h3>
            <p style="font-size: 0.9rem; color: var(--color-muted); margin-bottom: 1rem;">Selected judges move to the new event. Each judge can score one event at a time.
                @if($event->usesPoints() && $event->status === 'completed')Selected judges will be reactivated.@endif</p>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 1rem;">
                @foreach($judges as $judge)
                <label style="display: flex; align-items: center; gap: 0.5rem; padding: 0.75rem; border: 1px solid var(--color-border); border-radius: 8px; cursor: pointer;">
                    <input type="checkbox" name="judges[]" value="{{ $judge->id }}" @checked(!old('name') || in_array($judge->id, old('judges', [])))>
                    <span>{{ $judge->name }} (J{{ $judge->judge_number }})</span>
                </label>
                @endforeach
            </div>
        </div>

        <div class="form-actions" style="margin-top: 2rem; display: flex; gap: 1rem; justify-content: flex-end;">
            <a href="{{ route('events.show', $event->id) }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><lucide-icon name="check"></lucide-icon> {{ $official ? 'Confirm Top 5 and create final' : 'Create Part 2' }}</button>
        </div>
    </form>
    @endif
</div>
@endsection
