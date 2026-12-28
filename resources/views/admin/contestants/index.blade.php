@extends('layouts.app')

@section('title', 'Contestants - Admin')

@section('content')
<div class="page-header">
    <h1>Contestants Management</h1>
    @if(auth()->user()->isSuperAdmin())
    <a href="{{ route('contestants.create', $selectedEventId ? ['event_id' => $selectedEventId] : []) }}" class="btn btn-primary" title="Add New Contestant">
        <lucide-icon name="user-plus"></lucide-icon> Add Contestant
    </a>
    @endif
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif

<div class="card" style="padding: 1rem 1.5rem; margin-bottom: 1rem;">
    <form method="GET" action="{{ route('contestants.index') }}" style="display: flex; align-items: center; gap: 1rem; flex-wrap: wrap;">
        <label style="font-weight: 600; white-space: nowrap;"><lucide-icon name="calendar-days" style="margin-right: 6px;"></lucide-icon> Filter by Event:</label>
        <select name="event_id" onchange="this.form.submit()" style="flex: 1; min-width: 220px; max-width: 400px;">
            <option value="">— All Events —</option>
            @foreach($events as $event)
                <option value="{{ $event->id }}" {{ $selectedEventId == $event->id ? 'selected' : '' }}>
                    {{ $event->name }} ({{ \Carbon\Carbon::parse($event->date)->format('M d, Y') }})
                </option>
            @endforeach
        </select>
        @if($selectedEventId)
            <a href="{{ route('contestants.index') }}" class="btn btn-secondary" style="padding: 0.4rem 0.8rem; font-size: 0.9rem;">Clear</a>
        @endif
    </form>
</div>

@if($contestants->isNotEmpty())
    <x-bulk-delete resource="contestants" :paginated="$contestants->hasPages()" :filter-event-id="$selectedEventId" />
@endif
<table>
    <thead>
        <tr>
            <x-bulk-column resource="contestants" />
            <th>Photo</th>
            <th>Name</th>
            <th>Number</th>
            <th>Event</th>
            <th>Actions</th>
        </tr>
    </thead>
    <tbody>
        @forelse($contestants as $contestant)
        <tr>
            <x-bulk-column resource="contestants" :id="$contestant->id" :label="$contestant->name" :disabled="(bool) $contestant->event?->results_locked" />
            <td>
                <img src="{{ $contestant->image_url }}" alt="{{ $contestant->name }}" class="profile-image">
            </td>
            <td>{{ $contestant->name }}</td>
            <td>{{ $contestant->number }}</td>
            <td>{{ $contestant->event->name ?? 'N/A' }}</td>
            <td>
                <div class="actions" style="display: flex; gap: 0.5rem;">
                    <a href="{{ route('contestants.show', $contestant->id) }}" class="btn-icon btn-icon-view" title="View Contestant Details">
                        <lucide-icon name="eye"></lucide-icon>
                    </a>
                    @if(auth()->user()->isSuperAdmin())
                    <a href="{{ route('contestants.edit', $contestant->id) }}" class="btn-icon btn-icon-edit" title="Edit Contestant">
                        <lucide-icon name="square-pen"></lucide-icon>
                    </a>
                    <form action="{{ route('contestants.destroy', $contestant->id) }}" method="POST" style="display: inline;" id="deleteContestantForm{{ $contestant->id }}">
                        @csrf
                        @method('DELETE')
                        <button type="button" class="btn-icon btn-icon-delete" onclick="confirmForm(document.getElementById('deleteContestantForm{{ $contestant->id }}'), 'This contestant and all their scores will be deleted.', {title: 'Delete Contestant?'})" title="Delete Contestant">
                            <lucide-icon name="trash-2"></lucide-icon>
                        </button>
                    </form>
                    @endif
                </div>
            </td>
        </tr>
        @empty
        <tr>
            <td colspan="{{ auth()->user()->isSuperAdmin() ? 6 : 5 }}" class="text-center">No contestants found{{ $selectedEventId ? ' for this event' : '' }}.</td>
        </tr>
        @endforelse
    </tbody>
</table>

@if($contestants->hasPages())
<div class="mt-4 flex justify-between items-center" style="flex-wrap: wrap; gap: 1rem;">
    <div class="pagination-info" style="font-size: 0.85rem; color: var(--color-muted);">
        Showing {{ $contestants->firstItem() }} to {{ $contestants->lastItem() }} of {{ $contestants->total() }} contestants
    </div>
    {{ $contestants->links('pagination::custom') }}
</div>
@endif

@endsection
