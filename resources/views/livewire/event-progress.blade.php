<section wire:poll.3s class="card event-progress" id="event-progress-{{ $eventId }}">
    @php
        $paperScoring = auth()->user()->isSuperAdmin() && !$event->results_locked && !$event->is_archived
            && $event->status !== 'completed' && $progress['judges']->contains(fn ($row) =>
                $row['expected'] > 0 && $row['judge']->is_active && !$row['judge']->trashed() && $row['judge']->event_id == $eventId);
    @endphp
    <div class="progress-heading">
        <div>
            <div class="scoring-heading">
                <h2>Judging progress</h2>
                <span class="badge {{ $event->results_locked ? 'badge-success' : 'badge-warning' }}">{{ $event->results_locked ? 'Results finalized' : 'Provisional results' }}</span>
            </div>
            <p>{{ $progress['submitted'] }} of {{ $progress['expected'] }} scores saved · {{ $progress['finalized'] }} finalized · Updates every 3 seconds</p>
        </div>
        <div class="sheet-controls">
            <x-scoring-summary :event="$event" :maximum="$progress['maximum']" />
            @if($paperScoring)
                <a href="{{ route('score-import.print', $event) }}" target="_blank" rel="noopener" class="btn"><i class="fas fa-print"></i> Print all score sheets</a>
            @endif
        </div>
    </div>
    <p wire:offline class="alert alert-warning" style="display:none;">Connection lost. This progress may be outdated.</p>
    <div class="table-responsive">
        <table>
            <caption class="sr-only">Score submission and finalization for each judge</caption>
            <thead><tr><th>Judge</th><th>Saved</th><th>Missing</th><th>Finalized</th><th>Status</th>@if($paperScoring)<th>Paper &amp; spreadsheet</th>@endif</tr></thead>
            <tbody>
            @forelse($progress['judges'] as $row)
                <tr wire:key="judge-{{ $row['judge']->id }}" data-judge-id="{{ $row['judge']->id }}">
                    <td><strong>{{ $row['judge']->name }}</strong><br><progress value="{{ $row['submitted'] }}" max="{{ max(1, $row['expected']) }}" aria-label="{{ $row['judge']->name }} score progress"></progress></td>
                    <td data-progress-saved>{{ $row['submitted'] }} / {{ $row['expected'] }}</td>
                    <td>{{ $row['missing'] }}</td><td>{{ $row['finalized'] }} / {{ $row['expected'] }}</td>
                    <td>{{ $row['expected'] > 0 && $row['finalized'] === $row['expected'] ? 'Finalized' : ($row['missing'] === 0 && $row['expected'] > 0 ? 'Awaiting finalization' : 'Scoring') }}</td>
                    @if($paperScoring)
                        <td>
                            @if($row['judge']->is_active && !$row['judge']->trashed() && $row['judge']->event_id == $eventId)
                                <div class="sheet-controls">
                                    <a class="btn-icon btn-icon-view" href="{{ route('score-import.print', [$event, $row['judge']]) }}" target="_blank" rel="noopener" title="Print score sheet for {{ $row['judge']->name }}"><i class="fas fa-print"></i></a>
                                    @if($row['finalized'] < $row['expected'])
                                        <a class="btn" href="{{ route('score-import.show', [$event, $row['judge']]) }}"><i class="fas fa-file-upload"></i> Import scores</a>
                                    @endif
                                </div>
                            @endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="5">Assign judges and add contestants and criteria to begin.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @unless($progress['weights_valid'])
        <p class="alert alert-warning">{{ $event->usesPoints() ? 'Add at least one criterion with a positive point limit.' : 'Criteria weights must total 100% before results can be finalized.' }}</p>
    @endunless
    @unless($progress['setup_valid'])
        <p class="alert alert-warning">{{ $event->scoring_preset === 'santiago_final'
            ? 'The final requires five contestants and two 10-point criteria.'
            : 'Preliminaries require at least five contestants and five 10-point criteria.' }}</p>
    @endunless
    @unless($progress['scores_valid'])<p class="alert alert-warning">Check for duplicate scores or scores outside the current limits before finalizing.</p>@endunless
    <div class="progress-actions">
        @if($event->results_locked)
            <form method="POST" action="{{ route('tabulation.unlock') }}">@csrf<input type="hidden" name="event_id" value="{{ $eventId }}"><button class="btn" type="submit">Reopen results</button></form>
        @else
            <form method="POST" action="{{ route('tabulation.lock') }}">
                @csrf
                <input type="hidden" name="event_id" value="{{ $eventId }}">
                @if($progress['ready'] && $progress['ties']->isNotEmpty())
                    <h3>Official tie decisions</h3>
                    <p>Choose a distinct placement for each tied finalist. Scores stay unchanged.</p>
                    @foreach($progress['ties'] as $first => $group)
                        @foreach($group as $row)
                            @php($id = $row['contestant']->id)
                            <div class="form-group" wire:key="tie-{{ $id }}-{{ $first }}-{{ $group->count() }}">
                                <label for="placement-{{ $id }}">#{{ $row['contestant']->number }} {{ $row['contestant']->name }} · {{ $event->formatScore($row['total_score']) }}</label>
                                <select name="placements[{{ $id }}]" id="placement-{{ $id }}" required>
                                    <option value="">Choose placement</option>
                                    @foreach(range($first, $first + $group->count() - 1) as $rank)
                                        <option value="{{ $rank }}" @selected(old('placements.'.$id) == $rank)>{{ \App\Services\SantiagoRounds::PLACEMENTS[$rank] ?? $rank }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endforeach
                    @endforeach
                @endif
                <button class="btn btn-primary" type="submit" @disabled(!$progress['ready'] || !$progress['weights_valid'] || !$progress['setup_valid'])>Finalize event results</button>
            </form>
            <span class="text-muted">Every judge must save and finalize a complete score sheet first.</span>
        @endif
    </div>
</section>
