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
 * Unknown filters, unknown sort fields and out-of-range pages are rejected
 * with 422 rather than silently ignored, so client bugs surface immediately.
 */
abstract class ListRequest extends FormRequest
{
    public const DEFAULT_PER_PAGE = 15;

    public const MAX_PER_PAGE = 100;

    // Deep offsets scan every skipped row, and a page near PHP_INT_MAX overflows the offset.
    public const MAX_PAGE = 10_000;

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
            'filter' => ['sometimes', 'array:'.implode(',', $this->filterNames())],
            ...$this->filterRules(),
            'sort' => ['sometimes', 'string', $this->validateSortFields(...)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
            'page' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_PAGE],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'filter.array' => 'The filter parameter only accepts: '.implode(', ', $this->filterNames()).'.',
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

    /**
     * @return list<string>
     */
    private function filterNames(): array
    {
        $names = array_map(fn (string $rule): string => explode('.', $rule)[1], array_keys($this->filterRules()));

        return array_values(array_unique($names));
    }

    private function validateSortFields(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        foreach (explode(',', $value) as $field) {
            if (! in_array(preg_replace('/^-/', '', $field), $this->sortableFields(), true)) {
                $fail('The sort parameter only accepts: '.implode(', ', $this->sortableFields()).'.');

                return;
            }
        }
    }
}
