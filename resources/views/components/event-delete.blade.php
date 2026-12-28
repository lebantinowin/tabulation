@props(['event'])

<form action="{{ route('events.destroy', $event) }}" method="POST" style="display: inline;" id="deleteEventForm{{ $event->id }}">
    @csrf
    @method('DELETE')
    <button type="button" class="btn-icon btn-icon-delete" title="Delete Event"
            onclick="confirmForm(this.form, 'Move this event to the Recycle Bin?', {title: 'Delete Event?'})">
        <lucide-icon name="trash-2"></lucide-icon>
    </button>
</form>
