<?php

namespace App\Http\Controllers;

use App\Models\Contestant;
use App\Models\Event;
use App\Models\AuditLog;
use App\Models\EccentriChoiceVote;
use Illuminate\Http\Request;

class ContestantController extends Controller
{
    // Display public contestants list
    public function publicIndex(Request $request)
    {
        $eventId = $request->get('event_id');

        $contestants = Contestant::with('event');

        if ($eventId) {
            $contestants = $contestants->where('event_id', $eventId);
        }

        $contestants = $contestants->orderBy('number')->get();
        $events = Event::whereNull('parent_id')->where('is_archived', false)->get();

        $selectedEventId = $eventId ? (int) $eventId : null;
        $selectedEvent = $selectedEventId ? Event::find($selectedEventId) : null;
        $voterKey = hash('sha256', $request->session()->getId().'|eccentri-choice');

        $voteCounts = collect();
        $votedContestantId = null;
        if ($selectedEvent) {
            $voteCounts = EccentriChoiceVote::where('event_id', $selectedEvent->id)
                ->selectRaw('contestant_id, COUNT(*) as vote_count')
                ->groupBy('contestant_id')
                ->pluck('vote_count', 'contestant_id');

            $votedContestantId = EccentriChoiceVote::where('event_id', $selectedEvent->id)
                ->where('voter_key', $voterKey)
                ->value('contestant_id');
        }

        return view('contestants.public', compact(
            'contestants',
            'events',
            'selectedEventId',
            'selectedEvent',
            'voteCounts',
            'votedContestantId'
        ));
    }

    // Display a listing of the resource.
    public function index(Request $request)
    {
        $events = Event::whereNull('parent_id')->orderBy('date', 'desc')->get();
        $selectedEventId = $request->get('event_id');

        $query = Contestant::with('event');
        
        if ($selectedEventId) {
            $childEventIds = Event::where('parent_id', $selectedEventId)->pluck('id')->toArray();
            $allEventIds = array_merge([$selectedEventId], $childEventIds);
            $query->whereIn('event_id', $allEventIds);
        }
        
        $contestants = $query->orderBy('number')->paginate(7);

        // Keep the event_id in pagination links
        if ($selectedEventId) {
            $contestants->appends(['event_id' => $selectedEventId]);
        }

        return view('admin.contestants.index', compact('contestants', 'events', 'selectedEventId'));
    }

    public function create(Request $request)
    {
        $events = Event::whereNull('parent_id')->where('is_archived', false)->get();
        $defaultEventId = $request->get('event_id');

        // If a specific event was requested (like a Part 2 event), ensure it's in the dropdown
        if ($defaultEventId && !$events->contains('id', $defaultEventId)) {
            $specificEvent = Event::find($defaultEventId);
            if ($specificEvent) $events->push($specificEvent);
        }

        // Build a map: event_id => [taken contestant numbers]
        $takenNumbers = Contestant::whereNotNull('number')
            ->whereNotNull('event_id')
            ->get(['event_id', 'number'])
            ->groupBy('event_id')
            ->map(fn($group) => $group->pluck('number')->toArray());

        return view('admin.contestants.create', compact('events', 'defaultEventId', 'takenNumbers'));
    }

    // Store a newly created resource in storage.
    public function store(Request $request)
    {
        $request->validate([
            'event_id'    => 'required|exists:events,id',
            'name'        => 'required|string|max:255',
            'description' => 'nullable|string',
            'number'      => 'required|integer|min:1',
            'image'       => 'nullable|image|mimes:jpeg,png,jpg,gif,svg|max:2048',
        ]);

        // Uniqueness check: contestant number must be unique within the same event
        $exists = Contestant::where('event_id', $request->event_id)
            ->where('number', $request->number)
            ->exists();
        if ($exists) {
            return back()->withInput()
                ->withErrors(['number' => 'Contestant #' . $request->number . ' is already taken for this event. Please choose a different number.']);
        }

        $data = $request->all();

        if ($request->hasFile('image')) {
            $path = $request->file('image')->store('contestants', 'public');
            $data['image'] = $path;
        }

        $contestant = Contestant::create($data);

        AuditLog::log('contestant_created', "Created contestant: {$contestant->name}");

        return redirect()->route('events.show', $request->event_id)
            ->with('success', 'Contestant created successfully.');
    }

    // Display the specified resource.
    public function show(Contestant $contestant)
    {
        return view('admin.contestants.show', compact('contestant'));
    }

    // Show the form for editing the specified resource.
    public function edit(Contestant $contestant)
    {
        $events = Event::whereNull('parent_id')->where('is_archived', false)->get();

        // Ensure the contestant's current event is in the dropdown, even if it's a Part 2 event
        if (!$events->contains('id', $contestant->event_id)) {
            $specificEvent = Event::find($contestant->event_id);
            if ($specificEvent) $events->push($specificEvent);
        }

        // Build taken numbers map, excluding this contestant's own number
        $takenNumbers = Contestant::where('id', '!=', $contestant->id)
            ->whereNotNull('number')
            ->whereNotNull('event_id')
            ->get(['event_id', 'number'])
            ->groupBy('event_id')
            ->map(fn($group) => $group->pluck('number')->toArray());

        return view('admin.contestants.edit', compact('contestant', 'events', 'takenNumbers'));
    }

    // Update the specified resource in storage.
    public function update(Request $request, Contestant $contestant)
    {
        $request->validate([
            'event_id'    => 'required|exists:events,id',
            'name'        => 'required|string|max:255',
            'description' => 'nullable|string',
            'number'      => 'required|integer|min:1',
            'image'       => 'nullable|image|mimes:jpeg,png,jpg,gif,svg|max:2048',
        ]);

        // Uniqueness check: exclude this contestant's own record
        $exists = Contestant::where('event_id', $request->event_id)
            ->where('number', $request->number)
            ->where('id', '!=', $contestant->id)
            ->exists();
        if ($exists) {
            return back()->withInput()
                ->withErrors(['number' => 'Contestant #' . $request->number . ' is already taken for this event. Please choose a different number.']);
        }

        $data = $request->all();

        if ($request->hasFile('image')) {
            // Delete old image if exists
            if ($contestant->image) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($contestant->image);
            }
            $path = $request->file('image')->store('contestants', 'public');
            $data['image'] = $path;
        }

        $contestant->update($data);

        AuditLog::log('contestant_updated', "Updated contestant: {$contestant->name}");

        return redirect()->route('events.show', $request->event_id)
            ->with('success', 'Contestant updated successfully.');
    }

    // Remove the specified resource from storage.
    public function destroy(Contestant $contestant)
    {
        // Delete image if exists
        if ($contestant->image) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($contestant->image);
        }
        
        $name = $contestant->name;
        $contestant->delete();

        AuditLog::log('contestant_deleted', "Deleted contestant: {$name}");

        return redirect()->route('events.show', $contestant->event_id)
            ->with('success', 'Contestant deleted successfully.');
    }

    public function voteEccentriChoice(Request $request)
    {
        $data = $request->validate([
            'event_id' => ['required', 'integer', 'exists:events,id'],
            'contestant_id' => ['required', 'integer', 'exists:contestants,id'],
        ]);

        $event = Event::findOrFail($data['event_id']);
        $contestant = Contestant::where('event_id', $event->id)->findOrFail($data['contestant_id']);
        abort_if($event->is_archived, 423, 'Voting is closed for this event.');

        $voterKey = hash('sha256', $request->session()->getId().'|eccentri-choice');

        EccentriChoiceVote::updateOrCreate(
            ['event_id' => $event->id, 'voter_key' => $voterKey],
            ['contestant_id' => $contestant->id]
        );

        AuditLog::log('eccentri_choice_vote', "Voted in ECCENTRI Choice: {$contestant->name} ({$event->name})");

        return redirect()->route('contestants.public', ['event_id' => $event->id])
            ->with('success', 'Your ECCENTRI Choice vote has been recorded.');
    }
}
