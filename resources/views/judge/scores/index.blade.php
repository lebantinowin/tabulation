@extends('layouts.app')

@section('title', 'My Scores - Judge')

@section('content')
<div id="judge-scoring" data-endpoint="{{ route('scores.store') }}" data-performing-endpoint="{{ route('judge.currentPerforming') }}" data-judge="{{ auth()->id() }}" data-event="{{ $eventId }}" data-csrf="{{ csrf_token() }}">
    <div class="page-header">
        <div><h1>My Scores</h1><p class="text-muted">{{ $event?->name ?? 'No event assigned' }}</p></div>
        <div class="flex gap-2"><button type="button" class="btn" onclick="openAssistanceModal()">Need help?</button><a href="{{ route('judge.dashboard') }}" class="btn">Dashboard</a></div>
    </div>
    @foreach(['success', 'error'] as $type)
        @if(session($type))<div class="alert alert-{{ $type === 'error' ? 'danger' : 'success' }}">{{ session($type) }}</div>@endif
    @endforeach
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    <div class="scoring-toolbar" aria-live="polite">
        <div><strong id="sync-status">Checking saved scores…</strong><p id="performing-status" class="text-muted">Scores save automatically after you finish typing.</p></div>
        <button type="button" id="retry-scores" class="btn">Retry pending scores</button>
    </div>
    <div id="score-storage-error" class="alert alert-danger" role="alert" hidden></div>
    <div id="legacy-queue-notice" class="alert alert-warning" hidden>An older offline queue is still on this device. Ask an administrator to review it before clearing browser data. It has been preserved and will not be submitted under this account.</div>
    @if($event?->results_locked || $event?->is_archived || $event?->status === 'completed')
        <div class="alert alert-info">This event is closed for scoring. Your saved scores are shown below.</div>
    @endif
    @if($criterias->isEmpty() || $contestants->isEmpty())
        <div class="card">No criteria or contestants are available for your assigned event.</div>
    @else
        <div class="contestant-grid">
        @foreach($contestants as $contestant)
            <details class="contestant-scorecard" data-contestant="{{ $contestant->id }}" data-number="{{ $contestant->number }}" data-name="{{ $contestant->name }}" @if($loop->first) open @endif>
                <summary>
                    <span class="scoring-photo-wrap"><img src="{{ $contestant->image_url }}" alt="" class="scoring-photo"></span>
                    <span class="contestant-heading"><small>CONTESTANT {{ $contestant->number }}</small><strong>{{ $contestant->name }}</strong><span class="performing-label" hidden>Currently Performing · #{{ $contestant->number }}</span></span>
                    <span class="contestant-progress"></span>
                </summary>
                <div class="criterion-list">
                @foreach($criterias as $criteria)
                    @php
                        $score = $scores->first(fn ($value) => $value->contestant_id === $contestant->id && $value->criteria_id === $criteria->id);
                        $closed = $event?->results_locked || $event?->is_archived || $event?->status === 'completed';
                    @endphp
                    <div class="criterion-row">
                        <form class="score-cell" data-score-id="{{ $score?->id }}" data-contestant="{{ $contestant->id }}" data-criteria="{{ $criteria->id }}" data-saved="{{ $score?->score }}" data-original-saved="{{ $score?->score }}" data-locked="{{ $score?->is_locked ? '1' : '0' }}" data-closed="{{ $closed ? '1' : '0' }}">
                            <label for="score-{{ $contestant->id }}-{{ $criteria->id }}"><strong>{{ $criteria->name }}</strong><small>Maximum {{ $criteria->max_points }} · Weight {{ $criteria->weight }}%</small></label>
                            <div class="score-entry">
                                <input id="score-{{ $contestant->id }}-{{ $criteria->id }}" name="score" type="number" inputmode="decimal" min="0" max="{{ $criteria->max_points }}" step="0.01" value="{{ $score?->score }}" required aria-describedby="status-{{ $contestant->id }}-{{ $criteria->id }}" @disabled($closed || $score?->is_locked)>
                                <button type="submit" class="btn" @disabled($closed || $score?->is_locked)>Save</button>
                            </div>
                            <span class="cell-status" id="status-{{ $contestant->id }}-{{ $criteria->id }}" role="status">{{ $score?->is_locked ? 'Finalized · locked' : ($score ? 'Saved · can be updated' : 'Not scored') }}</span>
                        </form>
                        @if($score?->is_locked && !$closed)
                            <form method="POST" action="{{ route('scores.unlock', $score) }}" class="unlock-score-form">@csrf<button class="btn" type="submit">Unlock to edit</button></form>
                        @endif
                    </div>
                @endforeach
                </div>
            </details>
        @endforeach
        </div>
        @if(!$event?->results_locked && !$event?->is_archived && $event?->status !== 'completed')
            <details id="manage-scores" class="card" hidden>
                <summary>Manage saved scores</summary>
                <p class="text-muted">Only saved, unlocked scores can be deleted. Wait for pending edits to sync first.</p>
                <x-bulk-delete resource="scores" />
                <div class="score-selection">
                    @foreach($contestants as $contestant)
                        @foreach($criterias as $criteria)
                            <label hidden>
                                <input class="bulk-check" type="checkbox" form="bulk-scores" name="ids[]" disabled>
                                <span>{{ $contestant->number }}. {{ $contestant->name }} · {{ $criteria->name }}</span>
                                <strong></strong>
                            </label>
                        @endforeach
                    @endforeach
                </div>
            </details>
            <form method="POST" action="{{ route('scores.finalize') }}" id="finalize-scores-form" class="finalize-scores">
                @csrf
                <div><strong>Finalize your score sheet</strong><p class="text-muted">Save every score first. Finalized scores are protected from further edits.</p></div>
                <button type="submit" id="finalize-scores" class="btn btn-primary" disabled>Finalize all my scores</button>
            </form>
        @endif
    @endif
</div>

@if(session('show_feedback_modal'))
    <div id="feedbackModal" class="modal active" role="dialog" aria-modal="true" aria-labelledby="feedback-title" style="z-index: 99998;">
        <div class="modal-content" style="max-width: 520px;">
            <div style="text-align: center; margin-bottom: 1rem;">
                <i class="fas fa-comment-dots" style="font-size: 2.5rem; color: var(--color-primary);"></i>
                <h3 id="feedback-title" style="margin-top: 0.75rem;">How was your judging experience?</h3>
                <p class="text-muted">Your feedback will help improve future events.</p>
            </div>

            <form method="POST" action="{{ route('judge.feedback.store') }}">
                @csrf
                <fieldset style="border: 0; padding: 0; margin: 0 0 1.25rem;">
                    <legend style="width: 100%; text-align: center; font-weight: 700; margin-bottom: 0.75rem;">Experience rating</legend>
                    <div style="display: flex; justify-content: center; gap: 0.5rem;">
                        @for($rating = 1; $rating <= 5; $rating++)
                            <label style="cursor: pointer; text-align: center;">
                                <input type="radio" name="rating" value="{{ $rating }}" required style="position: absolute; opacity: 0;">
                                <span class="feedback-star" style="display: block; font-size: 2rem; color: #cbd5e1;" title="{{ $rating }} out of 5">★</span>
                                <small style="display: block; color: var(--color-muted);">{{ $rating }}</small>
                            </label>
                        @endfor
                    </div>
                </fieldset>

                <label for="feedback-suggestion" style="display: block; font-weight: 700; margin-bottom: 0.5rem;">Suggestions or comments <small class="text-muted">(optional)</small></label>
                <textarea id="feedback-suggestion" name="suggestion" maxlength="2000" rows="4" placeholder="Share what worked well or what should improve..." style="width: 100%; resize: vertical;"></textarea>

                <div class="flex gap-2 justify-center" style="margin-top: 1.25rem;">
                    <button type="button" class="btn" onclick="document.getElementById('feedbackModal').classList.remove('active')">Maybe later</button>
                    <button type="submit" class="btn btn-primary">Submit feedback</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        document.querySelectorAll('#feedbackModal input[name="rating"]').forEach(function (radio) {
            radio.addEventListener('change', function () {
                const selected = Number(this.value);
                document.querySelectorAll('#feedbackModal .feedback-star').forEach(function (star, index) {
                    star.style.color = index < selected ? '#f59e0b' : '#cbd5e1';
                });
            });
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                document.getElementById('feedbackModal')?.classList.remove('active');
            }
        });
    </script>
@endif
@endsection
