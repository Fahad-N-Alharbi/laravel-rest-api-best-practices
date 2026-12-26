<?php

namespace App\Http\Requests;

use App\Enums\IssuePriority;
use App\Enums\IssueStatus;
use Illuminate\Validation\Rule;

class ListIssuesRequest extends ListRequest
{
    private const LIST_FILTERS = ['status', 'priority'];

    /**
     * @return list<string>
     */
    public function statuses(): array
    {
        return $this->validated('filter.status') ?? [];
    }

    /**
     * Priority labels converted to their stored integer values.
     *
     * @return list<int>
     */
    public function priorities(): array
    {
        return array_values(array_map(
            fn (string $label): int => IssuePriority::fromLabel($label)->value,
            $this->validated('filter.priority') ?? [],
        ));
    }

    public function search(): ?string
    {
        return $this->validated('filter.search');
    }

    public function dueBefore(): ?string
    {
        return $this->validated('filter.due_before');
    }

    /**
     * Accept "filter[status]=open,in_progress" and validate each value.
     */
    protected function prepareForValidation(): void
    {
        $filter = $this->input('filter');

        if (! is_array($filter)) {
            return;
        }

        foreach (self::LIST_FILTERS as $key) {
            if (isset($filter[$key]) && is_string($filter[$key])) {
                $filter[$key] = array_values(array_filter(
                    array_map('trim', explode(',', $filter[$key])),
                    fn (string $value): bool => $value !== '',
                ));
            }
        }

        $this->merge(['filter' => $filter]);
    }

    protected function sortableFields(): array
    {
        return ['number', 'priority', 'due_date', 'created_at', 'updated_at'];
    }

    protected function defaultSort(): string
    {
        return '-created_at';
    }

    protected function filterRules(): array
    {
        return [
            'filter.status' => ['sometimes', 'nullable', 'array', 'min:1'],
            'filter.status.*' => ['string', Rule::enum(IssueStatus::class)],
            'filter.priority' => ['sometimes', 'nullable', 'array', 'min:1'],
            'filter.priority.*' => ['string', Rule::in(IssuePriority::labels())],
            'filter.search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'filter.due_before' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];
    }
}
