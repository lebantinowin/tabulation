@extends('layouts.app')

@section('title', 'Assistance Requests')

@section('content')
<div class="page-header">
    <h1><lucide-icon name="hand-helping" style="margin-right: 10px;"></lucide-icon> Assistance Requests</h1>
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif

<div class="card" style="padding: 0; border: none; background: transparent; box-shadow: none;">
    <table style="width: 100%; border-collapse: separate; border-spacing: 0; background: var(--color-white); border-radius: 12px; overflow: hidden; box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06); border: 1px solid var(--color-border);">
        <thead>
            <tr>
                <th style="padding: 1.2rem 1rem;">Judge</th>
                <th style="padding: 1.2rem 1rem;">Event</th>
                <th style="padding: 1.2rem 1rem;">Message</th>
                <th style="padding: 1.2rem 1rem;">Requested At</th>
                <th style="padding: 1.2rem 1rem; text-align: center;">Status</th>
                <th style="padding: 1.2rem 1rem; text-align: right;">Action</th>
            </tr>
        </thead>
        <tbody>
            @forelse($assistanceRequests as $request)
            <tr style="transition: background-color 0.2s;">
                <td style="padding: 1rem; border-bottom: 1px solid var(--color-border); vertical-align: middle;">
                    <div style="display: flex; align-items: center; gap: 0.75rem;">
                        <div style="width: 38px; height: 38px; border-radius: 8px; background: {{ $request->is_confirmed ? 'var(--color-secondary)' : '#cc0000' }}; color: white; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 0.95rem; flex-shrink: 0; box-shadow: 0 2px 6px rgba(0,0,0,0.1);">
                            @if($request->judge->image && !$request->judge->trashed())
                                <img src="{{ $request->judge->image_url }}" alt="Avatar" style="width: 100%; height: 100%; object-fit: cover; border-radius: 8px;">
                            @else
                                {{ strtoupper(substr($request->judge->name, 0, 1)) }}
                            @endif
                        </div>
                        <div>
                            <strong style="font-size: 0.95rem; color: var(--color-text);">{{ $request->judge->name }}</strong>
                            <div style="font-size: 0.78rem; color: var(--color-muted);">
                                @if($request->judge->trashed() || !$request->judge->exists)
                                    Deleted judge
                                @elseif($request->judge->judge_number)
                                    Judge {{ $request->judge->judge_number }}
                                @else
                                    Official Judge
                                @endif
                            </div>
                        </div>
                    </div>
                </td>
                <td style="padding: 1rem; border-bottom: 1px solid var(--color-border); vertical-align: middle; font-size: 0.9rem; color: var(--color-text);">
                    @if($request->event)
                        <strong>{{ $request->event->name }}</strong>
                        @if($request->event->trashed())
                            <span style="color: var(--color-muted);">(deleted)</span>
                        @endif
                        <div style="font-size: 0.75rem; color: var(--color-muted);">
                            <lucide-icon name="calendar-days"></lucide-icon> {{ \Carbon\Carbon::parse($request->event->date)->format('M d, Y') }}
                        </div>
                    @else
                        <span style="color: var(--color-muted);">N/A</span>
                    @endif
                </td>
                <td style="padding: 1rem; border-bottom: 1px solid var(--color-border); vertical-align: middle; max-width: 300px;">
                    <div style="padding: 8px 12px; background: rgba(0,0,0,0.03); border-radius: 8px; font-size: 0.88rem; color: #333; line-height: 1.4; font-style: italic;">
                        "{{ $request->message ?? 'No optional message left.' }}"
                    </div>
                </td>
                <td style="padding: 1rem; border-bottom: 1px solid var(--color-border); vertical-align: middle; font-size: 0.85rem; color: var(--color-muted);">
                    <div>{{ $request->created_at->format('M d, Y h:i A') }}</div>
                    <div style="font-size: 0.78rem; font-weight: 500; color: {{ $request->is_confirmed ? 'var(--color-muted)' : '#cc0000' }}; margin-top: 2px;">
                        <lucide-icon name="clock"></lucide-icon> {{ $request->created_at->diffForHumans() }}
                    </div>
                </td>
                <td style="padding: 1rem; border-bottom: 1px solid var(--color-border); vertical-align: middle; text-align: center;">
                    @if($request->is_confirmed)
                        <span class="badge badge-success" style="background-color: var(--color-success); color: white; display: inline-flex; align-items: center; gap: 4px; padding: 0.4rem 0.8rem; border-radius: 20px; font-weight: 600; font-size: 0.78rem;">
                            <lucide-icon name="circle-check"></lucide-icon> Resolved
                        </span>
                        <div style="font-size: 0.72rem; color: var(--color-muted); margin-top: 4px;">
                            At {{ $request->confirmed_at ? $request->confirmed_at->format('h:i A') : 'N/A' }}
                        </div>
                    @else
                        <span class="badge badge-danger animate-pulse" style="background-color: #cc0000; color: white; display: inline-flex; align-items: center; gap: 4px; padding: 0.4rem 0.8rem; border-radius: 20px; font-weight: 600; font-size: 0.78rem;">
                            <lucide-icon name="circle-alert"></lucide-icon> Pending Help
                        </span>
                    @endif
                </td>
                <td style="padding: 1rem; border-bottom: 1px solid var(--color-border); vertical-align: middle; text-align: right;">
                    @if(!$request->is_confirmed)
                        <form action="{{ route('superadmin.assistance-requests.resolve', $request->id) }}" method="POST" style="display: inline-block;">
                            @csrf
                            <button type="submit" class="btn btn-sm" style="background: #2e7d32; color: white; display: inline-flex; align-items: center; gap: 6px; padding: 0.5rem 0.9rem; font-size: 0.8rem; border-radius: 6px;">
                                <lucide-icon name="check"></lucide-icon> Mark Resolved
                            </button>
                        </form>
                    @else
                        <button class="btn btn-sm" style="background: var(--color-muted); color: white; opacity: 0.6; cursor: not-allowed; display: inline-flex; align-items: center; gap: 6px; padding: 0.5rem 0.9rem; font-size: 0.8rem; border-radius: 6px;" disabled>
                            <lucide-icon name="check"></lucide-icon> Resolved
                        </button>
                    @endif
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="6" class="text-center text-muted" style="padding: 4rem 2rem; background: var(--color-white);">
                    <div style="background: rgba(40, 167, 69, 0.1); width: 64px; height: 64px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 1.25rem;">
                        <lucide-icon name="circle-check" style="color: #28a745; font-size: 2.2rem;"></lucide-icon>
                    </div>
                    <h3 style="font-size: 1.15rem; font-weight: 600; margin-bottom: 0.25rem; color: var(--color-text);">All Clear!</h3>
                    <p style="color: var(--color-muted); font-size: 0.88rem; margin: 0;">No assistance requests have been submitted yet.</p>
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>

@if($assistanceRequests->hasPages())
<div style="margin-top: 1.5rem; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
    <span style="font-size: 0.85rem; color: var(--color-muted);">
        Showing <strong>{{ $assistanceRequests->firstItem() }}</strong> to <strong>{{ $assistanceRequests->lastItem() }}</strong> of <strong>{{ $assistanceRequests->total() }}</strong> requests
    </span>
    {{ $assistanceRequests->links('pagination::custom') }}
</div>
@endif

<style>
    @keyframes pulse-icon {
        0% { transform: scale(1); opacity: 1; }
        50% { transform: scale(1.1); opacity: 0.8; }
        100% { transform: scale(1); opacity: 1; }
    }
    .animate-pulse {
        animation: pulse-icon 1.5s infinite;
    }
    tbody tr:hover td {
        background-color: rgba(0, 0, 0, 0.015);
    }
</style>
@endsection
