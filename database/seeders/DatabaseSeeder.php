<?php

namespace Database\Seeders;

use App\Enums\IssuePriority;
use App\Enums\IssueStatus;
use App\Models\Issue;
use App\Models\Project;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Demo data for exploring the API locally.
     */
    public function run(): void
    {
        $projects = [
            Project::factory()->create(['key' => 'API', 'name' => 'Public API']),
            Project::factory()->create(['key' => 'WEB', 'name' => 'Customer Web App']),
        ];

        $randomPriority = fn (): array => ['priority' => fake()->randomElement(IssuePriority::cases())];

        foreach ($projects as $project) {
            Issue::factory()->for($project)->count(12)->state($randomPriority)->create();
            Issue::factory()->for($project)->count(5)->status(IssueStatus::InProgress)->state($randomPriority)->create();
            Issue::factory()->for($project)->count(4)->status(IssueStatus::Resolved)->state($randomPriority)->create();
            Issue::factory()->for($project)->count(6)->status(IssueStatus::Closed)->state($randomPriority)->create();
        }
    }
}
