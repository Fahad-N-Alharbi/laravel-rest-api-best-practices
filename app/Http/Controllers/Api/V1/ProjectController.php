<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ProjectHasOpenIssues;
use App\Http\Requests\ListProjectsRequest;
use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Http\Resources\ProjectCollection;
use App\Http\Resources\ProjectResource;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class ProjectController
{
    public function index(ListProjectsRequest $request): ProjectCollection
    {
        $query = Project::query()
            ->withCount('openIssues')
            ->search($request->search());

        $projects = $request->applySorting($query)
            ->paginate($request->perPage())
            ->withQueryString();

        return new ProjectCollection($projects);
    }

    public function store(StoreProjectRequest $request): JsonResponse
    {
        $project = Project::create($request->validated())->loadCount('openIssues');

        return (new ProjectResource($project))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED)
            ->header('Location', route('projects.show', $project));
    }

    public function show(Project $project): ProjectResource
    {
        return new ProjectResource($project->loadCount('openIssues'));
    }

    public function update(UpdateProjectRequest $request, Project $project): ProjectResource
    {
        $project->update($request->validated());

        return new ProjectResource($project->loadCount('openIssues'));
    }

    /**
     * Deleting cascades to issues, so refuse while work is still outstanding
     * instead of silently destroying it.
     */
    public function destroy(Project $project): Response
    {
        DB::transaction(function () use ($project): void {
            // The project lock blocks new issues until the delete commits. The
            // locking read on issues waits for a concurrent reopen.
            $project = Project::query()->lockForUpdate()->findOrFail($project->id);

            if ($project->openIssues()->lockForUpdate()->first() !== null) {
                throw new ProjectHasOpenIssues;
            }

            $project->delete();
        });

        return response()->noContent();
    }
}
