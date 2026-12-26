<?php

namespace Tests\Feature;

use App\Enums\IssueStatus;
use App\Models\Issue;
use App\Models\Project;
use Closure;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class ConcurrencyTest extends TestCase
{
    // Workers use their own connections, so the data has to be committed.
    use DatabaseMigrations;

    private const WORKERS = 6;

    private const ISSUES_PER_WORKER = 25;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Row locking needs MySQL.');
        }

        $this->project = Project::factory()->create(['key' => 'API']);
    }

    public function test_parallel_requests_never_share_an_issue_number(): void
    {
        $workers = [];
        for ($i = 0; $i < self::WORKERS; $i++) {
            $workers[] = $this->startWorker('POST', '/api/v1/projects/API/issues', ['title' => 'New'], self::ISSUES_PER_WORKER);
        }

        foreach ($workers as $worker) {
            $this->assertSame(array_fill(0, self::ISSUES_PER_WORKER, 201), $this->statusCodes($worker));
        }

        $expected = range(1, self::WORKERS * self::ISSUES_PER_WORKER);

        $this->assertSame($expected, $this->project->issues()->orderBy('number')->pluck('number')->all());
    }

    public function test_a_transition_waits_for_a_concurrent_status_change(): void
    {
        $issue = Issue::factory()->for($this->project)->create();

        $status = $this->sendDuring(
            fn () => $this->patchJson('/api/v1/projects/API/issues/1', ['status' => 'closed'])->assertOk(),
            'PATCH', '/api/v1/projects/API/issues/1', ['status' => 'resolved'],
        );

        $this->assertSame(422, $status);
        $this->assertSame(IssueStatus::Closed, $issue->fresh()->status);
    }

    public function test_a_project_is_not_deleted_while_an_issue_is_being_created(): void
    {
        $status = $this->sendDuring(
            fn () => $this->postJson('/api/v1/projects/API/issues', ['title' => 'New'])->assertCreated(),
            'DELETE', '/api/v1/projects/API',
        );

        $this->assertSame(409, $status);
        $this->assertSame(1, $this->project->issues()->count());
    }

    public function test_a_project_is_not_deleted_while_an_issue_is_being_reopened(): void
    {
        $issue = Issue::factory()->for($this->project)->status(IssueStatus::Closed)->create();

        $status = $this->sendDuring(
            fn () => $this->patchJson('/api/v1/projects/API/issues/1', ['status' => 'open'])->assertOk(),
            'DELETE', '/api/v1/projects/API',
        );

        $this->assertSame(409, $status);
        $this->assertModelExists($issue);
    }

    public function test_creating_an_issue_in_a_project_being_deleted_returns_404(): void
    {
        $status = $this->sendDuring(
            fn () => $this->deleteJson('/api/v1/projects/API')->assertNoContent(),
            'POST', '/api/v1/projects/API/issues', ['title' => 'New'],
        );

        $this->assertSame(404, $status);
    }

    public function test_updating_an_issue_in_a_project_being_deleted_returns_404(): void
    {
        Issue::factory()->for($this->project)->status(IssueStatus::Closed)->create();

        $status = $this->sendDuring(
            fn () => $this->deleteJson('/api/v1/projects/API')->assertNoContent(),
            'PATCH', '/api/v1/projects/API/issues/1', ['status' => 'open'],
        );

        $this->assertSame(404, $status);
    }

    /**
     * Sends a request from another process while $change is still uncommitted,
     * then commits it and returns the status code of the request.
     *
     * @param  array<string, string>  $body
     */
    private function sendDuring(Closure $change, string $method, string $uri, array $body = []): int
    {
        DB::beginTransaction();
        $change();

        $worker = $this->startWorker($method, $uri, $body);
        $worker->waitUntil(fn (string $type, string $output): bool => str_contains($output, 'ready'));
        // Long enough for the request to finish if nothing blocks it.
        usleep(500_000);
        $blocked = $worker->isRunning();

        DB::commit();

        $status = $this->statusCodes($worker)[0];
        $this->assertTrue($blocked, "The request did not wait for the lock and returned {$status}.");

        return $status;
    }

    /**
     * @param  array<string, string>  $body
     */
    private function startWorker(string $method, string $uri, array $body, int $count = 1): Process
    {
        $worker = new Process([
            (new PhpExecutableFinder)->find(), base_path('tests/Support/send-requests.php'),
            $method, $uri, json_encode((object) $body), $count,
        ]);
        $worker->start();

        return $worker;
    }

    /**
     * @return list<int>
     */
    private function statusCodes(Process $worker): array
    {
        $this->assertSame(0, $worker->wait(), $worker->getErrorOutput().$worker->getOutput());

        return array_map(intval(...), array_slice(explode("\n", trim($worker->getOutput())), 1));
    }
}
