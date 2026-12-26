<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

trait HasLikeSearch
{
    /**
     * Columns matched by the search scope. Never derived from user input.
     *
     * @return list<string>
     */
    abstract protected function searchableColumns(): array;

    /**
     * "Contains" search where % and _ typed by the client are matched
     * literally instead of acting as wildcards. "!" is used as the escape
     * character because backslash escaping differs between MySQL and SQLite.
     *
     * @param  Builder<$this>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        if ($term === null) {
            return;
        }

        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';

        $query->where(function (Builder $query) use ($pattern): void {
            $grammar = $query->getQuery()->getGrammar();

            foreach ($this->searchableColumns() as $column) {
                // @phpstan-ignore argument.type (the column comes from searchableColumns(), not from input)
                $query->orWhereRaw($grammar->wrap($column)." LIKE ? ESCAPE '!'", [$pattern]);
            }
        });
    }
}
