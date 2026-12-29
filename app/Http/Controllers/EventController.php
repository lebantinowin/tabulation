<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\AuditLog;
use App\Services\BulkSelection;
use App\Services\RecordDeletion;
use App\Services\ResultsCalculator;
use App\Services\SantiagoRounds;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class EventController extends Controller
{
    public function index()
    {
        $events = BulkSelection::listing('events')
            ->orderByDesc('date')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(7);
        return view('admin.events.index', compact('events'));
    }

    // Show the form for creating a new resource.
    public function create()
    {
        return view('admin.events.create');
    }

    // Store a newly created resource in storage.
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'date' => 'required|date',
            'status' => 'required|in:upcoming,ongoing,completed',
            'banner' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg|max:2048',
        ]);

        $data = $request->all();

        // Handle banner image upload
        if ($request->hasFile('banner')) {
            $bannerPath = $request->file('banner')->store('banners', 'public');
            $data['banner'] = $bannerPath;
        }

        $event = Event::create($data);

        // Log the event creation
        AuditLog::log('event_created', 'Created event: ' . $event->name . ' (Status: ' . $event->status . ')');

        return redirect()->route('events.index')
            ->with('success', 'Event created successfully.');
    }

    // Display the specified resource.
    public function show(Event $event)
    {
        return view('admin.events.show', compact('event'));
    }

    // Show the form for editing the specified resource.
    public function edit(Event $event)
    {
        return view('admin.events.edit', compact('event'));
    }

    // Update the specified resource in storage.
    public function update(Request $request, Event $event)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'date' => 'required|date',
            'status' => 'required|in:upcoming,ongoing,completed',
            'banner' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg|max:2048',
        ]);

        $oldData = $event->toArray();
        $data = $request->all();

        // Handle banner image upload
        if ($request->hasFile('banner')) {
            // Delete old banner if exists
            if ($event->banner) {
                Storage::disk('public')->delete($event->banner);
            }
            $bannerPath = $request->file('banner')->store('banners', 'public');
            $data['banner'] = $bannerPath;
        }

        $event->update($data);

        // If event is marked completed, deactivate all judges assigned to this event
        if ($event->status === 'completed') {
            \App\Models\User::where('role', 'judge')
                ->where('event_id', $event->id)
                ->update(['is_active' => false]);
            
            AuditLog::log('event_completed_judges_deactivated', "Event {$event->name} marked completed. Deactivated all assigned judges.");
        }

        // Build description of changes
        $changes = [];
        if ($oldData['name'] !== $event->name) {
            $changes[] = 'name: "' . $oldData['name'] . '" to "' . $event->name . '"';
        }
        if ($oldData['date'] !== $event->date) {
            $changes[] = 'date: "' . $oldData['date'] . '" to "' . $event->date . '"';
        }
        if ($oldData['status'] !== $event->status) {
            $changes[] = 'status: "' . $oldData['status'] . '" to "' . $event->status . '"';
        }
        if ($oldData['description'] !== $event->description) {
            $changes[] = 'description changed';
        }
        if ($event->wasChanged('banner')) {
            $changes[] = 'banner image updated';
        }

        $changeDescription = implode(', ', $changes);
        
        // Log the event update
        if (!empty($changeDescription)) {
            AuditLog::log('event_updated', 'Updated event: ' . $event->name . ' (' . $changeDescription . ')');
        } else {
            AuditLog::log('event_updated', 'Updated event: ' . $event->name);
        }

        return redirect()->route('events.show', $event->id)
            ->with('success', 'Event updated successfully.');
    }

    public function destroy(Event $event, RecordDeletion $deletion)
    {
        $deletion->deleteMany('events', [$event->id], false, null);

        return redirect()->route('events.index')
            ->with('success', 'Event deleted successfully.');
    }

    // Show the form for assigning judges to an event
    public function assignJudges(Event $event)
    {
        // Get all judges
        $allJudges = \App\Models\User::where('role', 'judge')->get();
        
        // Get judges already assigned to this event
        $assignedJudgeIds = \App\Models\User::where('event_id', $event->id)
            ->where('role', 'judge')
            ->pluck('id')
            ->toArray();

        return view('admin.events.assign-judges', compact('event', 'allJudges', 'assignedJudgeIds'));
    }

    // Store the assigned judges for an event
    public function storeAssignedJudges(Request $request, Event $event)
    {
        abort_if($event->results_locked, 423, 'Reopen results before changing the judging panel.');
        $request->validate([
            'judges' => 'required|array',
            'judges.*' => [
                'required',
                'exists:users,id',
                function ($attribute, $value, $fail) {
                    $user = \App\Models\User::find($value);
                    if ($user && $user->role !== 'judge') {
                        $fail('The selected user is not a judge.');
                    }
                },
            ]
        ]);

        // First, unassign all judges from this event
        \App\Models\User::where('role', 'judge')
            ->where('event_id', $event->id)
            ->update(['event_id' => null]);

        // Then assign selected judges to this event
        foreach ($request->judges as $judgeId) {
            \App\Models\User::where('id', $judgeId)->update(['event_id' => $event->id]);
        }

        // Log the judge assignment
        $judgeNames = \App\Models\User::whereIn('id', $request->judges)->pluck('name')->implode(', ');
        AuditLog::log('judges_assigned', 'Assigned judges to event ' . $event->name . ': ' . $judgeNames);

        return redirect()->route('events.show', $event->id)
            ->with('success', 'Judges assigned successfully.');
    }

    public function archive(Event $event)
    {
        $event->update(['is_archived' => true]);
        AuditLog::log('event_archived', 'Archived event: ' . $event->name);
        return redirect()->back()->with('success', 'Event archived successfully.');
    }

    public function unarchive(Event $event)
    {
        $event->update(['is_archived' => false]);
        AuditLog::log('event_unarchived', 'Unarchived event: ' . $event->name);
        return redirect()->back()->with('success', 'Event unarchived successfully.');
    }

    public function resetScores(Event $event)
    {
        DB::transaction(function () use ($event) {
            $event = Event::whereKey($event->id)->lockForUpdate()->firstOrFail();
            abort_if($event->results_locked, 423, 'Reopen results before resetting scores.');
            $contestantIds = $event->contestants()->pluck('id');
            $scores = \App\Models\Score::whereIn('contestant_id', $contestantIds);
            $scores->update(['finalized_at' => null]);
            $scores->delete();
            \App\Models\Tabulation::whereIn('contestant_id', $contestantIds)->delete();
            // Invalidate printed sheets, pending imports and queued saves from before the reset.
            $event->increment('score_revision');
            AuditLog::log('event_scores_reset', 'Deleted all scores for event: ' . $event->name);
        }, 3);

        return redirect()->back()->with('success', 'All scores for this event have been successfully deleted.');
    }

    public function setPerforming(Request $request, Event $event)
    {
        $request->validate([
            'contestant_id' => 'nullable|exists:contestants,id'
        ]);

        $event->update(['current_contestant_id' => $request->contestant_id]);
        
        if ($request->wantsJson()) {
            return response()->json(['success' => true]);
        }
        return redirect()->back()->with('success', 'Performing contestant updated.');
    }
    public function createPart2Form(Event $event, ResultsCalculator $calculator)
    {
        $contestants = $event->contestants;
        $judges = \App\Models\User::where('event_id', $event->id)->where('role', 'judge')->get();
        $selection = null;
        $ranked = collect();

        if ($event->results_locked) {
            [$results] = $calculator->calculate($event);
            $selection = SantiagoRounds::topFive($results);
            $ranked = collect($results)->keyBy(fn ($row) => $row['contestant']->id);
        }

        return view('admin.events.part2', compact('event', 'contestants', 'judges', 'selection', 'ranked'));
    }

    public function storePart2(Request $request, Event $event)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'contestants' => 'required|array|min:1',
            'contestants.*' => 'exists:contestants,id',
            'judges' => 'nullable|array',
            'judges.*' => 'exists:users,id',
        ]);

        $newEvent = DB::transaction(function () use ($request, $event) {
            $newEvent = $event->replicate(['is_archived', 'current_contestant_id']);
            $newEvent->name = $request->name;
            $newEvent->status = 'upcoming';
            $newEvent->parent_id = $event->id;
            // A follow-up round starts fresh even when its source results are locked.
            $newEvent->results_locked = false;
            $newEvent->score_revision = 0;
            $newEvent->save();

            $selectedContestants = \App\Models\Contestant::where('event_id', $event->id)
                ->whereIn('id', $request->contestants)->get();
            foreach ($selectedContestants as $contestant) {
                $newContestant = $contestant->replicate();
                $newContestant->event_id = $newEvent->id;
                $newContestant->save();
            }

            if ($request->has('judges')) {
                \App\Models\User::whereIn('id', $request->judges)->update(['event_id' => $newEvent->id]);
            }

            AuditLog::log('event_part2_created', 'Created ' . $newEvent->name . ' from ' . $event->name);

            return $newEvent;
        }, 3);

        return redirect()->route('events.show', $newEvent->id)->with('success', 'Part 2 created successfully. You can now add criteria for the new round.');
    }
}
