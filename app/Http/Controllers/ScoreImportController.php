<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\User;
use App\Services\ImportSheet;
use App\Services\ScoreService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class ScoreImportController extends Controller
{
    private function check(Event $event, ?User $judge): void
    {
        abort_if($event->results_locked || $event->is_archived || $event->status === 'completed', 423, 'Scoring is closed.');
        if ($judge) {
            abort_unless($judge->isJudge() && $judge->is_active && $judge->event_id == $event->id, 404);
        }
    }

    public function show(Event $event, User $judge, ImportSheet $sheets)
    {
        $this->check($event, $judge);
        $sheet = $sheets->review($event, $judge) + ['eventName' => $event->name, 'judgeName' => $judge->name];
        $judges = $event->judges()->where('is_active', true)->orderBy('judge_number')->orderBy('name')->get();

        return view('admin.score-import.show', compact('event', 'judge', 'sheet', 'judges'));
    }

    public function print(Event $event, ImportSheet $templates, ?User $judge = null)
    {
        $this->check($event, $judge);
        $judges = $judge ? collect([$judge]) : $event->judges()->where('is_active', true)
            ->orderBy('judge_number')->orderBy('name')->get();
        abort_if($judges->isEmpty(), 422, 'Assign an active judge before printing.');
        $sheets = $judges->map(fn ($panelist) => $templates->layout($event, $panelist) + ['judgeName' => $panelist->name]);
        $pdf = Pdf::loadView('admin.score-import.print', compact('event', 'sheets'))->setPaper('a4', 'landscape');

        return $pdf->stream('score-sheets-'.$event->id.($judge ? '-'.$judge->id : '').'.pdf');
    }

    public function store(Request $request, Event $event, User $judge, ImportSheet $sheets, ScoreService $service)
    {
        $this->check($event, $judge);
        $request->validate(['scores' => ['required', 'array', 'list', 'min:1', 'max:2500']]);
        $data = $request->validate([
            'event_id' => ['required', 'integer', 'in:'.$event->id],
            'score_revision' => ['required', 'integer', 'min:0'],
            'version' => ['required', 'string', 'size:64'],
            'source' => ['required', 'in:spreadsheet,image'],
            'confirmed' => ['required', 'accepted'],
            'finalize' => ['sometimes', 'boolean'],
            'overwrite' => ['required', 'boolean'],
            'scores.*' => ['required', 'array:contestant_id,criteria_id,score'],
            'scores.*.contestant_id' => ['required', 'integer', 'min:1'],
            'scores.*.criteria_id' => ['required', 'integer', 'min:1'],
            'scores.*.score' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
        ]);
        if ($request->boolean('finalize')) {
            $request->validate(['confirm_finalization' => ['required', 'accepted']]);
        }
        $count = $service->import($judge, $data, $sheets);
        $request->session()->flash('success', $request->boolean('finalize')
            ? 'All scores finalized for '.$judge->name.'.'
            : "$count scores imported for ".$judge->name.'.');

        return response()->json(['success' => true, 'count' => $count]);
    }
}
