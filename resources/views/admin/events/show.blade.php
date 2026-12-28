@extends('layouts.app')

@section('title', 'View Event - Admin')

@section('content')
@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif
@if($errors->any())
    <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
@endif
<livewire:event-progress :event-id="$event->id" />
<script id="instant-tab-injector">
(function() {
    const savedTab = localStorage.getItem('active_event_tab_' + '{{ $event->id }}');
    if (savedTab && savedTab !== 'criteria') {
        const style = document.createElement('style');
        style.id = 'instant-tab-style';
        style.innerHTML = 
            '#tab-criteria { display: none !important; } ' +
            '#tab-' + savedTab + ' { display: block !important; } ' +
            '.tab-btn[onclick*="\'criteria\'"] { color: var(--color-muted) !important; border-bottom-color: transparent !important; } ' +
            '.tab-btn[onclick*="\'' + savedTab + '\'"] { color: var(--color-primary) !important; border-bottom-color: var(--color-primary) !important; }';
        document.head.appendChild(style);
    }
})();
</script>
<div class="page-header">
    <h1>Event Details</h1>
    <a href="{{ route('events.index') }}" class="btn" title="Back to Events List">
        <lucide-icon name="arrow-left"></lucide-icon> Back
    </a>
</div>

@if($event->banner)
<div class="event-banner" style="margin-bottom: 1.5rem; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);">
    @php
    $bannerPath = $event->banner;
    $fullBannerPath = '';
    $bannerFound = false;
    
    $possibleBannerPaths = [];
    
    if ($bannerPath) {
        if (str_contains($bannerPath, 'storage/')) {
            $possibleBannerPaths[] = $bannerPath;
        }
        elseif (str_contains($bannerPath, 'banners/')) {
            $possibleBannerPaths[] = 'storage/' . $bannerPath;
            $possibleBannerPaths[] = $bannerPath;
        }
        else {
            $possibleBannerPaths[] = 'storage/banners/' . $bannerPath;
            $possibleBannerPaths[] = 'storage/' . $bannerPath;
            $possibleBannerPaths[] = 'banners/' . $bannerPath;
            $possibleBannerPaths[] = $bannerPath;
        }
    }
    
    foreach ($possibleBannerPaths as $path) {
        if (file_exists(public_path($path))) {
            $fullBannerPath = $path;
            $bannerFound = true;
            break;
        }
    }
    @endphp
    @if($bannerFound && $fullBannerPath)
    <img src="{{ asset($fullBannerPath) }}" alt="{{ $event->name }}" style="width: 100%; height: 350px; object-fit: cover;">
    @endif
</div>
@endif

<div class="card">
    <h2>{{ $event->name }}</h2>
    
    <div class="form-group">
        <label>Date:</label>
        <p>{{ $event->date }}</p>
    </div>
    
    <div class="form-group">
        <label>Description:</label>
        <p>{{ $event->description }}</p>
    </div>
    
    <div class="form-group">
        <label>Status:</label>
        @php
            $statusBadge = '';
            $statusLabel = '';
            if($event->status == 'upcoming') {
                $statusBadge = 'badge-info';
                $statusLabel = 'Upcoming';
            } elseif($event->status == 'ongoing') {
                $statusBadge = 'badge-success';
                $statusLabel = 'Ongoing';
            } else {
                $statusBadge = 'badge-secondary';
                $statusLabel = 'Completed';
            }
        @endphp
        <span class="badge {{ $statusBadge }}">
            {{ $statusLabel }}
        </span>
    </div>
    
    <div class="actions" style="margin-top: 1.5rem; display: flex; gap: 0.5rem; align-items: center;">
        <a href="{{ route('events.part2', $event->id) }}" class="btn" style="background: #2c3e50; color: white;" title="Create Part 2 or Advance Round">
            <lucide-icon name="fast-forward"></lucide-icon> Advance Round (Part 2)
        </a>
        @if(auth()->user()->isSuperAdmin())
        <a href="{{ route('events.edit', $event->id) }}" class="btn-icon btn-icon-edit" title="Edit Event">
            <lucide-icon name="square-pen"></lucide-icon>
        </a>
        <x-event-delete :event="$event" />
        @endif
    </div>
</div>

<!-- Part 2 / Child Events Section -->
@php
    $childEvents = \App\Models\Event::where('parent_id', $event->id)->get();
@endphp
@if($childEvents->count() > 0)
<div class="card" style="margin-bottom: 1.5rem;">
    <h3 style="margin-bottom: 1rem;"><lucide-icon name="git-branch"></lucide-icon> Part 2 / Advancement Rounds</h3>
    <table style="margin: 0;">
        <thead>
            <tr>
                <th>Event Name</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            @foreach($childEvents as $child)
            <tr>
                <td>{{ $child->name }}</td>
                <td>
                    @php
                        $cBadge = $child->status == 'upcoming' ? 'badge-info' : ($child->status == 'ongoing' ? 'badge-success' : 'badge-secondary');
                    @endphp
                    <span class="badge {{ $cBadge }}">{{ ucfirst($child->status) }}</span>
                </td>
                <td>
                    <div class="actions">
                        <a href="{{ route('events.show', $child->id) }}" class="btn-icon btn-icon-view" style="background: #040D12;" title="Manage Part 2">
                            <lucide-icon name="eye"></lucide-icon>
                        </a>
                        @if(auth()->user()->isSuperAdmin())
                        <a href="{{ route('events.edit', $child->id) }}" class="btn-icon btn-icon-edit" title="Edit Part 2">
                            <lucide-icon name="square-pen"></lucide-icon>
                        </a>
                        @endif
                    </div>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endif

<!-- Tabs Navigation -->
<div class="event-tabs" style="margin-bottom: 1.5rem; display: flex; border-bottom: 2px solid var(--color-border); gap: 1rem;">
    <button class="tab-btn active" onclick="switchTab('criteria', this)">Criteria</button>
    <button class="tab-btn" onclick="switchTab('judges', this)">Judges</button>
    <button class="tab-btn" onclick="switchTab('contestants', this)">Contestants</button>
</div>

<!-- Judges Section -->
<div id="tab-judges" class="tab-pane" style="display: none;">
<div class="card">
    <div class="page-header" style="margin-bottom: 1rem; padding-bottom: 0.5rem; border-bottom: none;">
        <h2><lucide-icon name="gavel"></lucide-icon> Judges</h2>
        @if(auth()->user()->isSuperAdmin())
        <a href="{{ route('judges.create') }}?event_id={{ $event->id }}" class="btn-icon" style="background: #D4A574;" title="Add Judge">
            <lucide-icon name="plus"></lucide-icon>
        </a>
        @endif
    </div>
    
    @php
    $assignedJudges = \App\Models\User::where('role', 'judge')
        ->where(function($query) use ($event) {
            $query->where('event_id', $event->id)
                  ->orWhere(function($subQuery) use ($event) {
                      // Include judges moved to Part 2 (child events)
                      $childEventIds = \App\Models\Event::where('parent_id', $event->id)->pluck('id')->toArray();
                      $subQuery->whereIn('event_id', $childEventIds);
                  })
                  ->orWhereHas('scores', function($scoreQuery) use ($event) {
                      $scoreQuery->whereHas('contestant', function($cQuery) use ($event) {
                          $cQuery->where('event_id', $event->id);
                      });
                  });
        })->get();
    @endphp
    
    @if($assignedJudges && $assignedJudges->count() > 0)
    <x-bulk-delete resource="judges" :event-id="$event->id" />
    <table>
        <thead>
            <tr>
                <x-bulk-column resource="judges" />
                <th>Image</th>
                <th>Name</th>
                <th style="text-align: center;">Judge #</th>
                <th>Email</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            @foreach($assignedJudges as $judge)
            <tr>
                <x-bulk-column resource="judges" :id="$judge->id" :label="$judge->name" :disabled="$event->results_locked || $judge->event_id != $event->id" />
                <td>
                    @if($judge->image)
                        @php
                        $jp = $judge->image;
                        $fp = ''; $jf = false;
                        $pps = [];
                        if ($jp) {
                            if (str_contains($jp, 'storage/')) { $pps[] = $jp; }
                            elseif (str_contains($jp, 'judges/')) { $pps[] = 'storage/'.$jp; $pps[] = $jp; }
                            else { $pps[] = 'storage/judges/'.$jp; $pps[] = 'storage/'.$jp; $pps[] = 'judges/'.$jp; $pps[] = $jp; }
                        }
                        foreach ($pps as $p) { if (file_exists(public_path($p))) { $fp = $p; $jf = true; break; } }
                        @endphp
                        @if($jf && $fp)
                        <img src="{{ asset($fp) }}" alt="{{ $judge->name }}" class="profile-image-sm">
                        @else
                        <div class="user-avatar">{{ strtoupper(substr($judge->name,0,1)) }}</div>
                        @endif
                    @else
                    <div class="user-avatar">{{ strtoupper(substr($judge->name,0,1)) }}</div>
                    @endif
                </td>
                <td>
                    {{ $judge->name }}
                    @if($judge->judge_number)
                        <br><small style="color: var(--color-muted);">Judge {{ $judge->judge_number }}</small>
                    @endif
                </td>
                <td style="text-align: center;">
                    @if($judge->judge_number)
                        <span class="badge badge-info" style="background: var(--color-btn); color: #fff;">J{{ $judge->judge_number }}</span>
                    @else
                        <span style="color: #ccc;">—</span>
                    @endif
                </td>
                <td>{{ $judge->email ?? 'N/A' }}</td>
                <td>
                    @if($judge->event_id != $event->id)
                    <span class="badge badge-secondary">Historical (Moved)</span>
                    @elseif($judge->agreement_accepted)
                    <span class="badge badge-success">Active</span>
                    @else
                    <span class="badge badge-warning">Pending</span>
                    @endif
                </td>
                <td>
                    <div class="actions">
                        @if($judge->event_id == $event->id && auth()->user()->isSuperAdmin())
                        <form action="{{ route('judges.toggleActive', $judge->id) }}" method="POST" style="display: inline;" id="toggleJudgeForm{{ $judge->id }}">
                            @csrf
                            <button type="button"
                                class="btn-icon {{ $judge->is_active ? 'btn-icon-delete' : 'btn-icon-view' }}"
                                onclick="confirmForm(document.getElementById('toggleJudgeForm{{ $judge->id }}'), 'Are you sure you want to {{ $judge->is_active ? 'deactivate' : 'activate' }} this judge?', {title: '{{ $judge->is_active ? 'Deactivate' : 'Activate' }} Judge?', danger: '{{ $judge->is_active ? 'high' : 'medium' }}'})"
                                title="{{ $judge->is_active ? 'Deactivate' : 'Activate' }} Judge">
                                <lucide-icon name="{{ $judge->is_active ? 'ban' : 'check' }}"></lucide-icon>
                            </button>
                        </form>
                        @endif
                        <a href="{{ route('judges.show', $judge->id) }}" class="btn-icon btn-icon-view" title="View Judge Details" style="background: #040D12;">
                            <lucide-icon name="eye"></lucide-icon>
                        </a>
                        @if(auth()->user()->isSuperAdmin() || auth()->user()->role === 'admin')
                        <a href="{{ route('judges.exportPdf', $judge->id) }}" class="btn-icon" target="_blank" title="Print Credentials" style="background-color: var(--color-success); color: white;">
                            <lucide-icon name="printer"></lucide-icon>
                        </a>
                        @endif
                        @if($judge->event_id == $event->id && auth()->user()->isSuperAdmin())
                        <a href="{{ route('judges.edit', $judge->id) }}" class="btn-icon btn-icon-edit" title="Edit Judge">
                            <lucide-icon name="square-pen"></lucide-icon>
                        </a>
                        <form action="{{ route('judges.destroy', $judge->id) }}" method="POST" style="display: inline;" id="deleteJudgeForm{{ $judge->id }}">
                            @csrf
                            @method('DELETE')
                            <button type="button" class="btn-icon btn-icon-delete" onclick="confirmForm(document.getElementById('deleteJudgeForm{{ $judge->id }}'), 'This judge will be removed from the event.', {title: 'Delete Judge?'})" title="Delete Judge">
                                <lucide-icon name="trash-2"></lucide-icon>
                            </button>
                        </form>
                        @endif
                    </div>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @else
    <p style="color: var(--color-muted);">No judges added yet. <a href="{{ route('judges.create', ['event_id' => $event->id]) }}">Add a judge</a></p>
    @endif
</div>
</div>

<!-- Criteria Section -->
@php
    $criteriaLocked = $event->criteriaAreLocked();
    $totalPoints = $event->maximumScore();
@endphp
<div id="tab-criteria" class="tab-pane active" style="display: block;">
<div class="card">
    <div class="progress-heading">
        <div class="scoring-heading">
            <h2><lucide-icon name="list"></lucide-icon> Criteria</h2>
            @if($event->criteria->isNotEmpty())
                <span class="criteria-total">
                    @if($event->usesPoints())
                        <strong>{{ $totalPoints }}</strong> {{ $totalPoints === 1 ? 'point' : 'points' }} total
                    @else
                        <strong>{{ $event->criteria->sum('weight') }}%</strong> total weight
                    @endif
                </span>
            @endif
        </div>
        @if(auth()->user()->isSuperAdmin() && !$criteriaLocked)
        <a href="{{ route('criteria.create') }}?event_id={{ $event->id }}" class="btn-icon" style="background: #D4A574;" title="Add Criteria">
            <lucide-icon name="plus"></lucide-icon>
        </a>
        @endif
    </div>
    
    @if($event->criteria->isNotEmpty())
    @if($event->scoring_preset && $criteriaLocked)
        <p class="text-muted">Criteria are locked because a judge has finalized their scores.</p>
    @endif
    <x-bulk-delete resource="criteria" :event-id="$event->id" />
    <table>
        <thead>
            <tr>
                <x-bulk-column resource="criteria" />
                <th>Name</th>
                <th>Max Points</th>
                @unless($event->usesPoints())<th>Weight</th>@endunless
                <th>Description</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            @foreach($event->criteria as $criteria)
            <tr>
                <x-bulk-column resource="criteria" :id="$criteria->id" :label="$criteria->name" :disabled="$criteriaLocked" />
                <td>{{ $criteria->name }}</td>
                <td>{{ $criteria->max_points }}</td>
                @unless($event->usesPoints())<td>{{ $criteria->weight }}%</td>@endunless
                <td>{{ $criteria->description ?? 'N/A' }}</td>
                <td>
                    <div class="actions">
                        @if(auth()->user()->isSuperAdmin() && !$criteriaLocked)
                        <a href="{{ route('criteria.edit', $criteria->id) }}" class="btn-icon btn-icon-edit" title="Edit">
                            <lucide-icon name="square-pen"></lucide-icon>
                        </a>
                            <form action="{{ route('criteria.destroy', $criteria->id) }}" method="POST" style="display: inline;" id="delCriteriaShow{{ $criteria->id }}">
                            @csrf
                            @method('DELETE')
                            <button type="button" class="btn-icon btn-icon-delete" onclick="confirmForm(document.getElementById('delCriteriaShow{{ $criteria->id }}'), 'This criteria will be removed from the event.', {title: 'Delete Criteria?'})" title="Delete">
                                <lucide-icon name="trash-2"></lucide-icon>
                            </button>
                        </form>
                        @endif
                    </div>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @else
    <p style="color: var(--color-muted);">No criteria defined for this event.</p>
    @endif
</div>
</div>

<!-- Contestants Section -->
<div id="tab-contestants" class="tab-pane" style="display: none;">
<div class="card">
    <div class="page-header" style="margin-bottom: 1rem; padding-bottom: 0.5rem; border-bottom: none;">
        <h2><lucide-icon name="users"></lucide-icon> Contestants</h2>
        @if(auth()->user()->isSuperAdmin())
        <a href="{{ route('contestants.create') }}?event_id={{ $event->id }}" class="btn-icon" style="background: #D4A574;" title="Add Contestant">
            <lucide-icon name="user-plus"></lucide-icon>
        </a>
        @endif
    </div>
    
    @php
    $contestants = $event->contestants;
    @endphp
    
    @if($contestants && $contestants->count() > 0)
    <x-bulk-delete resource="contestants" :event-id="$event->id" />
    <table>
        <thead>
            <tr>
                <x-bulk-column resource="contestants" />
                <th>Photo</th>
                <th>Name</th>
                <th>Number</th>
                <th>Actions</th>
                @if(auth()->user()->isSuperAdmin())
                <th style="text-align: center;">Performing</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach($contestants as $contestant)
            <tr>
                <x-bulk-column resource="contestants" :id="$contestant->id" :label="$contestant->name" :disabled="$event->results_locked" />
                <td>
                    @php
                    $imagePath = $contestant->image;
                    $fullPath = '';
                    $imageFound = false;
                    
                    $possiblePaths = [];
                    if ($imagePath) {
                        if (str_contains($imagePath, 'storage/')) {
                            $possiblePaths[] = $imagePath;
                        } elseif (str_contains($imagePath, 'contestants/')) {
                            $possiblePaths[] = 'storage/' . $imagePath;
                            $possiblePaths[] = $imagePath;
                        } else {
                            $possiblePaths[] = 'storage/contestants/' . $imagePath;
                            $possiblePaths[] = 'storage/' . $imagePath;
                            $possiblePaths[] = 'contestants/' . $imagePath;
                            $possiblePaths[] = $imagePath;
                        }
                    }
                    
                    foreach ($possiblePaths as $path) {
                        if (file_exists(public_path($path))) {
                            $fullPath = $path;
                            $imageFound = true;
                            break;
                        }
                    }
                    @endphp
                    
                    @if($imageFound && $fullPath)
                        <img src="{{ asset($fullPath) }}" alt="{{ $contestant->name }}" class="profile-image-sm">
                    @else
                        <div class="user-avatar" style="width: 40px; height: 40px; font-size: 1rem;">
                            {{ strtoupper(substr($contestant->name, 0, 1)) }}
                        </div>
                    @endif
                </td>
                <td>{{ $contestant->name }}</td>
                <td>{{ $contestant->number }}</td>
                <td>
                    <div class="actions">
                        <a href="{{ route('contestants.show', $contestant->id) }}" class="btn-icon btn-icon-view" style="background: #040D12;" title="View">
                            <lucide-icon name="eye"></lucide-icon>
                        </a>
                        @if(auth()->user()->isSuperAdmin())
                        <a href="{{ route('contestants.edit', $contestant->id) }}" class="btn-icon btn-icon-edit" title="Edit">
                            <lucide-icon name="square-pen"></lucide-icon>
                        </a>
                        <form action="{{ route('contestants.destroy', $contestant->id) }}" method="POST" style="display: inline;" id="deleteContestantForm{{ $contestant->id }}">
                            @csrf
                            @method('DELETE')
                            <button type="button" class="btn-icon btn-icon-delete" onclick="confirmForm(document.getElementById('deleteContestantForm{{ $contestant->id }}'), 'This contestant will be removed from the event.', {title: 'Delete Contestant?'})" title="Delete">
                                <lucide-icon name="trash-2"></lucide-icon>
                            </button>
                        </form>
                        @endif
                    </div>
                </td>
                @if(auth()->user()->isSuperAdmin())
                <td style="text-align: center; vertical-align: middle;">
                    <button type="button"
                        style="background: {{ $event->current_contestant_id == $contestant->id ? '#22c55e' : '#64748b' }}; color: white; display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; border-radius: 8px; border: none; cursor: pointer; transition: background 0.2s;"
                        title="{{ $event->current_contestant_id == $contestant->id ? 'Currently Performing' : 'Set as Performing' }}"
                        onclick="setPerformingEvent({{ $contestant->id }}, {{ $event->current_contestant_id == $contestant->id ? 'true' : 'false' }})">
                        <lucide-icon name="mic"></lucide-icon>
                    </button>
                </td>
                @endif
            </tr>
            @endforeach
        </tbody>
    </table>
    @else
    <p style="color: var(--color-muted);">No contestants added to this event yet.</p>
    @endif
</div>
</div>

<script>
function switchTab(tabId, btn) {
    // Hide all tab panes
    document.querySelectorAll('.tab-pane').forEach(el => el.style.display = 'none');
    
    // Remove active class from all buttons
    document.querySelectorAll('.tab-btn').forEach(el => el.classList.remove('active'));
    
    // Show target tab pane
    const pane = document.getElementById('tab-' + tabId);
    if (pane) {
        pane.style.display = 'block';
    }
    
    // Add active class to clicked button
    if (btn) {
        btn.classList.add('active');
    } else {
        const targetBtn = document.querySelector(`.tab-btn[onclick*="'${tabId}'"]`);
        if (targetBtn) {
            targetBtn.classList.add('active');
        }
    }

    // Persist active tab in localStorage
    localStorage.setItem('active_event_tab_' + '{{ $event->id }}', tabId);
}

// Clean up the dynamic instant-tab stylesheet once DOM is ready so standard transitions work
document.addEventListener('DOMContentLoaded', () => {
    const savedTab = localStorage.getItem('active_event_tab_' + '{{ $event->id }}') || 'criteria';
    
    // Remove the injected temporary stylesheet to lift "!important" style locks
    const injectedStyle = document.getElementById('instant-tab-style');
    if (injectedStyle) {
        injectedStyle.remove();
    }
    
    // Trigger standard tab initialization to apply regular class states
    const targetBtn = document.querySelector(`.tab-btn[onclick*="'${savedTab}'"]`);
    if (targetBtn) {
        switchTab(savedTab, targetBtn);
    }
});

@if(auth()->user()->isSuperAdmin())
function setPerformingEvent(contestantId, isActive) {
    const payload = isActive ? null : contestantId;
    fetch(`{{ route('events.setPerforming', $event->id) }}`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': '{{ csrf_token() }}'
        },
        body: JSON.stringify({ contestant_id: payload })
    }).then(res => res.json()).then(data => {
        if (data.success) {
            window.location.reload();
        }
    }).catch(err => console.error('Error setting performing contestant:', err));
}
@endif
</script>

<style>
.tab-btn {
    background: none;
    border: none;
    padding: 0.75rem 1.5rem;
    font-size: 1.1rem;
    font-weight: 600;
    color: var(--color-muted);
    cursor: pointer;
    border-bottom: 3px solid transparent;
    margin-bottom: -2px;
    transition: all 0.3s ease;
}

.tab-btn:hover {
    color: var(--color-text);
}

.tab-btn.active {
    color: var(--color-primary);
    border-bottom-color: var(--color-primary);
}
.btn-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    border-radius: 6px;
    text-decoration: none;
    transition: all 0.3s ease;
    border: none;
    cursor: pointer;
    color: white;
}

.btn-icon-edit {
    background: #D4A574;
}

.btn-icon-edit:hover {
    background: #b8956a;
}

.btn-icon-delete {
    background: #8B4513;
}

.btn-icon-delete:hover {
    background: #6B3410;
}
</style>
@endsection
