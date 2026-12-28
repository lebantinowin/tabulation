@props(['event', 'maximum' => null])

@if($event->usesPoints())
    <div class="scoring-summary"><span>POINTS-BASED</span></div>
@else
    <div class="scoring-summary" title="Maximum score per contestant">
        <lucide-icon name="award" wire:ignore></lucide-icon>
        <div>
            <span>Percentage-Based</span>
            <strong>{{ $maximum ?? $event->maximumScore() }}% maximum</strong>
        </div>
    </div>
@endif
