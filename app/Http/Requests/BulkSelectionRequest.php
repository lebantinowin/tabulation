<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BulkSelectionRequest extends FormRequest
{
    protected $errorBag = 'bulk';

    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'list', 'min:1'],
            'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            // PHP can truncate long form posts at max_input_vars.
            'selected_count' => ['sometimes', 'integer', 'min:1', 'size:'.count($this->array('ids'))],
            'event_id' => ['nullable', 'integer', 'min:1'],
            'filter_event_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return ['selected_count.size' => 'The selection was incomplete. Select fewer items and try again.'];
    }
}
