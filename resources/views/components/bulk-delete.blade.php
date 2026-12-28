@props(['resource', 'permanent' => false, 'eventId' => null, 'filterEventId' => null, 'paginated' => false])
@php
    $ownScores = $resource === 'scores' && !$permanent;
    $label = $resource === 'system-admins' ? 'admin accounts' : $resource;
    $action = $ownScores ? route('scores.bulk-destroy') : route($permanent ? 'trash.bulk-destroy' : 'bulk.destroy', $resource);
    $warning = $permanent
        ? 'These records and any dependent data will be permanently erased. This cannot be undone.'
        : match ($resource) {
            'criteria' => 'The selected criteria and their scores will be permanently deleted. This cannot be undone.',
            'system-admins' => 'These accounts will lose access. They cannot be restored from the Recycle Bin.',
            'events' => 'These events will move to the Recycle Bin. Their banner files will be removed.',
            'judges' => 'These judge accounts will move to the Recycle Bin. Their photo files will be removed.',
            default => 'The selected records will move to the Recycle Bin.',
        };
@endphp
@if(auth()->user()->isSuperAdmin() || $ownScores)
    <form id="bulk-{{ $resource }}" class="bulk-delete" method="POST" action="{{ $action }}"
          data-plural="{{ $label }}" data-singular="{{ Str::singular($label) }}"
          data-warning="{{ $warning }}" data-permanent="{{ $permanent ? '1' : '0' }}">
        @csrf
        @if($paginated)
            @php($eligible = \App\Services\BulkSelection::eligibleIds($resource, $permanent, $filterEventId))
            <input type="hidden" name="selection_version" value="{{ \App\Services\BulkSelection::version($eligible) }}"
                   data-total="{{ count($eligible) }}" data-user="{{ auth()->id() }}">
            <input type="hidden" name="selection_mode" value="individual">
            <input type="hidden" name="selection_ids" value="[]">
        @endif
        <input type="hidden" name="selected_count" value="0">
        @if($eventId)<input type="hidden" name="event_id" value="{{ $eventId }}">@endif
        @if($filterEventId)<input type="hidden" name="filter_event_id" value="{{ $filterEventId }}">@endif
        <label>
            <input type="checkbox" class="bulk-check" data-select-all>
            {{ $ownScores ? 'Select all saved scores' : ($paginated ? 'Select all across all pages' : 'Select all') }}
        </label>
        <span role="status" data-selected-count>0 selected</span>
        @if($permanent)
            <button type="submit" class="btn btn-sm" data-restore
                    formaction="{{ route('trash.bulk-restore', $resource) }}" disabled>
                <i class="fas fa-undo" aria-hidden="true"></i> Restore selected
            </button>
        @endif
        <button type="submit" class="btn btn-sm" name="_method" value="DELETE" disabled>
            <i class="fas fa-trash" aria-hidden="true"></i>
            {{ $permanent ? 'Permanently delete selected' : 'Delete selected' }}
        </button>
    </form>
@endif
