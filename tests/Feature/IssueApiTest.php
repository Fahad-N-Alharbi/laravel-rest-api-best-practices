<?php

namespace Tests\Feature;

use App\Enums\IssuePriority;
use App\Enums\IssueStatus;
use App\Models\Issue;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

final class IssueApiTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::factory()->create(['key' => 'API']);
    }

    public function test_it_creates_an_issue_with_defaults(): void
    {
        $this->postJson('/api/v1/projects/API/issues', ['title' => 'Webhook signatures are not verified'])
            ->assertCreated()
            ->assertHeader('Location', url('/api/v1/projects/API/issues/1'))
            ->assertJsonPath('data.key', 'API-1')
            ->assertJsonPath('data.number', 1)
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.priority', 'medium')
            ->assertJsonPath('data.closed_at', null);
    }

    public function test_issue_numbers_are_sequential_per_project(): void
    {
        Project::factory()->create(['key' => 'WEB']);

        $this->postJson('/api/v1/projects/API/issues', ['title' => 'First'])->assertJsonPath('data.key', 'API-1');
        $this->postJson('/api/v1/projects/WEB/issues', ['title' => 'Other project'])->assertJsonPath('data.key', 'WEB-1');
        $this->postJson('/api/v1/projects/API/issues', ['title' => 'Second'])->assertJsonPath('data.key', 'API-2');
    }

    public function test_it_validates_issue_input(): void
    {
        $this->postJson('/api/v1/projects/API/issues', [
            'priority' => 'urgent',
            'due_date' => '08/10/2026',
            'status' => 'closed',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonValidationErrors(['title', 'priority', 'due_date', 'status'], 'error.details');

        $this->assertDatabaseCount('issues', 0);
    }

    public function test_it_stores_priority_as_an_ordinal_and_returns_the_label(): void
    {
        $this->postJson('/api/v1/projects/API/issues', [
            'title' => 'Checkout returns 500',
            'priority' => 'critical',
            'due_date' => now()->addWeek()->toDateString(),
        ])
            ->assertCreated()
            ->assertJsonPath('data.priority', 'critical');

        $this->assertDatabaseHas('issues', ['title' => 'Checkout returns 500', 'priority' => IssuePriority::Critical->value]);
    }

    public function test_issues_are_only_reachable_through_their_own_project(): void
    {
        $web = Project::factory()->create(['key' => 'WEB']);
        Issue::factory()->for($this->project)->create();
        Issue::factory()->for($web)->count(2)->create();

        $this->getJson('/api/v1/projects/WEB/issues/2')->assertOk()->assertJsonPath('data.key', 'WEB-2');
        $this->getJson('/api/v1/projects/API/issues/2')->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->patchJson('/api/v1/projects/API/issues/2', ['title' => 'Hijack'])->assertNotFound();
    }

    public function test_malformed_identifiers_are_not_found_on_any_database(): void
    {
        Issue::factory()->for($this->project)->create();

        // On MySQL these would otherwise match API / issue 1 through
        // case-insensitive collation and string-to-integer coercion.
        $this->getJson('/api/v1/projects/api/issues/1')->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->getJson('/api/v1/projects/API/issues/1abc')->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->getJson('/api/v1/projects/API/issues/1')->assertOk();
    }

    public function test_it_filters_by_multiple_statuses(): void
    {
        Issue::factory()->for($this->project)->status(IssueStatus::Open)->create();
        Issue::factory()->for($this->project)->status(IssueStatus::InProgress)->create();
        Issue::factory()->for($this->project)->status(IssueStatus::Closed)->create();

        $response = $this->getJson('/api/v1/projects/API/issues?filter[status]=open,in_progress')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->assertEqualsCanonicalizing(['open', 'in_progress'], $response->json('data.*.status'));
    }

    public function test_it_filters_by_priority_and_sorts_by_severity(): void
    {
        Issue::factory()->for($this->project)->priority(IssuePriority::Low)->create();
        Issue::factory()->for($this->project)->priority(IssuePriority::Critical)->create();
        Issue::factory()->for($this->project)->priority(IssuePriority::High)->create();
        Issue::factory()->for($this->project)->priority(IssuePriority::Medium)->create();

        $response = $this->getJson('/api/v1/projects/API/issues?filter[priority]=low,high,critical&sort=-priority')
            ->assertOk();

        $this->assertSame(['critical', 'high', 'low'], $response->json('data.*.priority'));
    }

    public function test_search_treats_wildcard_characters_literally(): void
    {
        Issue::factory()->for($this->project)->create(['title' => 'Discount of 100% is not applied']);
        Issue::factory()->for($this->project)->create(['title' => 'Discount of 1000 points is applied']);

        $this->getJson('/api/v1/projects/API/issues?filter[search]='.urlencode('100%'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Discount of 100% is not applied');
    }

    public function test_it_filters_by_due_date(): void
    {
        Issue::factory()->for($this->project)->create(['due_date' => '2026-01-10']);
        Issue::factory()->for($this->project)->create(['due_date' => '2026-03-10']);
        Issue::factory()->for($this->project)->create(['due_date' => null]);

        $this->getJson('/api/v1/projects/API/issues?filter[due_before]=2026-02-01')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.due_date', '2026-01-10');
    }

    public function test_it_rejects_unknown_filter_values_and_sort_fields(): void
    {
        $this->getJson('/api/v1/projects/API/issues?filter[status]=open,done&sort=title&per_page=101')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['filter.status.1', 'sort', 'per_page'], 'error.details');
    }

    public function test_it_rejects_sort_fields_with_repeated_prefixes(): void
    {
        $this->getJson('/api/v1/projects/API/issues?sort=--priority')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sort'], 'error.details');
    }

    public function test_it_rejects_unknown_filters(): void
    {
        $this->getJson('/api/v1/projects/API/issues?filter[statuss]=open')
            ->assertUnprocessable()
            ->assertJsonPath('error.details.filter.0', 'The filter parameter only accepts: status, priority, search, due_before.');
    }

    public function test_it_rejects_list_filters_without_values(): void
    {
        $this->getJson('/api/v1/projects/API/issues?filter[status]=,&filter[priority]=,')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['filter.status', 'filter.priority'], 'error.details');
    }

    public function test_it_searches_for_zero(): void
    {
        Issue::factory()->for($this->project)->create(['title' => 'Upgrade to 2.0']);
        Issue::factory()->for($this->project)->create(['title' => 'Fix login']);

        $this->getJson('/api/v1/projects/API/issues?filter[search]=0')
            ->assertOk()
            ->assertJsonPath('data.*.number', [1]);
    }

    public function test_a_status_is_rejected_on_create_even_when_empty(): void
    {
        $this->postJson('/api/v1/projects/API/issues', ['title' => 'New', 'status' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status'], 'error.details');
    }

    public function test_a_failed_create_rolls_the_issue_counter_back(): void
    {
        Issue::created(fn () => throw new RuntimeException('failed after insert'));

        $this->postJson('/api/v1/projects/API/issues', ['title' => 'New'])->assertServerError();

        $this->assertSame(0, $this->project->fresh()->issue_counter);
    }

    public function test_it_limits_the_page_number(): void
    {
        $this->getJson('/api/v1/projects/API/issues?page=10000')->assertOk();

        foreach (['10001', (string) PHP_INT_MAX] as $page) {
            $this->getJson("/api/v1/projects/API/issues?page={$page}")
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['page'], 'error.details');
        }
    }

    public function test_pagination_links_keep_the_active_filters(): void
    {
        Issue::factory()->for($this->project)->count(3)->create();

        $response = $this->getJson('/api/v1/projects/API/issues?filter[status]=open&per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('links.prev', null);

        parse_str((string) parse_url($response->json('links.next'), PHP_URL_QUERY), $query);
        $this->assertSame(['open'], (array) $query['filter']['status']);
        $this->assertSame('2', $query['per_page']);
        $this->assertSame('2', $query['page']);
    }

    public function test_pages_do_not_overlap_when_sort_values_tie(): void
    {
        Issue::factory()->for($this->project)->count(5)->priority(IssuePriority::High)->create();

        $first = $this->getJson('/api/v1/projects/API/issues?sort=priority&per_page=3')->json('data.*.number');
        $second = $this->getJson('/api/v1/projects/API/issues?sort=priority&per_page=3&page=2')->json('data.*.number');

        $this->assertSame([1, 2, 3, 4, 5], array_merge($first, $second));
    }

    public function test_it_updates_fields_and_moves_through_the_workflow(): void
    {
        Issue::factory()->for($this->project)->create();

        $this->patchJson('/api/v1/projects/API/issues/1', ['status' => 'in_progress', 'priority' => 'high'])
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.priority', 'high')
            ->assertJsonPath('data.closed_at', null);

        $closed = $this->patchJson('/api/v1/projects/API/issues/1', ['status' => 'closed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'closed');
        $this->assertNotNull($closed->json('data.closed_at'));

        $this->patchJson('/api/v1/projects/API/issues/1', ['status' => 'open'])
            ->assertOk()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.closed_at', null);
    }

    public function test_invalid_status_transitions_are_rejected(): void
    {
        $issue = Issue::factory()->for($this->project)->status(IssueStatus::Closed)->create();

        $this->patchJson('/api/v1/projects/API/issues/1', ['status' => 'in_progress', 'title' => 'Changed'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_status_transition')
            ->assertJsonPath('error.details.allowed', ['open']);

        // Nothing from a rejected request is persisted.
        $this->assertSame(IssueStatus::Closed, $issue->fresh()->status);
        $this->assertNotSame('Changed', $issue->fresh()->title);
    }

    public function test_transitions_use_the_stored_status_not_the_one_loaded_for_the_request(): void
    {
        $issue = Issue::factory()->for($this->project)->create();

        // Another request closes the issue right after route binding has loaded it.
        $closed = false;
        Issue::retrieved(function (Issue $loaded) use (&$closed): void {
            if (! $closed) {
                $closed = true;
                DB::table('issues')->where('id', $loaded->id)->update(['status' => 'closed', 'closed_at' => now()]);
            }
        });

        $this->patchJson('/api/v1/projects/API/issues/1', ['status' => 'resolved'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_status_transition');

        $this->assertSame(IssueStatus::Closed, $issue->fresh()->status);
    }

    public function test_it_deletes_an_issue(): void
    {
        $issue = Issue::factory()->for($this->project)->create();

        $this->deleteJson('/api/v1/projects/API/issues/1')->assertNoContent();

        $this->assertModelMissing($issue);
    }
}
