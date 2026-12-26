<?php

namespace Tests\Feature;

use App\Models\Project;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class IssueNumberConcurrencyTest extends TestCase
{
    // Workers use their own connections, so the data has to be committed.
    use DatabaseMigrations;

    private const WORKERS = 6;

    private const ISSUES_PER_WORKER = 25;

    public function test_parallel_requests_never_share_an_issue_number(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Row locking needs MySQL.');
        }

        $project = Project::factory()->create();
        $php = (new PhpExecutableFinder)->find();

        $workers = [];
        for ($i = 0; $i < self::WORKERS; $i++) {
            $workers[] = $worker = new Process([$php, base_path('tests/Support/create-issues.php'), $project->id, self::ISSUES_PER_WORKER]);
            $worker->start();
        }

        foreach ($workers as $worker) {
            $this->assertSame(0, $worker->wait(), $worker->getErrorOutput().$worker->getOutput());
        }

        $expected = range(1, self::WORKERS * self::ISSUES_PER_WORKER);

        $this->assertSame($expected, $project->issues()->orderBy('number')->pluck('number')->all());
    }
}
