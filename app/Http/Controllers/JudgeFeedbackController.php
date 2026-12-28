<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\JudgeFeedback;
use App\Services\ScoreService;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

class JudgeFeedbackController extends Controller
{
    public function store(Request $request, ScoreService $service)
    {
        $judge = $request->user();
        abort_unless($judge->isJudge() && $judge->is_active && $judge->event_id, 403);

        $data = $request->validate([
            'event_id' => ['sometimes', 'integer', 'in:'.$judge->event_id],
            'rating' => ['required', 'integer', 'between:1,5'],
            'suggestion' => ['nullable', 'string', 'max:2000'],
        ]);

        $feedback = DB::transaction(function () use ($judge, $service, $data) {
            $event = Event::whereKey($judge->event_id)->lockForUpdate()->firstOrFail();
            abort_unless($service->isFinalized($judge, $event), 422, 'Finalize all scores before sending feedback.');
            $feedback = JudgeFeedback::updateOrCreate(
                ['judge_id' => $judge->id, 'event_id' => $event->id],
                ['rating' => $data['rating'], 'suggestion' => $data['suggestion'] ?? null],
            );
            $action = $feedback->wasRecentlyCreated ? 'judge_feedback_submitted' : 'judge_feedback_updated';
            AuditLog::log($action, 'Judge feedback for event '.$event->id);

            return $feedback;
        }, 3);

        return redirect()->route('scores.index')->with('success', $feedback->wasRecentlyCreated
            ? 'Thank you for your feedback!' : 'Feedback updated successfully.');
    }
}
