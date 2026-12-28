@extends('layouts.app')

@section('title', 'Edit Criteria - Admin')

@section('content')
@php($back = route('events.show', $criteria->event_id).'#criteria')
<div class="page-header">
    <h1>Edit Criteria</h1>
    <a href="{{ $back }}" class="btn">Back to Event</a>
</div>
<div class="card">
    <form method="POST" action="{{ route('criteria.update', $criteria) }}">
        @csrf
        @method('PUT')
        @include('admin.criteria.form')
        <div class="actions">
            <button type="submit" class="btn btn-primary">Update Criteria</button>
            <a href="{{ $back }}" class="btn btn-secondary">Cancel</a>
        </div>
    </form>
</div>
@endsection
