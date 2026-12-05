<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Contestant;
use App\Models\Criteria;
use App\Models\Event;
use App\Models\EccentriChoiceVote;
use App\Models\Score;
use App\Models\Tabulation;
use App\Models\User;
use App\Services\ResultsCalculator;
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

    // Export all results (overall) to CSV
    public function export(Request $request)
    {
        $eventId = $request->get('event_id');
        if (! $eventId) {
            return back()->with('error', 'Please select an event.');
        }

        $event = Event::findOrFail($eventId);
        [$results, $criterias, $eventJudges] = $this->computeResults($event);

        $filename = preg_replace('/[^A-Za-z0-9_\-]/', '_', $event->name).'_Overall_Results.csv';
        $headers = [
            'Content-type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $columns = ['Rank', 'Contestant Number', 'Contestant Name'];
        foreach ($criterias as $criteria) {
            $columns[] = $criteria->name.' ('.$criteria->weight.'%)';
        }
        $columns[] = 'Total Score';
        $columns[] = 'Remarks';

        $callback = function () use ($results, $criterias, $columns) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $columns);

            foreach ($results as $result) {
                $row = [
                    $result['rank'] ?? 'N/A',
                    $result['contestant']->number ?? '',
                    $result['contestant']->name,
                ];
                foreach ($criterias as $criteria) {
                    $row[] = number_format($result['criteria_scores'][$criteria->id]['average'] ?? 0, 2);
                }
                $row[] = number_format($result['total_score'], 2);
                $row[] = $result['is_overridden'] ? 'Overridden' : '';

                fputcsv($file, $row);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    // Export results by category to CSV
    public function exportCategory(Request $request, $criteriaId)
    {
        $criteria = Criteria::findOrFail($criteriaId);
        $event = Event::findOrFail($criteria->event_id);

        [$results, $criterias, $eventJudges] = $this->computeResults($event, $criteria->id);

        $filename = preg_replace('/[^A-Za-z0-9_\-]/', '_', $event->name).'_'.preg_replace('/[^A-Za-z0-9_\-]/', '_', $criteria->name).'_Results.csv';
        $headers = [
            'Content-type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $columns = ['Rank', 'Contestant Number', 'Contestant Name', 'Score'];

        $callback = function () use ($results, $criteria, $columns) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $columns);

            $criteriaResults = [];
            foreach ($results as $result) {
                $criteriaResults[] = [
                    'contestant' => $result['contestant'],
                    'average' => $result['criteria_scores'][$criteria->id]['average'] ?? 0,
                ];
            }
            usort($criteriaResults, function ($a, $b) {
                return $b['average'] <=> $a['average'];
            });

            $rank = 1;
            foreach ($criteriaResults as $cr) {
                $row = [
                    $rank++,
                    $cr['contestant']->number ?? '',
                    $cr['contestant']->name,
                    number_format($cr['average'], 2),
                ];
                fputcsv($file, $row);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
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
            Tabulation::updateOrCreate(['contestant_id' => $contestant->id], ['event_id' => $event->id, 'total_score' => $request->total_score]);
            AuditLog::log('score_override', 'Overridden total for contestant '.$contestant->name.' to '.$request->total_score);
        }, 3);

        return back()->with('success', 'Score overridden successfully.');
    }

    // Finalize only complete, correctly weighted score sheets.
    public function lock(Request $request)
    {
        $request->validate(['event_id' => 'required|exists:events,id']);
        DB::transaction(function () use ($request) {
            $event = Event::whereKey($request->event_id)->lockForUpdate()->firstOrFail();
            $progress = app(ResultsCalculator::class)->progress($event);
            if (! $progress['ready'] || ! $progress['weights_valid']) {
                throw ValidationException::withMessages(['event_id' => 'Every judge must finalize all scores and criteria weights must total 100% before results can be locked.']);
            }
            $event->results_locked = true;
            $event->save();
            foreach ($event->contestants as $contestant) {
                Tabulation::updateOrCreate(['contestant_id' => $contestant->id], ['event_id' => $event->id, 'is_locked' => true]);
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

        return back()->with('success', 'Results reopened. Judges may unlock their score sheets.');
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

    // ECCENTRI Choice standings
    public function eccentriChoice(Request $request)
    {
        $eventId = $request->get('event_id');
        if (! $eventId) {
            return back()->with('error', 'Please select an event.');
        }

        $event = Event::findOrFail($eventId);
        $standings = EccentriChoiceVote::where('event_id', $event->id)
            ->selectRaw('contestant_id, COUNT(*) as vote_count')
            ->groupBy('contestant_id')
            ->with('contestant')
            ->get()
            ->sortByDesc('vote_count')
            ->values();

        $winner = $standings->first();
        $adminName = Auth::user()?->name;

        $pdf = Pdf::loadView('admin.tabulation.print-eccentri-choice', compact('event', 'standings', 'winner', 'adminName'))
            ->setPaper('a4', 'portrait');

        $filename = preg_replace('/[^A-Za-z0-9_\-]/', '_', $event->name).'_ECCENTRI_Choice_Award.pdf';

        return response()->streamDownload(function () use ($pdf) {
            echo $pdf->output();
        }, $filename, ['Content-Type' => 'application/pdf']);
    }
}
