<?php

namespace App\Http\Controllers;

use App\Models\AssistanceRequest;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AssistanceRequestController extends Controller
{
    /**
     * Store a newly created assistance request in storage (Judge).
     */
    public function store(Request $request)
    {
        $judge = Auth::user();
        if (!$judge || !$judge->isJudge()) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }

        // Check if there is already an active pending request from this judge
        $existing = AssistanceRequest::where('judge_id', $judge->id)
            ->where('is_confirmed', false)
            ->first();

        if ($existing) {
            return response()->json([
                'success' => true,
                'message' => 'You already have a pending assistance request. An administrator has been notified.'
            ]);
        }

        $assistanceRequest = AssistanceRequest::create([
            'judge_id' => $judge->id,
            'event_id' => $judge->event_id,
            'message' => $request->input('message') ?? 'Assistance requested by ' . $judge->name,
            'is_confirmed' => false,
        ]);

        AuditLog::log('assistance_requested', 'Judge ' . $judge->name . ' requested assistance.');

        return response()->json([
            'success' => true,
            'message' => 'Assistance request submitted successfully! An administrator will be with you shortly.'
        ]);
    }

    /**
     * Display a listing of assistance requests (Superadmin).
     */
    public function index(Request $request)
    {
        if (!Auth::user()->isSuperAdmin()) {
            abort(403);
        }

        // Paginate all requests: unresolved first, then resolved, latest first
        $assistanceRequests = AssistanceRequest::with(['judge', 'event'])
            ->orderBy('is_confirmed', 'asc')
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return view('admin.assistance-requests.index', compact('assistanceRequests'));
    }

    /**
     * Mark an assistance request as resolved/confirmed (Superadmin).
     */
    public function resolve(Request $request, $id)
    {
        if (!Auth::user()->isSuperAdmin()) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }

        $assistanceRequest = AssistanceRequest::findOrFail($id);
        $assistanceRequest->is_confirmed = true;
        $assistanceRequest->confirmed_at = now();
        $assistanceRequest->save();

        AuditLog::log('assistance_resolved', 'Assistance request from ' . $assistanceRequest->judge->name . ' resolved.');

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Assistance request marked as resolved.'
            ]);
        }

        return redirect()->route('superadmin.assistance-requests.index')->with('success', 'Assistance request marked as resolved.');
    }

    /**
     * Get active unresolved assistance requests (Superadmin JSON polling).
     */
    public function active()
    {
        if (!Auth::user()->isSuperAdmin()) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }

        $activeRequests = AssistanceRequest::with(['judge', 'event'])
            ->where('is_confirmed', false)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($req) {
                return [
                    'id' => $req->id,
                    'judge_name' => $req->judge->name,
                    'judge_number' => $req->judge->judge_number,
                    'event_name' => $req->event ? $req->event->name : 'N/A',
                    'message' => $req->message,
                    'time_ago' => $req->created_at->diffForHumans(),
                ];
            });

        return response()->json([
            'success' => true,
            'active_requests' => $activeRequests,
            'count' => $activeRequests->count()
        ]);
    }
}
