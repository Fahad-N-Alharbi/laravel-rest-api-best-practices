<?php

namespace App\Http\Requests\Concerns;

use App\Enums\IssuePriority;

trait MapsIssueAttributes
{
    /**
     * Validated, fillable issue attributes with API labels mapped to stored values.
     * "status" is excluded: it changes only through Issue::transitionTo().
     *
     * @return array<string, mixed>
     */
    public function issueAttributes(): array
    {
        $attributes = $this->safe()->except('status');

        if (isset($attributes['priority'])) {
            $attributes['priority'] = IssuePriority::fromLabel($attributes['priority']);
        }

        return $attributes;
    }
}
