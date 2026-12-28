@php
    $currentId = old('event_id', $selectedEventId ?? $criteria->event_id ?? null);
    $selected = $events->find($currentId);
    $points = $selected?->usesPoints() ?? false;
@endphp
@if($errors->any())
    <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
@endif
<div class="form-group">
    <label for="event_id">Event</label>
    @if(!empty($selectedEventId))
        <input type="hidden" name="event_id" id="event_id" value="{{ $selectedEventId }}" data-points="{{ (int) $points }}" data-used="{{ $selected?->criteria_sum_weight ?? 0 }}">
        <p>{{ $selected?->name }}</p>
    @else
        <select id="event_id" name="event_id" required>
            <option value="">Select Event</option>
            @foreach($events as $item)
                <option value="{{ $item->id }}" data-points="{{ (int) $item->usesPoints() }}" data-used="{{ $item->criteria_sum_weight ?? 0 }}" @selected($currentId == $item->id)>{{ $item->name }}</option>
            @endforeach
        </select>
    @endif
</div>
<div class="form-group">
    <label for="name">Criteria Name</label>
    <input type="text" id="name" name="name" value="{{ old('name', $criteria->name ?? '') }}" required>
</div>
<div class="form-group" style="display: flex; gap: 1rem;">
    <div style="flex: 1" id="weight-field" @if($points) hidden @endif>
        <label for="weight">Weight (%)</label>
        <input type="number" id="weight" name="weight" value="{{ old('weight', $criteria->weight ?? '') }}" min="0" step="0.01" max="100" required @disabled($points)>
        <small class="text-muted" id="weight-remaining"></small>
    </div>
    <div style="flex: 1">
        <label for="max_points">Max Points</label>
        <input type="number" id="max_points" name="max_points" min="1" value="{{ old('max_points', $criteria->max_points ?? ($points ? 10 : 100)) }}" required>
        <small class="text-muted" id="point-total"></small>
    </div>
</div>
<div class="form-group">
    <label for="description">Description</label>
    <textarea id="description" name="description" rows="3">{{ old('description', $criteria->description ?? '') }}</textarea>
</div>
<script>
    (() => {
        const eventField = document.getElementById('event_id');
        const weight = document.getElementById('weight');
        const maximum = document.getElementById('max_points');
        const totals = @js($events->pluck('criteria_sum_max_points', 'id'));
        const original = @js($criteria->event_id ?? null);
        function refresh() {
            const option = eventField.selectedOptions?.[0] ?? eventField;
            const points = option.dataset.points === '1';
            const editing = original && original == eventField.value;
            document.getElementById('weight-field').hidden = points;
            weight.disabled = points;
            const remaining = Math.max(0, 100 - Number(option.dataset.used ?? 0) + (editing ? Number(@js($criteria->weight ?? 0)) : 0));
            @unless(isset($criteria))
                weight.max = remaining.toFixed(2);
            @endunless
            document.getElementById('weight-remaining').textContent = remaining.toFixed(2) + '% available';
            const otherPoints = Number(totals[eventField.value] ?? 0) - (editing ? Number(@js($criteria->max_points ?? 0)) : 0);
            document.getElementById('point-total').textContent = points
                ? 'Round maximum with this criterion — ' + (otherPoints + Number(maximum.value)) + ' points' : '';
        }
        eventField.addEventListener('change', refresh);
        maximum.addEventListener('input', refresh);
        refresh();
    })();
</script>
