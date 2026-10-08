<?php

namespace App\Http\Resources;

use App\Models\Issue;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Expects the "project" relation to be set by the caller; strict mode
 * turns a forgotten relation into an exception instead of an N+1 query.
 *
 * @mixin Issue
 */
class IssueResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'key' => $this->project->key.'-'.$this->number,
            'number' => $this->number,
            'title' => $this->title,
            'description' => $this->description,
            'status' => $this->status->value,
            'priority' => $this->priority->label(),
            'due_date' => $this->due_date?->toDateString(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
            'links' => [
                'self' => route('projects.issues.show', [
                    'project' => $this->project->key,
                    'issue' => $this->number,
                ]),
            ],
        ];
    }
}
