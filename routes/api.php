<?php

use App\Http\Controllers\Api\V1\IssueController;
use App\Http\Controllers\Api\V1\ProjectController;
use Illuminate\Support\Facades\Route;

// Constraints reject malformed identifiers before they reach the database.
// Without them MySQL would match "/projects/api" to "API" (case-insensitive
// collation) and "/issues/1abc" to issue 1 (string-to-integer coercion).
$identifiers = [
    'project' => '[A-Z][A-Z0-9]{1,9}',
    'issue' => '[0-9]+',
];

Route::prefix('v1')->group(function () use ($identifiers): void {
    // Projects are addressed by their public key (e.g. /projects/API).
    Route::apiResource('projects', ProjectController::class)
        ->where($identifiers);

    // Issues are addressed by their per-project number (e.g. /projects/API/issues/12)
    // and are always resolved through the parent project, so an issue number
    // from another project can never be read or modified through this URL.
    Route::apiResource('projects.issues', IssueController::class)
        ->scoped(['issue' => 'number'])
        ->where($identifiers);
});
