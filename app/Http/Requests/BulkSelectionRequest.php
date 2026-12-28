<?php

namespace App\Http\Requests;

use App\Services\BulkSelection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class BulkSelectionRequest extends FormRequest
{
    protected $errorBag = 'bulk';

    public function rules(): array
    {
        $scope = [
            'event_id' => ['nullable', 'integer', 'min:1'],
            'filter_event_id' => ['nullable', 'integer', 'min:1'],
        ];

        if ($this->has('selection_mode')) {
            return [
                'selection_mode' => ['required', 'in:all,individual'],
                'selection_version' => ['required', 'string', 'size:64'],
                'selection_ids' => ['required', 'json'],
                'selected_count' => ['required', 'integer', 'min:1'],
                'filter_event_id' => $scope['filter_event_id'],
                'event_id' => ['prohibited'],
                'ids' => ['prohibited'],
            ];
        }

        return $scope + [
            'ids' => ['required', 'array', 'list', 'min:1'],
            'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            // PHP can truncate long form posts at max_input_vars.
            'selected_count' => ['sometimes', 'integer', 'min:1', 'size:'.count($this->array('ids'))],
        ];
    }

    public function selectedIds(): array
    {
        $data = $this->validated();
        if (!isset($data['selection_mode'])) {
            return $data['ids'];
        }

        // The judge's score sheet and event-detail tables have no paginated selection.
        $resource = $this->route('resource');
        abort_unless($this->user()->isSuperAdmin() && $resource && $resource !== 'criteria', 403);
        $eligible = BulkSelection::eligibleIds(
            $resource, $this->routeIs('trash.*'), $data['filter_event_id'] ?? null
        );
        if (BulkSelection::version($eligible) !== $data['selection_version']) {
            throw ValidationException::withMessages([
                'ids' => 'The list changed before confirmation. Refresh and select the records again.',
            ])->errorBag('bulk');
        }

        // In all-pages mode only the unchecked exceptions travel with the form.
        $ids = json_decode($data['selection_ids']);
        if (!is_array($ids) || array_filter($ids, fn ($id) => !is_int($id))
            || count(array_intersect($eligible, $ids)) !== count($ids)) {
            throw ValidationException::withMessages(['ids' => 'Invalid selection. Select the records again.'])->errorBag('bulk');
        }

        $selected = $data['selection_mode'] === 'all' ? array_values(array_diff($eligible, $ids)) : $ids;
        if (count($selected) !== (int) $data['selected_count']) {
            throw ValidationException::withMessages(['ids' => 'The selection count changed. Select the records again.'])->errorBag('bulk');
        }

        return $selected;
    }

    public function messages(): array
    {
        return ['selected_count.size' => 'The selection was incomplete. Select fewer items and try again.'];
    }
}
