@extends('layouts.app')

@section('title', 'View Criteria - Admin')

@section('content')
<div class="page-header">
    <h1>Criteria Details</h1>
    <a href="{{ route('criteria.index') }}" class="btn" title="Back to Criteria List">
        <lucide-icon name="arrow-left"></lucide-icon> Back
    </a>
</div>

<div class="card">
    <h2>{{ $criteria->name }}</h2>
    
    <div class="form-group">
        <label>Event:</label>
        <p>{{ $criteria->event->name ?? 'N/A' }}</p>
    </div>
    
    <div class="form-group">
        <label>Maximum points</label>
        <p>{{ $criteria->max_points }}</p>
        @unless($criteria->event->usesPoints())
            <label>Weight</label>
            <p>{{ $criteria->weight }}%</p>
        @endunless
    </div>
    
    <div class="form-group">
        <label>Description:</label>
        <p>{{ $criteria->description }}</p>
    </div>
    
    <div class="actions" style="margin-top: 1.5rem; display: flex; gap: 0.5rem;">
        <a href="{{ route('criteria.edit', $criteria->id) }}" class="btn btn-secondary" title="Edit Criteria">
            <lucide-icon name="square-pen"></lucide-icon> Edit
        </a>
        <form action="{{ route('criteria.destroy', $criteria->id) }}" method="POST" style="display: inline;" id="deleteCriteriaShowForm">
            @csrf
            @method('DELETE')
            <button type="button" class="btn btn-danger" onclick="confirmForm(document.getElementById('deleteCriteriaShowForm'), 'This criteria will be permanently removed from its event.', {title: 'Delete Criteria?'})" title="Delete Criteria">
                <lucide-icon name="trash-2"></lucide-icon> Delete
            </button>
        </form>
    </div>
</div>


@endsection
