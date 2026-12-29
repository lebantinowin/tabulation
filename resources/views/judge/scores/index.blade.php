@extends('layouts.app')

@section('title', 'My Scores - Judge')

@section('content')
<div id="judge-scoring" data-endpoint="{{ route('scores.store') }}" data-performing-endpoint="{{ route('judge.currentPerforming') }}" data-judge="{{ auth()->id() }}" data-event="{{ $eventId }}" data-revision="{{ $event?->score_revision ?? 0 }}" data-finalized="{{ (int) $finalized }}" data-csrf="{{ csrf_token() }}">
    <div class="page-header score-sheet-header">
        <div class="scoring-heading">
            <div>
                <h1>My Scores</h1>
                <p class="text-muted">{{ $event?->name ?? 'No event assigned' }}</p>
            </div>
            @if($event)
                <x-scoring-summary :event="$event" />
            @endif
        </div>
        <div class="flex flex-wrap gap-2"><button type="button" class="btn" onclick="openAssistanceModal()">Need help?</button><a href="{{ route('judge.dashboard') }}" class="btn">Dashboard</a></div>
    </div>
    @foreach(['success', 'error'] as $type)
        @if(session($type))<div class="alert alert-{{ $type === 'error' ? 'danger' : 'success' }}">{{ session($type) }}</div>@endif
    @endforeach
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    <div class="scoring-toolbar">
        <div aria-live="polite"><strong id="sync-status">Checking saved scores…</strong><p id="performing-status" class="text-muted">Scores save automatically after you finish typing.</p></div>
        <button type="button" id="retry-scores" class="btn" hidden>Retry pending scores</button>
        @if($criterias->isNotEmpty() && $contestants->isNotEmpty())
            <div class="score-view-switch" role="group" aria-label="Scoring view" hidden>
                <button type="button" data-score-view="list" aria-pressed="true" aria-controls="contestant-scores"><i class="fas fa-list" aria-hidden="true"></i> List</button>
                <button type="button" data-score-view="card" aria-pressed="false" aria-controls="contestant-scores"><i class="fas fa-id-card" aria-hidden="true"></i> Card</button>
            </div>
        @endif
    </div>
    <div id="score-storage-error" class="alert alert-danger" role="alert" hidden></div>
    <div id="legacy-queue-notice" class="alert alert-warning" hidden>An older offline queue is still on this device. Ask an administrator to review it before clearing browser data. It has been preserved and will not be submitted under this account.</div>
    @if($event?->results_locked || $event?->is_archived || $event?->status === 'completed')
        <div class="alert alert-info">This event is closed for scoring. Your saved scores are shown below.</div>
    @endif
    @if($criterias->isEmpty() || $contestants->isEmpty())
        <div class="card">No criteria or contestants are available for your assigned event.</div>
    @else
        <div class="contestant-grid" id="contestant-scores">
        @foreach($contestants as $contestant)
            <details class="contestant-scorecard" data-contestant="{{ $contestant->id }}" data-number="{{ $contestant->number }}" data-name="{{ $contestant->name }}" @if($loop->first && !$finalized) open @endif>
                <summary>
                    <span class="scoring-photo-wrap"><img src="{{ $contestant->image_url }}" alt="" class="scoring-photo"></span>
                    <span class="contestant-heading"><small>CONTESTANT {{ $contestant->number }}</small><strong>{{ $contestant->name }}</strong><span class="performing-label" hidden>Currently Performing · #{{ $contestant->number }}</span></span>
                    <span class="scorecard-status">
                        <span class="scorecard-state">
                            <i class="fas fa-check"></i>
                            <span class="contestant-progress"></span>
                        </span>
                        @if($event->usesPoints())
                            <span class="saved-points" hidden><strong></strong> / {{ $event->maximumScore() }}</span>
                        @endif
                    </span>
                </summary>
                <div class="criterion-list">
                @foreach($criterias as $criteria)
                    @php
                        $score = $scores->first(fn ($value) => $value->contestant_id === $contestant->id && $value->criteria_id === $criteria->id);
                        $closed = $event?->results_locked || $event?->is_archived || $event?->status === 'completed';
                    @endphp
                    <div class="criterion-row">
                        <form class="score-cell" data-score-id="{{ $score?->id }}" data-contestant="{{ $contestant->id }}" data-criteria="{{ $criteria->id }}" data-saved="{{ $score?->score }}" data-original-saved="{{ $score?->score }}" data-finalized="{{ $score?->finalized_at ? '1' : '0' }}" data-closed="{{ $closed ? '1' : '0' }}">
                            <label for="score-{{ $contestant->id }}-{{ $criteria->id }}"><strong>{{ $criteria->name }}</strong><small>Maximum {{ $criteria->max_points }}@if($event->usesPoints()) points @else · Weight {{ $criteria->weight }}% @endif</small></label>
                            <div class="score-entry">
                                <input id="score-{{ $contestant->id }}-{{ $criteria->id }}" name="score" type="number" inputmode="decimal" min="0" max="{{ $criteria->max_points }}" step="0.01" value="{{ $score?->score }}" required aria-describedby="status-{{ $contestant->id }}-{{ $criteria->id }}" @disabled($closed || $score?->finalized_at)>

                            </div>
                            <span class="cell-status" id="status-{{ $contestant->id }}-{{ $criteria->id }}" role="status">{{ $score?->finalized_at ? 'Finalized · locked' : ($score ? 'Saved · can be updated' : 'Not scored') }}</span>
                        </form>
                    </div>
                @endforeach
                </div>
            </details>
        @endforeach
        </div>
        <nav class="score-navigation" aria-label="Contestant navigation" hidden>
            <button type="button" data-step="-1" aria-label="Previous contestant">
                <i class="fas fa-chevron-left" aria-hidden="true"></i> <span>Previous</span>
            </button>
            <div class="score-position">
                <output aria-live="polite" aria-atomic="true"></output>
                <div class="score-dots">
                    @foreach($contestants as $contestant)
                        <button type="button" data-index="{{ $loop->index }}" aria-label="Go to contestant {{ $contestant->number }}, {{ $contestant->name }}"></button>
                    @endforeach
                </div>
            </div>
            <button type="button" data-step="1" aria-label="Next contestant">
                <span>Next</span> <i class="fas fa-chevron-right" aria-hidden="true"></i>
            </button>
        </nav>
        @if(!$finalized && !$event?->results_locked && !$event?->is_archived && $event?->status !== 'completed')
            <form method="POST" action="{{ route('scores.finalize') }}" id="finalize-scores-form" class="finalize-scores">
                @csrf
                <input type="hidden" name="event_id" value="{{ $eventId }}">
                <input type="hidden" name="score_revision" value="{{ $event->score_revision }}">
                <div><strong>Review your score sheet</strong><p class="text-muted">Once finalized, your scores will be locked.</p></div>
                <button type="submit" id="finalize-scores" class="btn btn-primary" disabled>Finalize all scores</button>
            </form>
        @elseif($finalized)
            <div class="finalize-scores">
                <strong>All scores finalized</strong>
                <button type="button" class="btn" id="open-feedback">{{ $feedback ? 'Update feedback' : 'Give feedback' }}</button>
            </div>
        @endif
    @endif
</div>

@if($finalized)
    <div id="feedbackModal" class="modal {{ session('show_feedback_modal') || $errors->hasAny(['rating', 'suggestion']) ? 'active' : '' }}" role="dialog" aria-modal="true" aria-labelledby="feedback-title" style="z-index: 99998;">
        <div class="modal-content" style="max-width: 520px;">
            <div style="text-align: center; margin-bottom: 1rem;">
                <i class="fas fa-comment-dots" style="font-size: 2.5rem; color: var(--color-primary);"></i>
                <h3 id="feedback-title" style="margin-top: 0.75rem;">How was your judging experience?</h3>
                <p class="text-muted">Your feedback will help improve future events.</p>
            </div>

            <form method="POST" action="{{ route('judge.feedback.store') }}">
                @csrf
                <input type="hidden" name="event_id" value="{{ $eventId }}">
                @error('rating')<p class="alert alert-danger">{{ $message }}</p>@enderror
                @error('suggestion')<p class="alert alert-danger">{{ $message }}</p>@enderror
                <fieldset style="border: 0; padding: 0; margin: 0 0 1.25rem;">
                    <legend style="width: 100%; text-align: center; font-weight: 700; margin-bottom: 0.75rem;">Experience rating</legend>
                    <div style="display: flex; justify-content: center; gap: 0.5rem;">
                        @for($rating = 1; $rating <= 5; $rating++)
                            <label style="cursor: pointer; text-align: center;">
                                <input type="radio" name="rating" value="{{ $rating }}" @checked(old('rating', $feedback?->rating) == $rating) required style="position: absolute; opacity: 0;">
                                <span class="feedback-star" style="display: block; font-size: 2rem; color: {{ old('rating', $feedback?->rating) >= $rating ? '#f59e0b' : '#cbd5e1' }};" title="{{ $rating }} out of 5"><i class="fas fa-star"></i></span>
                                <small style="display: block; color: var(--color-muted);">{{ $rating }}</small>
                            </label>
                        @endfor
                    </div>
                </fieldset>

                <label for="feedback-suggestion" style="display: block; font-weight: 700; margin-bottom: 0.5rem;">Suggestions or comments <small class="text-muted">(optional)</small></label>
                <textarea id="feedback-suggestion" name="suggestion" maxlength="2000" rows="4" placeholder="Share what worked well or what should improve..." style="width: 100%; resize: vertical;">{{ old('suggestion', $feedback?->suggestion) }}</textarea>

                <div class="flex gap-2 justify-center" style="margin-top: 1.25rem;">
                    <button type="button" class="btn" onclick="document.getElementById('feedbackModal').classList.remove('active')">{{ $feedback ? 'Cancel' : 'Maybe later' }}</button>
                    <button type="submit" class="btn btn-primary">{{ $feedback ? 'Save feedback' : 'Submit feedback' }}</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        document.getElementById('open-feedback').addEventListener('click', () => {
            document.getElementById('feedbackModal').classList.add('active');
        });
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
