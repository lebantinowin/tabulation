<?php

namespace App\Livewire;

use App\Models\Event;
use App\Services\ResultsCalculator;
use Livewire\Attributes\Locked;
use Livewire\Component;

class EventProgress extends Component
{
    #[Locked]
    public int $eventId;

    public function mount(int $eventId): void
    {
        $this->eventId = $eventId;
    }

    public function render()
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
        $event = Event::findOrFail($this->eventId);
        $progress = app(ResultsCalculator::class)->progress($event);

        return view('livewire.event-progress', compact('event', 'progress'));
    }
}
