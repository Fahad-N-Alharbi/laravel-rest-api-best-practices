<?php

use App\Http\Controllers\Api\V1\IssueController;
use App\Http\Controllers\Api\V1\ProjectController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    // Projects are addressed by their public key (e.g. /projects/API).
    Route::apiResource('projects', ProjectController::class);

    // Issues are addressed by their per-project number (e.g. /projects/API/issues/12)
    // and are always resolved through the parent project, so an issue number
    // from another project can never be read or modified through this URL.
    Route::apiResource('projects.issues', IssueController::class)
        ->scoped(['issue' => 'number']);
});
