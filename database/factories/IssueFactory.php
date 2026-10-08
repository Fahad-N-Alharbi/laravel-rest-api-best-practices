<?php

namespace Database\Factories;

use App\Enums\IssuePriority;
use App\Enums\IssueStatus;
use App\Models\Issue;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Issue numbers are assigned by the model's "creating" hook, exactly as
 * they are for API requests, so factories never pick numbers themselves.
 *
 * @extends Factory<Issue>
 */
class IssueFactory extends Factory
{
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'title' => fake()->sentence(6),
            'description' => fake()->paragraph(),
            'status' => IssueStatus::Open,
            'priority' => IssuePriority::Medium,
            'due_date' => null,
        ];
    }

    public function status(IssueStatus $status): static
    {
        return $this->state(fn (): array => [
            'status' => $status,
            'closed_at' => $status === IssueStatus::Closed ? now() : null,
        ]);
    }

    public function priority(IssuePriority $priority): static
    {
        return $this->state(fn (): array => ['priority' => $priority]);
    }
}
