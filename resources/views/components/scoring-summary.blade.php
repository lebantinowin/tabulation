@props(['event', 'maximum' => null])

@php($total = $maximum ?? $event->maximumScore())
<div class="scoring-summary" title="Maximum score per contestant">
    <i class="fas fa-award" aria-hidden="true" wire:ignore></i>
    <div>
        @if($event->usesPoints())
            <span>POINTS-BASED</span>
            <strong>{{ $total }} {{ $total === 1 ? 'point' : 'points' }} possible</strong>
        @else
            <span>Percentage-Based</span>
            <strong>{{ $total }}% maximum</strong>
        @endif
    </div>
</div>
