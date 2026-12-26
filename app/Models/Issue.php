<?php

namespace App\Models;

use App\Enums\IssuePriority;
use App\Enums\IssueStatus;
use App\Exceptions\InvalidStatusTransition;
use App\Models\Concerns\HasLikeSearch;
use Carbon\CarbonImmutable;
use Database\Factories\IssueFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $project_id
 * @property int $number
 * @property string $title
 * @property string|null $description
 * @property IssueStatus $status
 * @property IssuePriority $priority
 * @property CarbonImmutable|null $due_date
 * @property CarbonImmutable|null $closed_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Project $project
 */
class Issue extends Model
{
    /** @use HasFactory<IssueFactory> */
    use HasFactory;

    use HasLikeSearch;

    // "status" is deliberately not fillable: it only changes through transitionTo().
    protected $fillable = ['title', 'description', 'priority', 'due_date'];

    protected $attributes = [
        'description' => null,
        'status' => 'open',
        'priority' => 2,
        'due_date' => null,
        'closed_at' => null,
    ];

    protected function casts(): array
    {
        return [
            'status' => IssueStatus::class,
            'priority' => IssuePriority::class,
            'due_date' => 'immutable_date',
            'closed_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Issue $issue): void {
            $issue->number ??= Project::nextIssueNumber($issue->project_id);
        });
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @throws InvalidStatusTransition
     */
    public function transitionTo(IssueStatus $target): void
    {
        if ($this->status === $target) {
            return;
        }

        if (! $this->status->canTransitionTo($target)) {
            throw new InvalidStatusTransition($this->status, $target);
        }

        $this->status = $target;
        $this->closed_at = $target === IssueStatus::Closed ? CarbonImmutable::now() : null;
    }

    /**
     * @return list<string>
     */
    protected function searchableColumns(): array
    {
        return ['title'];
    }
}
