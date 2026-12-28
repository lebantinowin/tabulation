<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Contestant;
use App\Models\User;
use App\Models\Score;
use App\Models\AuditLog;
use App\Services\RecordDeletion;
use Illuminate\Http\Request;

class TrashController extends Controller
{
    public function index(Request $request)
    {
        $deletedEvents      = Event::onlyTrashed()->paginate(7, ['*'], 'events_page');
        $deletedContestants = Contestant::onlyTrashed()->with('event')->paginate(7, ['*'], 'contestants_page');
        $deletedJudges      = User::onlyTrashed()->with('event')->where('role', 'judge')->paginate(7, ['*'], 'judges_page');
        $deletedScores      = Score::onlyTrashed()->with([
            'contestant' => function($q) { $q->withTrashed(); },
            'criteria',
            'judge'      => function($q) { $q->withTrashed(); }
        ])->paginate(7, ['*'], 'scores_page');

        return view('admin.trash.index', compact(
            'deletedEvents',
            'deletedContestants',
            'deletedJudges',
            'deletedScores'
        ));
    }

    public function restoreEvent($id)
    {
        $event = Event::onlyTrashed()->findOrFail($id);
        $event->restore();
        AuditLog::log('event_restored', "Restored event: {$event->name}");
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
        $contestant->restore();
        AuditLog::log('contestant_restored', "Restored contestant: {$contestant->name}");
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
        $judge->restore();
        AuditLog::log('judge_restored', "Restored judge: {$judge->name}");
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
        $score->restore();
        AuditLog::log('score_restored', "Restored score ID: {$score->id}");
        return back()->with('success', 'Score restored successfully.');
    }

    public function forceDeleteScore($id, RecordDeletion $deletion)
    {
        $score = Score::onlyTrashed()->findOrFail($id);
        $deletion->forceDelete($score);
        return back()->with('success', 'Score permanently deleted.');
    }
}
