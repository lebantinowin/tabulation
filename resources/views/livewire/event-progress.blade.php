<section wire:poll.5s.visible class="card event-progress" id="event-progress-{{ $eventId }}">
    <div class="progress-heading">
        <div><h2>Judging progress</h2><p class="text-muted">Updates every 5 seconds · {{ $progress['submitted'] }} of {{ $progress['expected'] }} scores saved · {{ $progress['locked'] }} finalized</p></div>
        <span class="badge {{ $event->results_locked ? 'badge-success' : 'badge-warning' }}">{{ $event->results_locked ? 'Results finalized' : 'Provisional results' }}</span>
    </div>
    <p wire:offline class="alert alert-warning" style="display:none;">Connection lost. This progress may be outdated.</p>
    <div class="table-responsive">
        <table>
            <caption class="sr-only">Score submission and finalization for each judge</caption>
            <thead><tr><th>Judge</th><th>Saved</th><th>Missing</th><th>Finalized</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($progress['judges'] as $row)
                <tr wire:key="judge-{{ $row['judge']->id }}" data-judge-id="{{ $row['judge']->id }}">
                    <td><strong>{{ $row['judge']->name }}</strong><br><progress value="{{ $row['submitted'] }}" max="{{ max(1, $row['expected']) }}" aria-label="{{ $row['judge']->name }} score progress"></progress></td>
                    <td data-progress-saved>{{ $row['submitted'] }} / {{ $row['expected'] }}</td>
                    <td>{{ $row['missing'] }}</td><td>{{ $row['locked'] }} / {{ $row['expected'] }}</td>
                    <td>{{ $row['expected'] > 0 && $row['locked'] === $row['expected'] ? 'Finalized' : ($row['missing'] === 0 && $row['expected'] > 0 ? 'Awaiting finalization' : 'Scoring') }}</td>
                </tr>
            @empty
                <tr><td colspan="5">Assign judges and add contestants and criteria to begin.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @unless($progress['weights_valid'])<p class="alert alert-warning">Criteria weights must total 100% before results can be finalized.</p>@endunless
    @unless($progress['scores_valid'])<p class="alert alert-warning">Some saved scores exceed the current criterion limits. Correct them before finalizing.</p>@endunless
    <div class="progress-actions">
        @if($event->results_locked)
            <form method="POST" action="{{ route('tabulation.unlock') }}">@csrf<input type="hidden" name="event_id" value="{{ $eventId }}"><button class="btn" type="submit">Reopen results</button></form>
        @else
            <form method="POST" action="{{ route('tabulation.lock') }}">@csrf<input type="hidden" name="event_id" value="{{ $eventId }}"><button class="btn btn-primary" type="submit" @disabled(!$progress['ready'] || !$progress['weights_valid'])>Finalize event results</button></form>
            <span class="text-muted">Every judge must save and finalize a complete score sheet first.</span>
        @endif
    </div>
</section>
