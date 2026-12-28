@extends('layouts.app')

@section('title', 'Criteria - Admin')

@section('content')
<div class="page-header">
    <h1>Criteria Management</h1>
    <a href="{{ route('criteria.create') }}" class="btn btn-primary" title="Create New Criteria">
        <lucide-icon name="plus"></lucide-icon> Create Criteria
    </a>
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif

@if($criterias->isNotEmpty())
    <x-bulk-delete resource="criteria" />
@endif
<table>
    <thead>
        <tr>
            <x-bulk-column resource="criteria" />
            <th>Name</th>
            <th>Weight or points</th>
            <th>Event</th>
            <th>Actions</th>
        </tr>
    </thead>
    <tbody>
        @forelse($criterias as $criteria)
        <tr>
            <x-bulk-column resource="criteria" :id="$criteria->id" :label="$criteria->name" :disabled="(bool) $criteria->event?->results_locked" />
            <td>{{ $criteria->name }}</td>
            <td>{{ $criteria->scaleLabel($criteria->event) }}</td>
            <td>{{ $criteria->event->name ?? 'N/A' }}</td>
            <td>
                <div class="actions" style="display: flex; gap: 0.5rem;">
                    <a href="{{ route('criteria.show', $criteria->id) }}" class="btn-icon btn-icon-view" title="View Criteria Details">
                        <lucide-icon name="eye"></lucide-icon>
                    </a>
                    <a href="{{ route('criteria.edit', $criteria->id) }}" class="btn-icon btn-icon-edit" title="Edit Criteria">
                        <lucide-icon name="square-pen"></lucide-icon>
                    </a>
                    <form action="{{ route('criteria.destroy', $criteria->id) }}" method="POST" style="display: inline;" id="deleteCriteriaForm{{ $criteria->id }}">
                        @csrf
                        @method('DELETE')
                        <button type="button" class="btn-icon btn-icon-delete" onclick="confirmForm(document.getElementById('deleteCriteriaForm{{ $criteria->id }}'), 'This criteria will be removed from all events.', {title: 'Delete Criteria?'})" title="Delete Criteria">
                            <lucide-icon name="trash-2"></lucide-icon>
                        </button>
                    </form>
                </div>
            </td>
        </tr>
        @empty
        <tr>
            <td colspan="{{ auth()->user()->isSuperAdmin() ? 5 : 4 }}" class="text-center">No criteria found.</td>
        </tr>
        @endforelse
    </tbody>
</table>


@endsection
