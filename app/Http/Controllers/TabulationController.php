<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Contestant;
use App\Models\Criteria;
use App\Models\Event;
use App\Models\Score;
use App\Models\Tabulation;
use App\Models\User;
use App\Services\ResultsCalculator;
use App\Services\SantiagoRounds;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TabulationController extends Controller
{
    private function computeResults(Event $event, $singleCriteriaId = null, $specificJudgeId = null)
    {
        $judgeId = $specificJudgeId ?: (Auth::user()?->isJudge() ? Auth::id() : null);

        return app(ResultsCalculator::class)->calculate($event, $singleCriteriaId, $judgeId);
    }

    // Display tabulation results
    public function results(Request $request)
    {
        $eventId = $request->get('event_id');

        if ($eventId) {
            $event = Event::findOrFail($eventId);
            [$results, $criterias, $judges] = $this->computeResults($event);

            return view('admin.tabulation.results', compact('event', 'results', 'criterias', 'judges'));
        }

        $events = Event::where('is_archived', false)->get();

        return view('admin.tabulation.results', compact('events'));
    }

    // Download overall results as PDF
    public function print(Request $request)
    {
        $eventId = $request->get('event_id');

        if (! $eventId) {
            return back()->with('error', 'Please select an event.');
        }

        $event = Event::findOrFail($eventId);
        [$results, $criterias, $eventJudges] = $this->computeResults($event);

        $adminName = $request->input('admin_name');
        $judges = $request->input('judges', []);

        $orientation = count($criterias) > 3 ? 'landscape' : 'portrait';

        $pdf = Pdf::loadView('admin.tabulation.print', compact('event', 'results', 'criterias', 'adminName', 'judges', 'eventJudges', 'orientation'))
            ->setPaper('a4', $orientation);

        $filename = preg_replace('/[^A-Za-z0-9_\-]/', '_', $event->name).'_Overall_Results.pdf';

        return response()->streamDownload(function () use ($pdf) {
            echo $pdf->output();
        }, $filename, ['Content-Type' => 'application/pdf']);
    }

    // Download results by category as PDF
    public function printCategory(Request $request, $criteriaId)
    {
        $criteria = Criteria::findOrFail($criteriaId);
        $event = Event::findOrFail($criteria->event_id);

        [$results, $criterias, $eventJudges] = $this->computeResults($event, $criteria->id);

        $adminName = $request->input('admin_name');
        $judges = $request->input('judges', []);

        $pdf = Pdf::loadView('admin.tabulation.print-category', compact('event', 'criteria', 'results', 'criterias', 'adminName', 'judges', 'eventJudges'))
            ->setPaper('a4', 'portrait');

        $filename = preg_replace('/[^A-Za-z0-9_\-]/', '_', $event->name).'_'.preg_replace('/[^A-Za-z0-9_\-]/', '_', $criteria->name).'_Results.pdf';

        return response()->streamDownload(function () use ($pdf) {
            echo $pdf->output();
        }, $filename, ['Content-Type' => 'application/pdf']);
    }

    // Download results by specific judge as PDF
    public function printJudge(Request $request, $eventId, $judgeId)
    {
        $event = Event::findOrFail($eventId);
        $judge = User::where('role', 'judge')->findOrFail($judgeId);

        // Compute results but filter ONLY for this judge
        [$results, $criterias, $eventJudges] = $this->computeResults($event, null, $judge->id);

        $adminName = Auth::user()->name; // Auto-fill admin name

        $pdf = Pdf::loadView('admin.tabulation.print-judge', compact('event', 'judge', 'results', 'criterias', 'adminName'))
            ->setPaper('a4', 'portrait');

        $judgeLabel = $judge->judge_number ? 'J'.$judge->judge_number.'_' : '';
        $filename = preg_replace('/[^A-Za-z0-9_\-]/', '_', $event->name)
            .'_'.$judgeLabel
            .preg_replace('/[^A-Za-z0-9_\-]/', '_', $judge->name)
            .'_Scores.pdf';

        return response()->streamDownload(function () use ($pdf) {
            echo $pdf->output();
        }, $filename, ['Content-Type' => 'application/pdf']);
    }

    public function export(Request $request)
    {
        $event = Event::findOrFail($request->integer('event_id'));
        [$results, $criteria] = $this->computeResults($event);
        $columns = ['Rank', 'Contestant Number', 'Contestant Name'];
        foreach ($criteria as $criterion) {
            $columns[] = $criterion->name.' ('.$criterion->scaleLabel($event).')';
        }
        $columns[] = $event->usesPoints() ? 'Total Score / '.$event->maximumScore() : 'Total Score (%)';
        $columns[] = 'Remarks';

        $rows = [];
        foreach ($results as $result) {
            $row = [$result['rank'] ?? 'N/A', $result['contestant']->number, $result['contestant']->name];
            foreach ($result['criteria_scores'] as $cell) {
                $row[] = number_format($cell['weighted'], 2, '.', '');
            }
            $row[] = number_format($result['total_score'], 2, '.', '');
            $row[] = $result['placement'] ?? ($result['is_overridden'] ? 'Overridden' : '');
            $rows[] = $row;
        }

        return $this->csv($event->name.'_Overall_Results', $columns, $rows);
    }

    public function exportCategory(int $criteriaId, ResultsCalculator $calculator)
    {
        $criterion = Criteria::findOrFail($criteriaId);
        $event = Event::findOrFail($criterion->event_id);
        [$results] = $this->computeResults($event, $criterion->id);
        $columns = ['Rank', 'Contestant Number', 'Contestant Name', $criterion->name.' ('.$criterion->scaleLabel($event).')'];
        $rows = [];
        foreach ($calculator->categoryResults($results, $criterion) as $row) {
            $rows[] = [$row['rank'] ?? 'N/A', $row['contestant']->number, $row['contestant']->name,
                number_format($row['weighted'], 2, '.', '')];
        }

        return $this->csv($event->name.'_'.$criterion->name.'_Results', $columns, $rows);
    }

    private function csv(string $name, array $columns, array $rows)
    {
        $filename = preg_replace('/[^A-Za-z0-9_-]/', '_', $name).'.csv';

        return response()->streamDownload(function () use ($columns, $rows) {
            $file = fopen('php://output', 'w');
            // Prevent spreadsheet programs from evaluating participant names as formulas.
            $safe = static fn ($value) => is_string($value) && preg_match('/^\s*[=+@-]/', $value) ? "'".$value : $value;
            fputcsv($file, array_map($safe, $columns), escape: '');
            foreach ($rows as $row) {
                fputcsv($file, array_map($safe, $row), escape: '');
            }
            fclose($file);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // Override a contestant's score
    public function override(Request $request)
    {
        $request->validate([
            'contestant_id' => 'required|exists:contestants,id',
            'total_score' => 'required|numeric|min:0',
        ]);

        DB::transaction(function () use ($request) {
            $contestant = Contestant::findOrFail($request->contestant_id);
            $event = Event::whereKey($contestant->event_id)->lockForUpdate()->firstOrFail();
            abort_if($event->results_locked, 423, 'Finalized results cannot be overridden.');
            abort_if($event->scoring_preset, 423, 'Miss Santiago totals come directly from the judges.');
            if ($event->usesPoints()) {
                $request->validate(['total_score' => 'decimal:0,2|max:'.$event->maximumScore().'|numeric']);
            }
            Tabulation::updateOrCreate(['contestant_id' => $contestant->id], ['event_id' => $event->id, 'total_score' => $request->total_score]);
            AuditLog::log('score_override', 'Overridden total for contestant '.$contestant->name.' to '.$request->total_score);
        }, 3);

        return back()->with('success', 'Score overridden successfully.');
    }

    // Finalize only complete, valid score sheets.
    public function lock(Request $request)
    {
        $request->validate(['event_id' => 'required|exists:events,id']);
        DB::transaction(function () use ($request) {
            $event = Event::whereKey($request->event_id)->lockForUpdate()->firstOrFail();
            abort_if($event->results_locked, 423, 'Results are already finalized.');
            $progress = app(ResultsCalculator::class)->progress($event);
            if (! $progress['ready'] || ! $progress['weights_valid'] || ! $progress['setup_valid']) {
                throw ValidationException::withMessages(['event_id' => $event->usesPoints()
                    ? 'Check the round setup and have every judge finalize all scores within the point limits.'
                    : 'Every judge must finalize all scores and criteria weights must total 100% before results can be locked.']);
            }
            $request->validate(['placements' => 'sometimes|array', 'placements.*' => 'required|integer|min:1|max:5']);
            $ranks = SantiagoRounds::tieRanks($progress['ties'], $request->input('placements', []));
            $event->results_locked = true;
            $event->save();
            foreach ($event->contestants as $contestant) {
                $values = ['event_id' => $event->id, 'is_locked' => true];
                if ($event->scoring_preset === SantiagoRounds::FINAL) {
                    $values['rank'] = $ranks[$contestant->id] ?? null;
                }
                Tabulation::updateOrCreate(['contestant_id' => $contestant->id], $values);
            }
            if ($ranks) {
                AuditLog::log('tie_resolved', 'Official placements for event '.$event->id.' by contestant ID '.json_encode($ranks));
            }
            AuditLog::log('results_locked', 'Finalized results for event '.$event->name);
        }, 3);

        return back()->with('success', 'Results finalized. Scoring and overrides are locked.');
    }

    public function unlock(Request $request)
    {
        $request->validate(['event_id' => 'required|exists:events,id']);
        DB::transaction(function () use ($request) {
            $event = Event::whereKey($request->event_id)->lockForUpdate()->firstOrFail();
            $event->results_locked = false;
            $event->save();
            Tabulation::whereHas('contestant', fn ($q) => $q->where('event_id', $event->id))->update(['is_locked' => false]);
            AuditLog::log('results_unlocked', 'Reopened results for event '.$event->name);
        }, 3);

        return back()->with('success', 'Results reopened.');
    }

    // Set message
    public function message(Request $request)
    {
        $request->validate([
            'contestant_id' => 'required|exists:contestants,id',
            'message' => 'nullable|string',
        ]);

        DB::transaction(function () use ($request) {
            $contestant = Contestant::findOrFail($request->contestant_id);
            $event = Event::whereKey($contestant->event_id)->lockForUpdate()->firstOrFail();
            abort_if($event->results_locked, 423, 'Finalized results cannot be changed.');
            Tabulation::updateOrCreate(['contestant_id' => $contestant->id], ['event_id' => $event->id, 'message' => $request->message]);
        }, 3);

        return back()->with('success', 'Message updated successfully.');
    }

    // Public index - shows list of events
    public function publicIndex()
    {
        if (Auth::check() && Auth::user()->isJudge()) {
            $judge = Auth::user();
            if ($judge->event_id) {
                return redirect()->route('results.show', $judge->event_id);
            }
        }

        $events = Event::where('is_archived', false)
            ->whereNull('parent_id')
            ->orderBy('date', 'desc')
            ->paginate(6);

        return view('results.index', compact('events'));
    }

    // Public results - shows results for a specific event
    public function publicResults(Event $event)
    {
        if (Auth::check() && Auth::user()->isJudge()) {
            if (Auth::user()->event_id !== $event->id) {
                abort(403, 'Unauthorized action.');
            }
        }

        [$results, $criterias, $judges] = $this->computeResults($event);

        return view('results.show', compact('event', 'results', 'criterias', 'judges'));
    }
}
