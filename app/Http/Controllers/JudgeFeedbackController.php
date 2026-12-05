<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\JudgeFeedback;
use Illuminate\Http\Request;

class JudgeFeedbackController extends Controller
{
    public function store(Request $request)
    {
        $judge = $request->user();
        abort_unless($judge->event_id, 422, 'No event is assigned to this judge.');

        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'suggestion' => ['nullable', 'string', 'max:2000'],
        ]);

        JudgeFeedback::updateOrCreate(
            [
                'judge_id' => $judge->id,
                'event_id' => $judge->event_id,
            ],
            [
                'rating' => $data['rating'],
                'suggestion' => trim((string) ($data['suggestion'] ?? '')) ?: null,
            ]
        );

        AuditLog::log('judge_feedback_submitted', 'Judge submitted feedback for event '.$judge->event_id);

        return redirect()->route('scores.index')->with('success', 'Thank you for your feedback!');
    }
}
