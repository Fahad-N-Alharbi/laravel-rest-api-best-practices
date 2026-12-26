# Laravel REST API Best Practices

[![ci](https://github.com/Fahad-N-Alharbi/laravel-rest-api-best-practices/actions/workflows/ci.yml/badge.svg)](https://github.com/Fahad-N-Alharbi/laravel-rest-api-best-practices/actions/workflows/ci.yml)

A small issue-tracker API built with Laravel 13. The domain is only projects and their issues, so the focus stays on the API itself: resource naming, validation, response shapes, pagination, filtering and error handling.

## What it solves

Many APIs grow endpoint by endpoint, and each new endpoint works a little differently. This project defines one contract and applies it everywhere.

| Concern | Approach |
|---|---|
| Resource design | Versioned (`/api/v1`), plural nouns, nested only where ownership is real: `/projects/{key}/issues/{number}` |
| Public identifiers | Projects use a key (`API`), issues use a per-project number (`API-12`). Database IDs are never exposed. |
| Child isolation | Issues are resolved through their parent, so an issue from another project returns 404 |
| Identifier constraints | Route patterns reject `/projects/api` and `/issues/1abc`. MySQL would otherwise match them through case-insensitive collation and integer coercion. |
| Validation | One FormRequest per write. `status` is rejected on create, and `key` is rejected on update. |
| Collections | `filter[...]`, `sort=-a,b`, `per_page` and `page`, validated by one shared base request |
| Pagination | Compact `meta` and `links`. A primary-key tie-breaker keeps pages from overlapping. |
| Errors | `{"error": {"code", "message", "details"}}` for every 4xx and 5xx under `/api/*` |
| Domain rules | Invalid status changes return `422 invalid_status_transition`. Deleting a project with unresolved issues returns `409`. |

## Architecture

```
HTTP request
   │
   ▼
routes/api.php ── /api/v1 prefix, apiResource + scoped bindings
   │
   ▼
FormRequest (app/Http/Requests)
   │   validation + query-parameter parsing (ListRequest: sort / per_page / page)
   ▼
Controller (app/Http/Controllers/Api/V1)  ── thin: query, delegate, respond
   │
   ├──► Model (app/Models)   domain rules: Issue::transitionTo(), Project::nextIssueNumber()
   │      └── Enums (app/Enums)   IssueStatus workflow, IssuePriority ordinal ↔ label
   │
   ▼
API Resource (app/Http/Resources)  ── public JSON shape, pagination block
   │
   ▼
JSON response

Any exception ──► ApiExceptionRenderer (app/Exceptions) ──► {"error": {...}}
```

```
app/
├── Enums/                  IssueStatus (workflow), IssuePriority (int-backed)
├── Exceptions/             ApiException + domain errors, ApiExceptionRenderer
├── Http/
│   ├── Controllers/Api/V1/ ProjectController, IssueController
│   ├── Middleware/         RejectMalformedInput (invalid JSON or UTF-8)
│   ├── Requests/           ListRequest (shared list contract) + per-endpoint requests
│   └── Resources/          ProjectResource, IssueResource, PaginatedCollection
├── Models/                 Project, Issue, Concerns/HasLikeSearch
└── Providers/              AppServiceProvider (strict models)
bootstrap/app.php           routing + exception rendering registration
database/                   migrations, factories, demo seeder
docs/openapi.yaml           endpoint reference, responses checked by tests
tests/                      Feature (HTTP contract) + Unit (workflow rules)
```

## Design decisions

**Per-project issue numbers.** Each issue gets a readable key such as `API-42`. The number comes from a counter column on `projects`. Allocation runs an `UPDATE … SET issue_counter = issue_counter + 1` inside the transaction that inserts the issue. On MySQL/InnoDB that UPDATE locks the project row until commit, so two concurrent requests cannot receive the same number. The `UNIQUE(project_id, number)` constraint is the final guarantee. If the insert fails, the counter rolls back with it.

**Priority is stored as an integer and exposed as a label.** `sort=-priority` must order by severity (critical > high > medium > low), not alphabetically. Storing `1..4` makes ordering correct and indexable. The API still accepts and returns readable labels.

**Status changes go through a workflow, not mass assignment.** `status` is not fillable. `PATCH` with a `status` field calls `Issue::transitionTo()`, which applies the rules in `IssueStatus::allowedTransitions()` and maintains `closed_at`. A rejected transition returns the allowed targets in `error.details.allowed`. The update reads the issue again with `FOR UPDATE`, so the check runs against the current status and not the one route binding loaded.

**Deleting a project is atomic.** The delete locks the project row before it checks for unresolved issues. Creating an issue locks the same row, and updating one takes a shared lock on it. A change made at the same moment is either seen, and the delete returns `409`, or is refused with `404` because the project is gone.

**Strict validation of list parameters.** An unknown filter, a filter list with no values (`filter[status]=,`), an unknown sort field, an unknown status value, `per_page` above 100 or `page` above 10,000 returns `422`. Ignoring bad parameters looks friendly, but it hides client bugs and returns data the client did not ask for.

**Literal search.** `filter[search]=100%` matches the text "100%". User-supplied `%` and `_` are escaped. The escape character is `!` because backslash escaping behaves differently on MySQL and SQLite.

## Requirements

- PHP 8.3+ with `pdo_mysql`, or `pdo_sqlite` for a quick local run
- Composer 2
- MySQL 8 (optional; tests use in-memory SQLite by default)

## Installation

```bash
git clone https://github.com/Fahad-N-Alharbi/laravel-rest-api-best-practices.git
cd laravel-rest-api-best-practices
composer install
cp .env.example .env
php artisan key:generate
```

### Option A: MySQL 8

Create the database, then update the `DB_*` values in `.env` if they differ from the defaults:

```sql
CREATE DATABASE rest_api_design CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

```bash
php artisan migrate --seed
php artisan serve
```

### Option B: SQLite (no database server)

```bash
touch database/database.sqlite        # PowerShell: New-Item database/database.sqlite
```

Set `DB_CONNECTION=sqlite` in `.env` and remove the other `DB_*` lines, then run:

```bash
php artisan migrate --seed
php artisan serve
```

The API is now available at `http://localhost:8000/api/v1`. The seeder creates two projects (`API`, `WEB`) with issues in every status.

## API

The full reference is in [docs/openapi.yaml](docs/openapi.yaml). Send `Accept: application/json` with every request.

```bash
curl -G http://localhost:8000/api/v1/projects/API/issues \
  -H "Accept: application/json" \
  --data-urlencode "filter[status]=open,in_progress" \
  --data-urlencode "filter[priority]=high,critical" \
  --data-urlencode "sort=-priority,due_date"
```

```bash
curl -X PATCH http://localhost:8000/api/v1/projects/API/issues/7 \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"status": "closed"}'
```

An issue moves through this workflow:

| From | To |
|---|---|
| `open` | `in_progress`, `resolved`, `closed` |
| `in_progress` | `open`, `resolved`, `closed` |
| `resolved` | `open`, `closed` |
| `closed` | `open` |

Moving to `closed` sets `closed_at`. Moving away from `closed` clears it.

A transition outside this table returns:

```json
{
  "error": {
    "code": "invalid_status_transition",
    "message": "An issue cannot move from \"closed\" to \"in_progress\".",
    "details": { "allowed": ["open"] }
  }
}
```

Every error uses the same envelope:

| Status | `code` | When |
|---|---|---|
| 400 | `bad_request` | The JSON body is malformed or not an object, or the input contains invalid UTF-8 |
| 404 | `not_found` | Unknown route, project key or issue number |
| 405 | `method_not_allowed` | The endpoint does not support the method |
| 409 | `project_has_open_issues` | Deleting a project with open or in-progress issues |
| 422 | `validation_failed` | Invalid body or query parameters. `details` maps fields to messages. |
| 422 | `invalid_status_transition` | A status change the workflow does not allow |
| 500 | `server_error` | Unexpected error. Details are included only when `APP_DEBUG=true`. |

## Testing

```bash
composer test       # PHPUnit, in-memory SQLite
composer analyse    # PHPStan + Larastan, level 8
composer lint       # Laravel Pint
```

To run the suite on MySQL, point it at an empty database. The tests drop and recreate its tables.

```bash
DB_CONNECTION=mysql DB_DATABASE=rest_api_test composer test
```

`ConcurrencyTest` needs MySQL and is skipped on SQLite. Separate PHP processes send requests at the same time to check unique issue numbers and the row locks behind status changes and project deletion. CI runs the suite on SQLite with PHP 8.3 to 8.5 and on MySQL 8.4.

## Trade-offs

- **Offset pagination instead of cursor pagination.** Page numbers and totals suit an issue list UI. The cost is a `COUNT(*)` per request, and rows can shift between pages when data changes. Cursor pagination would fix both but rules out "jump to page N".
- **Validation errors use 422 with a `code` field, not a separate RFC 9457 `application/problem+json` shape.** The custom envelope is simpler for clients that only read `error.code`. Switching to Problem Details later would be a breaking change, so the choice is documented here.
- **Domain rules live on the model and enum, not in service classes.** With two aggregates, a service layer would mostly forward calls. Logic that grows (notifications, audit log) should move into action classes.
- **Issue numbers are never reused.** Deleting `API-7` leaves a gap rather than freeing the number. A reused key would point old links and references at a different issue.
- **Issue creation is serialized per project.** The counter row lock is held until the insert commits, so concurrent creates in the same project wait for each other. Creates in different projects do not.
- **`PUT` is routed but behaves like `PATCH`.** `apiResource` registers both. Full-replacement `PUT` semantics were not worth a second validation path here.
- **Search uses `LIKE '%term%'`.** It is simple and portable, but a leading wildcard cannot use a B-tree index. A full-text index or a search engine fits large datasets better.
- **Unknown top-level query parameters are ignored.** Only `filter`, `sort`, `per_page` and `page` are checked. Rejecting everything else would also reject parameters added by proxies and tracking links.
- **No authentication or rate limiting.** Both are needed before exposing this API. They are left out to keep the project about API design.

## Changes

Releases and breaking changes are listed in [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](LICENSE)
