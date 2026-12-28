<?php

namespace App\Http\Controllers;

use App\Http\Requests\BulkSelectionRequest;
use App\Models\Criteria;
use App\Models\Event;
use App\Models\Contestant;
use App\Models\User;
use App\Models\Score;
use App\Models\AuditLog;
use App\Services\BulkSelection;
use App\Services\RecordDeletion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TrashController extends Controller
{
    public function index(Request $request)
    {
        $deletedEvents      = BulkSelection::listing('events', true)->orderBy('id')->paginate(7, ['*'], 'events_page');
        $deletedContestants = BulkSelection::listing('contestants', true)->orderBy('id')->paginate(7, ['*'], 'contestants_page');
        $deletedJudges      = BulkSelection::listing('judges', true)->orderBy('id')->paginate(7, ['*'], 'judges_page');
        $deletedScores      = BulkSelection::listing('scores', true)->orderBy('id')->with([
            'contestant' => function($q) { $q->withTrashed(); },
            'judge'      => function($q) { $q->withTrashed(); }
        ])->paginate(7, ['*'], 'scores_page');

        return view('admin.trash.index', compact(
            'deletedEvents',
            'deletedContestants',
            'deletedJudges',
            'deletedScores'
        ));
    }

    public function bulkRestore(BulkSelectionRequest $request, string $resource): RedirectResponse
    {
        $ids = $request->selectedIds();

        DB::transaction(function () use ($resource, $ids) {
            $query = match ($resource) {
                'events' => Event::onlyTrashed(),
                'contestants' => Contestant::onlyTrashed(),
                'judges' => User::onlyTrashed()->where('role', 'judge'),
                'scores' => Score::onlyTrashed(),
            };

            $records = $query->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            if ($records->count() !== count($ids)) {
                throw ValidationException::withMessages([
                    'ids' => 'Some selected items are no longer in the Recycle Bin. Nothing was restored.',
                ])->errorBag('bulk');
            }

            // Restoring a whole event keeps its finalized results intact.
            if ($resource !== 'events') {
                $eventIds = $resource === 'scores'
                    ? Criteria::whereKey($records->pluck('criteria_id'))->pluck('event_id')->all()
                    : $records->pluck('event_id')->filter()->all();
                $events = Event::withTrashed()->whereKey($eventIds)->orderBy('id')->lockForUpdate()->get();
                if ($events->contains('results_locked', true)) {
                    throw ValidationException::withMessages([
                        'ids' => 'Reopen finalized results before restoring these items. Nothing was restored.',
                    ])->errorBag('bulk');
                }
            }

            foreach ($records as $record) {
                $this->restoreRecord($record);
            }
        }, 3);

        $count = count($ids);
        $label = $count === 1 ? Str::singular($resource) : $resource;

        return redirect()->route('trash.index', ['tab' => $resource])
            ->with('success', "$count $label restored successfully.");
    }

    private function restoreRecord(Event|Contestant|User|Score $record): void
    {
        [$action, $description] = match (true) {
            $record instanceof Event => ['event_restored', "Restored event: {$record->name}"],
            $record instanceof Contestant => ['contestant_restored', "Restored contestant: {$record->name}"],
            $record instanceof User => ['judge_restored', "Restored judge: {$record->name}"],
            $record instanceof Score => ['score_restored', "Restored score ID: {$record->id}"],
        };

        if (!$record->restore()) {
            throw ValidationException::withMessages(['ids' => 'Unable to restore the selection. Nothing was restored.'])->errorBag('bulk');
        }
        AuditLog::log($action, $description);
    }

    public function restoreEvent($id)
    {
        $event = Event::onlyTrashed()->findOrFail($id);
        $this->restoreRecord($event);
        return back()->with('success', 'Event restored successfully.');
    }

    public function forceDeleteEvent($id, RecordDeletion $deletion)
    {
        $event = Event::onlyTrashed()->findOrFail($id);
        $deletion->forceDelete($event);
        return back()->with('success', 'Event permanently deleted.');
    }

    public function restoreContestant($id)
    {
        $contestant = Contestant::onlyTrashed()->findOrFail($id);
        $this->restoreRecord($contestant);
        return back()->with('success', 'Contestant restored successfully.');
    }

    public function forceDeleteContestant($id, RecordDeletion $deletion)
    {
        $contestant = Contestant::onlyTrashed()->findOrFail($id);
        $deletion->forceDelete($contestant);
        return back()->with('success', 'Contestant permanently deleted.');
    }

    public function restoreJudge($id)
    {
        $judge = User::onlyTrashed()->where('role', 'judge')->findOrFail($id);
        $this->restoreRecord($judge);
        return back()->with('success', 'Judge restored successfully.');
    }

    public function forceDeleteJudge($id, RecordDeletion $deletion)
    {
        $judge = User::onlyTrashed()->where('role', 'judge')->findOrFail($id);
        $deletion->forceDelete($judge);
        return back()->with('success', 'Judge permanently deleted.');
    }

    public function restoreScore($id)
    {
        $score = Score::onlyTrashed()->findOrFail($id);
        $this->restoreRecord($score);
        return back()->with('success', 'Score restored successfully.');
    }

    public function forceDeleteScore($id, RecordDeletion $deletion)
    {
        $score = Score::onlyTrashed()->findOrFail($id);
        $deletion->forceDelete($score);
        return back()->with('success', 'Score permanently deleted.');
    }
}
