<?php

namespace App\Http\Requests;

class ListProjectsRequest extends ListRequest
{
    public function search(): ?string
    {
        return $this->validated('filter.search');
    }

    protected function sortableFields(): array
    {
        return ['name', 'key', 'created_at'];
    }

    protected function defaultSort(): string
    {
        return 'name';
    }

    protected function filterRules(): array
    {
        return [
            'filter.search' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }
}
