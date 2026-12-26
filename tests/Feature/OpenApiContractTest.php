<?php

namespace Tests\Feature;

use App\Enums\IssueStatus;
use App\Models\Issue;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use League\OpenAPIValidation\PSR7\OperationAddress;
use League\OpenAPIValidation\PSR7\ResponseValidator;
use League\OpenAPIValidation\PSR7\ValidatorBuilder;
use Nyholm\Psr7\Factory\Psr17Factory;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Tests\TestCase;

/**
 * Checks response bodies and the list of routes against docs/openapi.yaml.
 * Request parameters and bodies in the document are not checked.
 */
final class OpenApiContractTest extends TestCase
{
    use RefreshDatabase;

    private const PROJECTS = '/projects';

    private const PROJECT = '/projects/{project}';

    private const ISSUES = '/projects/{project}/issues';

    private const ISSUE = '/projects/{project}/issues/{issue}';

    private ResponseValidator $validator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->validator = (new ValidatorBuilder)->fromYamlFile(base_path('docs/openapi.yaml'))->getResponseValidator();
    }

    public function test_project_responses_match_the_contract(): void
    {
        $this->assertContract(201, 'post', self::PROJECTS, $this->postJson('/api/v1/projects', ['key' => 'API', 'name' => 'Public API']));
        $this->assertContract(422, 'post', self::PROJECTS, $this->postJson('/api/v1/projects', []));
        $this->assertContract(400, 'post', self::PROJECTS, $this->post('/api/v1/projects', ['key' => 'WEB', 'name' => "\xff"]));
        $this->assertContract(200, 'get', self::PROJECTS, $this->getJson('/api/v1/projects'));
        $this->assertContract(422, 'get', self::PROJECTS, $this->getJson('/api/v1/projects?sort=password'));
        $this->assertContract(200, 'get', self::PROJECT, $this->getJson('/api/v1/projects/API'));
        $this->assertContract(404, 'get', self::PROJECT, $this->getJson('/api/v1/projects/NONE'));
        $this->assertContract(200, 'patch', self::PROJECT, $this->patchJson('/api/v1/projects/API', ['name' => 'Renamed']));
        $this->assertContract(422, 'patch', self::PROJECT, $this->patchJson('/api/v1/projects/API', ['key' => 'WEB']));

        Issue::factory()->for(Project::firstOrFail())->create();
        $this->assertContract(409, 'delete', self::PROJECT, $this->deleteJson('/api/v1/projects/API'));

        Issue::query()->delete();
        $this->assertContract(204, 'delete', self::PROJECT, $this->deleteJson('/api/v1/projects/API'));
    }

    public function test_issue_responses_match_the_contract(): void
    {
        $project = Project::factory()->create(['key' => 'API']);
        Issue::factory()->for($project)->status(IssueStatus::Closed)->create(['due_date' => '2026-12-01']);

        $this->assertContract(201, 'post', self::ISSUES, $this->postJson('/api/v1/projects/API/issues', ['title' => 'New']));
        $this->assertContract(422, 'post', self::ISSUES, $this->postJson('/api/v1/projects/API/issues', []));
        $this->assertContract(200, 'get', self::ISSUES, $this->getJson('/api/v1/projects/API/issues?per_page=1'));
        $this->assertContract(422, 'get', self::ISSUES, $this->getJson('/api/v1/projects/API/issues?filter[owner]=me'));
        $this->assertContract(200, 'get', self::ISSUE, $this->getJson('/api/v1/projects/API/issues/1'));
        $this->assertContract(404, 'get', self::ISSUE, $this->getJson('/api/v1/projects/API/issues/99'));
        $this->assertContract(422, 'patch', self::ISSUE, $this->patchJson('/api/v1/projects/API/issues/1', ['status' => 'resolved']));
        $this->assertContract(200, 'patch', self::ISSUE, $this->patchJson('/api/v1/projects/API/issues/1', ['status' => 'open']));
        $this->assertContract(204, 'delete', self::ISSUE, $this->deleteJson('/api/v1/projects/API/issues/1'));
    }

    public function test_every_route_is_documented(): void
    {
        $routes = [];
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1')) {
                foreach (array_diff($route->methods(), ['HEAD', 'PUT']) as $method) {
                    $routes[] = strtolower($method).' /'.substr($route->uri(), strlen('api/v1/'));
                }
            }
        }

        $documented = [];
        foreach ($this->validator->getSchema()->paths as $path => $item) {
            foreach (array_keys($item->getOperations()) as $method) {
                $documented[] = "{$method} {$path}";
            }
        }

        $this->assertEqualsCanonicalizing($routes, $documented);
    }

    private function assertContract(int $status, string $method, string $path, TestResponse $response): void
    {
        $response->assertStatus($status);

        $factory = new Psr17Factory;
        $psrResponse = (new PsrHttpFactory($factory, $factory, $factory, $factory))->createResponse($response->baseResponse);

        $this->validator->validate(new OperationAddress($path, $method), $psrResponse);
    }
}
