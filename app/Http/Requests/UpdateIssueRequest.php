<?php

namespace App\Http\Requests;

use App\Enums\IssuePriority;
use App\Enums\IssueStatus;
use App\Http\Requests\Concerns\MapsIssueAttributes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateIssueRequest extends FormRequest
{
    use MapsIssueAttributes;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'priority' => ['sometimes', 'string', Rule::in(IssuePriority::labels())],
            // No "after_or_equal:today" here: an existing issue may legitimately be overdue.
            'due_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'status' => ['sometimes', 'string', Rule::enum(IssueStatus::class)],
        ];
    }

    public function targetStatus(): ?IssueStatus
    {
        $status = $this->validated('status');

        return $status === null ? null : IssueStatus::from($status);
    }
}
