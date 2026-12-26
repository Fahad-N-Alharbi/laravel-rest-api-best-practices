<?php

namespace Tests\Feature;

use App\Enums\IssueStatus;
use App\Models\Issue;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ProjectApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_project(): void
    {
        $response = $this->postJson('/api/v1/projects', [
            'key' => 'API',
            'name' => 'Public API',
            'description' => 'Customer-facing REST API.',
        ]);

        $response->assertCreated()
            ->assertHeader('Location', url('/api/v1/projects/API'))
            ->assertJsonPath('data.key', 'API')
            ->assertJsonPath('data.name', 'Public API')
            ->assertJsonPath('data.open_issues_count', 0)
            ->assertJsonPath('data.links.issues', url('/api/v1/projects/API/issues'))
            ->assertJsonMissingPath('data.id');

        $this->assertDatabaseHas('projects', ['key' => 'API', 'name' => 'Public API']);
    }

    public function test_create_returns_validation_errors_in_the_error_envelope(): void
    {
        $this->postJson('/api/v1/projects', ['key' => 'api-v2'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonPath('error.message', 'The given data was invalid.')
            ->assertJsonValidationErrors(['key', 'name'], 'error.details');
    }

    public function test_project_keys_are_unique(): void
    {
        Project::factory()->create(['key' => 'API']);

        $this->postJson('/api/v1/projects', ['key' => 'API', 'name' => 'Duplicate'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['key'], 'error.details');
    }

    public function test_it_lists_projects_with_compact_pagination(): void
    {
        Project::factory()->count(3)->create();

        $this->getJson('/api/v1/projects?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonStructure([
                'data' => ['*' => ['key', 'name', 'description', 'open_issues_count', 'created_at', 'updated_at', 'links']],
                'meta' => ['current_page', 'per_page', 'total', 'last_page'],
                'links' => ['first', 'last', 'prev', 'next'],
            ])
            ->assertJsonMissingPath('meta.links');
    }

    public function test_it_searches_and_sorts_projects(): void
    {
        Project::factory()->create(['key' => 'BIL', 'name' => 'Billing Service']);
        Project::factory()->create(['key' => 'SRC', 'name' => 'Search Indexer']);
        Project::factory()->create(['key' => 'BLD', 'name' => 'Build Pipeline Billing']);

        $this->getJson('/api/v1/projects?filter[search]=billing&sort=-name')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.key', 'BLD')
            ->assertJsonPath('data.1.key', 'BIL');
    }

    public function test_it_rejects_invalid_list_parameters(): void
    {
        $this->getJson('/api/v1/projects?per_page=500&sort=password')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page', 'sort'], 'error.details');
    }

    public function test_it_shows_a_project_by_key_counting_only_unresolved_issues(): void
    {
        $project = Project::factory()->create(['key' => 'API']);
        Issue::factory()->for($project)->status(IssueStatus::Open)->create();
        Issue::factory()->for($project)->status(IssueStatus::InProgress)->create();
        Issue::factory()->for($project)->status(IssueStatus::Resolved)->create();
        Issue::factory()->for($project)->status(IssueStatus::Closed)->create();

        $this->getJson('/api/v1/projects/API')
            ->assertOk()
            ->assertJsonPath('data.key', 'API')
            ->assertJsonPath('data.open_issues_count', 2);
    }

    public function test_missing_project_returns_a_generic_not_found_error(): void
    {
        $response = $this->getJson('/api/v1/projects/NOPE')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'not_found');

        // The framework's default message names the internal model class.
        $this->assertStringNotContainsString('App\\Models', $response->getContent());
    }

    public function test_it_updates_a_project(): void
    {
        Project::factory()->create(['key' => 'API', 'name' => 'Old name']);

        $this->patchJson('/api/v1/projects/API', ['name' => 'New name'])
            ->assertOk()
            ->assertJsonPath('data.name', 'New name');

        $this->assertDatabaseHas('projects', ['key' => 'API', 'name' => 'New name']);
    }

    public function test_the_project_key_is_immutable(): void
    {
        Project::factory()->create(['key' => 'API']);

        $this->patchJson('/api/v1/projects/API', ['key' => 'APX'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['key'], 'error.details');

        $this->assertDatabaseHas('projects', ['key' => 'API']);
    }

    public function test_an_empty_project_key_is_rejected_on_update(): void
    {
        Project::factory()->create(['key' => 'API']);

        foreach ([null, ''] as $key) {
            $this->patchJson('/api/v1/projects/API', ['key' => $key])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['key'], 'error.details');
        }
    }

    public function test_deleting_a_project_with_unresolved_issues_is_a_conflict(): void
    {
        $project = Project::factory()->create(['key' => 'API']);
        Issue::factory()->for($project)->status(IssueStatus::InProgress)->create();

        $this->deleteJson('/api/v1/projects/API')
            ->assertConflict()
            ->assertJsonPath('error.code', 'project_has_open_issues');

        $this->assertModelExists($project);
    }

    public function test_deleting_a_project_removes_its_finished_issues(): void
    {
        $project = Project::factory()->create(['key' => 'API']);
        Issue::factory()->for($project)->status(IssueStatus::Closed)->create();
        Issue::factory()->for($project)->status(IssueStatus::Resolved)->create();

        $this->deleteJson('/api/v1/projects/API')->assertNoContent();

        $this->assertModelMissing($project);
        $this->assertDatabaseCount('issues', 0);
    }
}
