<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Shared contract for collection endpoints:
 *
 *   ?filter[...]=...   endpoint-specific filters
 *   ?sort=-a,b         comma-separated fields, "-" prefix for descending
 *   ?per_page=1..100   page size
 *   ?page=N            page number
 *
 * Unknown sort fields and out-of-range page sizes are rejected with 422
 * rather than silently ignored, so client bugs surface immediately.
 */
abstract class ListRequest extends FormRequest
{
    public const DEFAULT_PER_PAGE = 15;

    public const MAX_PER_PAGE = 100;

    /**
     * Fields clients may sort by. Each must be a real column.
     *
     * @return list<string>
     */
    abstract protected function sortableFields(): array;

    abstract protected function defaultSort(): string;

    /**
     * @return array<string, mixed>
     */
    abstract protected function filterRules(): array;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'filter' => ['sometimes', 'array'],
            ...$this->filterRules(),
            'sort' => ['sometimes', 'string', $this->validateSortFields(...)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * @return list<array{0: string, 1: 'asc'|'desc'}>
     */
    public function sorts(): array
    {
        $sort = $this->validated('sort') ?? $this->defaultSort();

        return array_map(
            fn (string $field): array => str_starts_with($field, '-') ? [substr($field, 1), 'desc'] : [$field, 'asc'],
            explode(',', $sort),
        );
    }

    /**
     * @template TBuilder of Builder
     *
     * @param  TBuilder  $query
     * @return TBuilder
     */
    public function applySorting(Builder $query): Builder
    {
        $sorts = $this->sorts();

        foreach ($sorts as [$column, $direction]) {
            $query->orderBy($column, $direction);
        }

        // Tie-breaker: without a unique final sort key, rows sharing the same
        // value can appear on two pages or on none.
        return $query->orderBy($query->getModel()->getQualifiedKeyName(), $sorts[0][1]);
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? self::DEFAULT_PER_PAGE);
    }

    private function validateSortFields(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        foreach (explode(',', $value) as $field) {
            if (! in_array(ltrim($field, '-'), $this->sortableFields(), true)) {
                $fail('The sort parameter only accepts: '.implode(', ', $this->sortableFields()).'.');

                return;
            }
        }
    }
}
