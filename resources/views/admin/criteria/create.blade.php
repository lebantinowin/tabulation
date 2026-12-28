@extends('layouts.app')

@section('title', 'Create Criteria - Admin')

@section('content')
@php($back = $selectedEventId ? route('events.show', $selectedEventId).'#criteria' : route('criteria.index'))
<div class="page-header">
    <h1>Create New Criteria</h1>
    <a href="{{ $back }}" class="btn">Back</a>
</div>
<div class="card">
    <form method="POST" action="{{ route('criteria.store') }}" id="criteriaForm">
        @csrf
        @include('admin.criteria.form')
        <div class="actions">
            <button type="submit" class="btn btn-primary">Create Criteria</button>
            <a href="{{ $back }}" class="btn btn-secondary">Cancel</a>
        </div>
    </form>
</div>
@endsection
