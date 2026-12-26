<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\ListIssuesRequest;
use App\Http\Requests\StoreIssueRequest;
use App\Http\Requests\UpdateIssueRequest;
use App\Http\Resources\IssueCollection;
use App\Http\Resources\IssueResource;
use App\Models\Issue;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class IssueController
{
    public function index(ListIssuesRequest $request, Project $project): IssueCollection
    {
        $query = Issue::query()
            ->whereBelongsTo($project)
            ->when($request->statuses(), fn (Builder $query, array $statuses) => $query->whereIn('status', $statuses))
            ->when($request->priorities(), fn (Builder $query, array $priorities) => $query->whereIn('priority', $priorities))
            ->search($request->search())
            ->when($request->dueBefore(), fn (Builder $query, string $date) => $query->where('due_date', '<', $date));

        $issues = $request->applySorting($query)
            ->paginate($request->perPage())
            ->withQueryString();

        // Every issue belongs to the already-loaded project; reuse it instead of querying again.
        $issues->getCollection()->each->setRelation('project', $project);

        return new IssueCollection($issues);
    }

    public function store(StoreIssueRequest $request, Project $project): JsonResponse
    {
        // The transaction keeps the project row locked from number allocation
        // until the issue is inserted, and rolls the counter back on failure.
        $issue = DB::transaction(fn (): Issue => $project->issues()->create($request->issueAttributes()));

        $issue->setRelation('project', $project);

        return (new IssueResource($issue))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED)
            ->header('Location', route('projects.issues.show', [
                'project' => $project->key,
                'issue' => $issue->number,
            ]));
    }

    public function show(Project $project, Issue $issue): IssueResource
    {
        return new IssueResource($issue->setRelation('project', $project));
    }

    public function update(UpdateIssueRequest $request, Project $project, Issue $issue): IssueResource
    {
        $issue = DB::transaction(function () use ($request, $project, $issue): Issue {
            // Project deletion locks the project first too, so the two cannot deadlock.
            Project::query()->sharedLock()->findOrFail($project->id);

            // Route binding loaded the issue without a lock. Read it again so the
            // transition is checked against the current status, not a stale one.
            $issue = $project->issues()->lockForUpdate()->findOrFail($issue->id);
            $issue->fill($request->issueAttributes());

            if ($status = $request->targetStatus()) {
                $issue->transitionTo($status);
            }

            $issue->save();

            return $issue;
        });

        return new IssueResource($issue->setRelation('project', $project));
    }

    public function destroy(Project $project, Issue $issue): Response
    {
        $issue->delete();

        return response()->noContent();
    }
}
