@props(['resource', 'id' => null, 'label' => null, 'disabled' => false])
@if(auth()->user()->isSuperAdmin())
    @if($id === null)
        <th class="bulk-column" scope="col" aria-label="Select"></th>
    @else
        <td class="bulk-column">
            <input class="bulk-check" type="checkbox" form="bulk-{{ $resource }}" name="ids[]" value="{{ $id }}"
                   aria-label="Select {{ $label }}" @disabled($disabled)
                   @if($disabled) title="This record cannot be selected here" @endif>
        </td>
    @endif
@endif
