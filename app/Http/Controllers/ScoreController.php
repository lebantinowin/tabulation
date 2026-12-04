<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveScoreRequest;
use App\Models\Score;
use App\Models\Contestant;
use App\Models\Criteria;
use App\Models\Event;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ScoreController extends Controller
{
    // Display a listing of the resource - only current judge's scores
    public function index(Request $request)
    {
        $judge = Auth::user();
        $eventId = $judge->event_id; // always scope to judge's event

        $scores = Score::with(['contestant', 'criteria', 'judge'])
            ->where('judge_id', $judge->id);

        if ($eventId) {
            $scores = $scores->whereHas('contestant', function ($query) use ($eventId) {
                $query->where('event_id', $eventId);
            });
        }

        $scores = $scores->get();

        $criterias   = $eventId ? Criteria::where('event_id', $eventId)->get()   : collect();
        $contestants = $eventId ? Contestant::where('event_id', $eventId)->orderBy('number')->get()  : collect();

        return view('judge.scores.index', compact('scores', 'criterias', 'contestants', 'eventId'));
    }

    // Show the form for creating a new resource.
    public function create(Request $request)
    {
        $eventId = $request->user()->event_id;
        
        $contestants = $eventId ? Contestant::where('event_id', $eventId)->get() : collect();
        $criterias = $eventId ? Criteria::where('event_id', $eventId)->get() : collect();
        $events = Event::whereKey($eventId)->where('is_archived', false)->get();
        
        return view('judge.scores.create', compact('contestants', 'criterias', 'events', 'eventId'));
    }

    // Store a newly created resource in storage (auto-save).
    public function store(SaveScoreRequest $request)
    {
        $data = $request->validated();
        $data['judge_id'] = Auth::id();

        $contestant = Contestant::find($request->contestant_id);
        $criteria = Criteria::find($request->criteria_id);

        // Check if score already exists for this judge, contestant, and criteria
        $existingScore = Score::where('judge_id', Auth::id())
            ->where('contestant_id', $request->contestant_id)
            ->where('criteria_id', $request->criteria_id)
            ->first();

        if ($existingScore) {
            if ($existingScore->is_locked) {
                if ($request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => 'Cannot update a locked score.'], 423);
                }
                return back()->with('error', 'Cannot update a locked score.');
            }
            $existingScore->update($data);
            
            // Audit log for score update
            AuditLog::log('score_update', 'Updated score for contestant "' . $contestant->name . '" criteria "' . $criteria->name . '"');
            
            if ($request->wantsJson()) {
                return response()->json(['success' => true, 'message' => 'Score auto-saved successfully.']);
            }
            return redirect()->route('scores.index')
                ->with('success', 'Score auto-saved successfully.');
        }

        Score::create($data);

        // Audit log for new score
        AuditLog::log('score_created', 'Submitted score for contestant "' . $contestant->name . '" criteria "' . $criteria->name . '"');

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Score submitted successfully.']);
        }
        return redirect()->route('scores.index')
            ->with('success', 'Score submitted successfully.');
    }

    // Lock scores - with "Are you sure?" validation
    public function lock(Request $request)
    {
        $data = $request->validate([
            'score_ids' => ['required', 'array', 'min:1'],
            'score_ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $scoreIds = $data['score_ids'];

        // Check if all selected scores have values
        $scores = Score::whereIn('id', $scoreIds)
            ->where('judge_id', Auth::id())
            ->whereHas('contestant', fn ($query) => $query->where('event_id', $request->user()->event_id))
            ->whereHas('criteria', fn ($query) => $query->where('event_id', $request->user()->event_id))
            ->get();

        abort_unless($request->user()->event_id !== null && $scores->count() === count($scoreIds), 403);
        
        // Get all criteria for the event
        $criteriaIds = $scores->pluck('criteria_id')->unique();
        
        // Check if all contestants have scores for all criteria
        $contestantIds = $scores->pluck('contestant_id')->unique();
        
        foreach ($contestantIds as $contestantId) {
            foreach ($criteriaIds as $criteriaId) {
                $hasScore = Score::where('contestant_id', $contestantId)
                    ->where('criteria_id', $criteriaId)
                    ->where('judge_id', Auth::id())
                    ->exists();
                    
                if (!$hasScore) {
                    return back()->with('error', 'Cannot lock: Missing score for contestant and criteria.');
                }
            }
        }

        // Lock all scores
        Score::whereIn('id', $scoreIds)->update([
            'is_locked' => true,
            'locked_at' => now(),
        ]);

        // Audit log for locking scores
        AuditLog::log('score_locked', 'Locked ' . count($scoreIds) . ' scores');

        return back()->with('success', 'Scores locked successfully.');
    }

    // Unlock scores (admin only or judge can unlock their own within grace period)
    public function unlock(Score $score)
    {
        // Only allow judge to unlock their own scores
        if ($score->judge_id != Auth::id() && !Auth::user()->isAdmin()) {
            return back()->with('error', 'Unauthorized to unlock this score.');
        }

        $contestant = $score->contestant;
        $criteria = $score->criteria;

        $score->update([
            'is_locked' => false,
            'locked_at' => null,
        ]);

        // Audit log for unlocking score
        AuditLog::log('score_unlocked', 'Unlocked score for contestant "' . $contestant->name . '" criteria "' . $criteria->name . '"');

        return back()->with('success', 'Score unlocked successfully.');
    }

    // Display the specified resource.
    public function show(Score $score)
    {
        if ($score->judge_id != Auth::id() && !Auth::user()->isAdmin()) {
            return back()->with('error', 'Unauthorized to view this score.');
        }

        return view('judge.scores.show', compact('score'));
    }

    // Show the form for editing the specified resource.
    public function edit(Score $score)
    {
        if ($score->judge_id != Auth::id() && !Auth::user()->isAdmin()) {
            return back()->with('error', 'Unauthorized to edit this score.');
        }

        if ($score->is_locked) {
            return back()->with('error', 'Cannot edit a locked score.');
        }

        $eventId = $score->contestant->event_id;
        $contestants = Contestant::where('event_id', $eventId)->get();
        $criterias = Criteria::where('event_id', $eventId)->get();
        return view('judge.scores.edit', compact('score', 'contestants', 'criterias'));
    }

    // Update the specified resource in storage.
    public function update(SaveScoreRequest $request, Score $score)
    {
        if ($score->judge_id != Auth::id() && !Auth::user()->isAdmin()) {
            return back()->with('error', 'Unauthorized to update this score.');
        }

        if ($score->is_locked) {
            return back()->with('error', 'Cannot update a locked score.');
        }

        $criteria = Criteria::findOrFail($request->criteria_id);

        $contestant = Contestant::find($request->contestant_id);

        $score->update($request->validated());

        // Audit log for score update
        AuditLog::log('score_update', 'Updated score for contestant "' . $contestant->name . '" criteria "' . $criteria->name . '"');

        return redirect()->route('scores.index')
            ->with('success', 'Score updated successfully.');
    }

    // Remove the specified resource from storage.
    public function destroy(Score $score)
    {
        if ($score->judge_id != Auth::id() && !Auth::user()->isAdmin()) {
            return back()->with('error', 'Unauthorized to delete this score.');
        }

        if ($score->is_locked) {
            return back()->with('error', 'Cannot delete a locked score.');
        }

        $contestant = $score->contestant;
        $criteria = $score->criteria;

        $score->delete();

        // Audit log for score deletion
        AuditLog::log('score_deleted', 'Deleted score for contestant "' . $contestant->name . '" criteria "' . $criteria->name . '"');

        return redirect()->route('scores.index')
            ->with('success', 'Score deleted successfully.');
    }
}
