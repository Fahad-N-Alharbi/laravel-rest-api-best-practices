<?php

namespace App\Http\Requests;

use App\Enums\IssuePriority;
use App\Http\Requests\Concerns\MapsIssueAttributes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreIssueRequest extends FormRequest
{
    use MapsIssueAttributes;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'priority' => ['sometimes', 'string', Rule::in(IssuePriority::labels())],
            'due_date' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            // New issues always start "open"; status moves through PATCH transitions.
            'status' => ['missing'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.missing' => 'New issues always start as open. Change the status with PATCH.',
        ];
    }
}
