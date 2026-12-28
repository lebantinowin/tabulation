<?php

namespace App\Http\Controllers;

use App\Models\Criteria;
use App\Models\Event;
use App\Models\AuditLog;
use App\Services\RecordDeletion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CriteriaController extends Controller
{
    // Display a listing of the resource.
    public function index()
    {
        // Criteria are now managed per-event on the event detail page.
        return redirect()->route('events.index')
            ->with('info', 'Criteria are managed within each individual event.');
    }

    public function create()
    {
        $events = Event::whereNull('parent_id')->whereIn('status', ['upcoming', 'ongoing'])->get();
        $selectedEventId = request()->get('event_id');
        
        if ($selectedEventId && !$events->contains('id', $selectedEventId)) {
            $specificEvent = Event::find($selectedEventId);
            if ($specificEvent) $events->push($specificEvent);
        }
        
        $events->loadSum('criteria', 'weight')->loadSum('criteria', 'max_points');

        return view('admin.criteria.create', compact('events', 'selectedEventId'));
    }

    private function saveCriteria(Request $request, Criteria $criteria): Criteria
    {
        $data = $request->validate([
            'event_id' => 'required|integer|exists:events,id',
            'name' => 'required|string|max:255',
            'max_points' => 'required|integer|min:1|max:99999999',
            'description' => 'nullable|string',
        ]);

        return DB::transaction(function () use ($data, $criteria, $request) {
            $event = Event::whereKey($data['event_id'])->lockForUpdate()->firstOrFail();
            if ($criteria->exists && $criteria->event_id != $event->id && $criteria->scores()->withTrashed()->exists()) {
                throw ValidationException::withMessages(['event_id' => 'A scored criterion must stay in its original event.']);
            }
            if ($event->usesPoints()) {
                $data['weight'] = 0;
            } else {
                $data += $request->validate(['weight' => 'required|numeric|min:0|max:100']);
            }
            $criteria->fill($data)->save();

            return $criteria;
        }, 3);
    }

    // Store a newly created resource in storage.
    public function store(Request $request)
    {
        $criteria = $this->saveCriteria($request, new Criteria());

        AuditLog::log('criteria_created', "Created criteria: {$criteria->name}");

        // Redirect back to the event show page if event_id was provided
        if ($request->has('event_id')) {
            return redirect(route('events.show', $request->event_id) . '#criteria')
                ->with('success', 'Criteria created successfully.');
        }

        return redirect()->route('events.index')
            ->with('success', 'Criteria created successfully.');
    }

    // Display the specified resource.
    public function show(Criteria $criteria)
    {
        return view('admin.criteria.show', compact('criteria'));
    }

    // Show the form for editing the specified resource.
    public function edit(Criteria $criteria)
    {
        $events = Event::whereNull('parent_id')->whereIn('status', ['upcoming', 'ongoing'])->get();
        
        if (!$events->contains('id', $criteria->event_id)) {
            $specificEvent = Event::find($criteria->event_id);
            if ($specificEvent) $events->push($specificEvent);
        }
        
        $events->loadSum('criteria', 'weight')->loadSum('criteria', 'max_points');

        return view('admin.criteria.edit', compact('criteria', 'events'));
    }

    // Update the specified resource in storage.
    public function update(Request $request, Criteria $criteria)
    {
        $this->saveCriteria($request, $criteria);

        AuditLog::log('criteria_updated', "Updated criteria: {$criteria->name}");

        return redirect(route('events.show', $criteria->event_id) . '#criteria')
            ->with('success', 'Criteria updated successfully.');
    }

    // Remove the specified resource from storage.
    public function destroy(Criteria $criteria, RecordDeletion $deletion)
    {
        $eventId = $criteria->event_id;
        $deletion->delete($criteria);

        if ($eventId) {
            return redirect(route('events.show', $eventId) . '#criteria')
                ->with('success', 'Criteria deleted successfully.');
        }

        return redirect()->route('events.index')
            ->with('success', 'Criteria deleted successfully.');
    }
}
