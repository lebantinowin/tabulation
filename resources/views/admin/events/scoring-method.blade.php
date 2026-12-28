@php
    $fixed = isset($event) && ($event->hasStartedScoring() || $event->scoring_preset === \App\Services\SantiagoRounds::FINAL);
    $method = $fixed ? $event->scoring_method : old('scoring_method', $event->scoring_method ?? 'percentage');
@endphp
<div class="form-group">
    <label for="scoring_method">Scoring method</label>
    <select id="scoring_method" name="scoring_method" required @disabled($fixed)>
        <option value="percentage" @selected($method === 'percentage')>Percentage-Based</option>
        <option value="points" @selected($method === 'points')>Points-Based</option>
    </select>
    <small class="text-muted" id="method-help"></small>
    @if($fixed)
        <p class="text-muted">The scoring method is fixed for this round.</p>
    @endif
</div>
@if(!isset($event) || (!$fixed && !$event->scoring_preset && !$event->criteria()->exists()))
    <div class="form-group" id="preset-options" @if($method !== 'points') hidden @endif>
        <label for="scoring_preset">Criteria template</label>
        <select name="scoring_preset" id="scoring_preset" @disabled($method !== 'points')>
            <option value="">Custom criteria</option>
            <option value="santiago_prelims" @selected(old('scoring_preset') === 'santiago_prelims')>Miss Santiago 2026 — Preliminary Round</option>
        </select>
        <div id="preset-description" class="text-muted" hidden>
            <p>Five criteria worth 10 points each, for a total of 50 points.</p>
            <ol style="padding-left: 1.5rem">
                @foreach(\App\Services\SantiagoRounds::CRITERIA[\App\Services\SantiagoRounds::PRELIMS] as $criterion)
                    <li>{{ $criterion }}</li>
                @endforeach
            </ol>
            <p>After finalization, review the Top 5 and create a fresh 20-point final. Judges cannot change finalized scores.</p>
        </div>
    </div>
@elseif($event->scoring_preset)
    <p class="text-muted">Miss Santiago 2026 · {{ $event->scoring_preset === 'santiago_final' ? 'Final Round' : 'Preliminary Round' }}</p>
@elseif(!$fixed)
    <p class="text-muted">Changing methods keeps the current criteria and point limits. Check the weights before using percentage scoring.</p>
@endif
<script>
    (() => {
        const method = document.getElementById('scoring_method');
        const preset = document.getElementById('scoring_preset');
        function updateMethod() {
            const points = method.value === 'points';
            document.getElementById('method-help').textContent = points
                ? 'The maximum is the sum of the criterion limits. The panel score is the average of the judges’ totals.'
                : 'Each criterion has a percentage weight. Weights must total 100% before finalization.';
            if (preset) {
                preset.disabled = !points;
                document.getElementById('preset-options').hidden = !points;
                document.getElementById('preset-description').hidden = !preset.value;
            }
        }
        method.addEventListener('change', updateMethod);
        preset?.addEventListener('change', updateMethod);
        updateMethod();
    })();
</script>
