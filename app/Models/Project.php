<?php

namespace App\Models;

use App\Enums\IssueStatus;
use App\Models\Concerns\HasLikeSearch;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property string $key
 * @property string $name
 * @property string|null $description
 * @property int $issue_counter
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    use HasLikeSearch;

    protected $fillable = ['key', 'name', 'description'];

    protected $attributes = [
        'description' => null,
        'issue_counter' => 0,
    ];

    public function getRouteKeyName(): string
    {
        return 'key';
    }

    /**
     * @return HasMany<Issue, $this>
     */
    public function issues(): HasMany
    {
        return $this->hasMany(Issue::class);
    }

    /**
     * @return HasMany<Issue, $this>
     */
    public function openIssues(): HasMany
    {
        return $this->issues()->whereIn('status', IssueStatus::unresolvedValues());
    }

    /**
     * Reserve the next issue number for a project.
     *
     * The UPDATE takes a row lock on the project that is held until the
     * surrounding transaction commits, so concurrent requests receive
     * distinct numbers. Call it inside the transaction that inserts the
     * issue so a failed insert also rolls the counter back.
     */
    public static function nextIssueNumber(int $projectId): int
    {
        return DB::transaction(function () use ($projectId): int {
            // toBase() skips Eloquent's automatic updated_at bump: handing out
            // a number is not a change to the project itself.
            $updated = static::query()->whereKey($projectId)->toBase()->increment('issue_counter');

            // The project can be deleted after route binding has loaded it.
            if ($updated === 0) {
                throw (new ModelNotFoundException)->setModel(self::class, [$projectId]);
            }

            return (int) static::query()->whereKey($projectId)->value('issue_counter');
        });
    }

    /**
     * @return list<string>
     */
    protected function searchableColumns(): array
    {
        return ['name', 'key'];
    }
}
