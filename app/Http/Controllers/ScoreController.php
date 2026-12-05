<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveScoreRequest;
use App\Models\Contestant;
use App\Models\Criteria;
use App\Models\Event;
use App\Models\JudgeFeedback;
use App\Models\Score;
use App\Services\ScoreService;
use Illuminate\Http\Request;

class ScoreController extends Controller
{
    public function index(Request $request)
    {
        $judge = $request->user();
        $eventId = $judge->event_id;
        $scores = Score::with(['contestant', 'criteria'])->where('judge_id', $judge->id)
            ->whereHas('contestant', fn ($q) => $q->where('event_id', $eventId))
            ->whereHas('criteria', fn ($q) => $q->where('event_id', $eventId))->get();
        $criterias = $eventId ? Criteria::where('event_id', $eventId)->get() : collect();
        $contestants = $eventId ? Contestant::where('event_id', $eventId)->orderBy('number')->get() : collect();
        $event = $judge->event;

        return view('judge.scores.index', compact('scores', 'criterias', 'contestants', 'eventId', 'event'));
    }

    public function create(Request $request)
    {
        $eventId = $request->user()->event_id;
        $contestants = $eventId ? Contestant::where('event_id', $eventId)->get() : collect();
        $criterias = $eventId ? Criteria::where('event_id', $eventId)->get() : collect();
        $events = Event::whereKey($eventId)->where('is_archived', false)->get();

        return view('judge.scores.create', compact('contestants', 'criterias', 'events', 'eventId'));
    }

    public function store(SaveScoreRequest $request, ScoreService $service)
    {
        $score = $service->save($request->user(), $request->validated());
        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Score saved successfully.', 'score' => $score]);
        }

        return redirect()->route('scores.index')->with('success', 'Score saved successfully.');
    }

    public function lock(Request $request, ScoreService $service)
    {
        $data = $request->validate(['score_ids' => ['required', 'array', 'min:1'], 'score_ids.*' => ['required', 'integer', 'distinct']]);
        $service->lock($request->user(), $data['score_ids']);

        return back()->with('success', 'Scores locked successfully.');
    }

    public function finalize(Request $request, ScoreService $service)
    {
        $service->lock($request->user());

        $judge = $request->user();
        $feedbackExists = JudgeFeedback::where('judge_id', $judge->id)
            ->where('event_id', $judge->event_id)
            ->exists();

        if (!$feedbackExists) {
            return back()->with('success', 'All your scores are finalized.')
                ->with('show_feedback_modal', true);
        }

        return back()->with('success', 'All your scores are finalized.');
    }

    public function unlock(Request $request, Score $score, ScoreService $service)
    {
        $service->unlock($request->user(), $score);

        return back()->with('success', 'Score unlocked successfully.');
    }

    public function show(Request $request, Score $score)
    {
        $this->assertOwned($request, $score);

        return view('judge.scores.show', compact('score'));
    }

    public function edit(Request $request, Score $score)
    {
        $this->assertOwned($request, $score);
        abort_if($score->is_locked, 423, 'Cannot edit a locked score.');
        $contestants = collect([$score->contestant]);
        $criterias = collect([$score->criteria]);

        return view('judge.scores.edit', compact('score', 'contestants', 'criterias'));
    }

    public function update(SaveScoreRequest $request, Score $score, ScoreService $service)
    {
        $service->save($request->user(), $request->validated(), $score);

        return redirect()->route('scores.index')->with('success', 'Score updated successfully.');
    }

    public function destroy(Request $request, Score $score, ScoreService $service)
    {
        $service->delete($request->user(), $score);

        return redirect()->route('scores.index')->with('success', 'Score deleted successfully.');
    }

    private function assertOwned(Request $request, Score $score): void
    {
        abort_unless($score->judge_id == $request->user()->id && $score->contestant?->event_id == $request->user()->event_id, 403);
    }
}
