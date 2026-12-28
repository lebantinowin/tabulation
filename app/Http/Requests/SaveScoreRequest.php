<?php

namespace App\Http\Requests;

use App\Models\Criteria;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveScoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isJudge() && $this->user()->event_id !== null;
    }

    public function rules(): array
    {
        $eventId = $this->user()->event_id;
        $criteriaId = $this->input('criteria_id');
        $criteria = is_scalar($criteriaId)
            ? Criteria::where('event_id', $eventId)->find($criteriaId)
            : null;

        return [
            'contestant_id' => [
                'required', 'integer',
                Rule::exists('contestants', 'id')->where('event_id', $eventId)->whereNull('deleted_at'),
            ],
            'criteria_id' => [
                'required', 'integer', Rule::exists('criteria', 'id')->where('event_id', $eventId),
            ],
            'score' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:'.min($criteria?->max_points ?? 100, 99999999.99)],
            'score_revision' => ['sometimes', 'integer', 'min:0'],
            'remarks' => ['nullable', 'string'],
        ];
    }
}
