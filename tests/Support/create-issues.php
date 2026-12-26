<?php

// Run as a separate process by IssueNumberConcurrencyTest:
// php create-issues.php <project id> <count>

use App\Models\Issue;
use App\Models\Project;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$project = Project::findOrFail((int) $argv[1]);

for ($i = 0; $i < (int) $argv[2]; $i++) {
    DB::transaction(fn (): Issue => $project->issues()->create(['title' => 'Concurrent issue']));
}
