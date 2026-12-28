<?php

namespace App\Http\Controllers;

use App\Http\Requests\BulkSelectionRequest;
use App\Models\Event;
use App\Services\RecordDeletion;
use App\Services\ScoreService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class BulkDeleteController extends Controller
{
    public function __invoke(BulkSelectionRequest $request, RecordDeletion $deletion, ScoreService $scores): RedirectResponse
    {
        $data = $request->validated();
        $ids = $request->selectedIds();
        $count = count($ids);
        $force = $request->routeIs('trash.bulk-destroy');
        $resource = $request->routeIs('scores.bulk-destroy') ? 'scores' : $request->route('resource');
        $eventId = $data['event_id'] ?? null;

        try {
            if ($request->routeIs('scores.bulk-destroy')) {
                $scores->deleteMany($request->user(), $ids);
            } else {
                $deletion->deleteMany($resource, $ids, $force, $eventId);
            }
        } catch (HttpExceptionInterface $e) {
            if ($e->getStatusCode() !== 423 || $request->expectsJson()) {
                throw $e;
            }

            return back()->withErrors(['ids' => $e->getMessage().' Nothing was deleted.'], 'bulk');
        }

        $label = $resource === 'system-admins' ? 'admin accounts' : $resource;
        $label = $count === 1 ? Str::singular($label) : $label;
        $verb = $force ? 'permanently deleted' : 'deleted';
        $message = "$count $label $verb successfully.";

        if ($force) {
            return redirect()->route('trash.index', ['tab' => $resource])->with('success', $message);
        }
        if ($resource === 'criteria') {
            $url = $eventId && Event::whereKey($eventId)->exists()
                ? route('events.show', $eventId).'#criteria'
                : route('events.index');

            return redirect($url)->with('success', $message);
        }

        $filter = isset($data['filter_event_id']) && in_array($resource, ['judges', 'contestants'], true)
            ? ['event_id' => $data['filter_event_id']]
            : [];

        return redirect()->route($resource.'.index', $filter)->with('success', $message);
    }
}
