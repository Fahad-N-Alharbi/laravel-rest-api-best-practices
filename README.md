# Laravel REST API Best Practices

![PHP 8.3+](https://img.shields.io/badge/PHP-8.3%2B-777BB4) ![Laravel 12](https://img.shields.io/badge/Laravel-12-FF2D20) ![License: MIT](https://img.shields.io/badge/License-MIT-blue)

## Overview

Project 01 of the **Backend Engineering Lab**: a small issue-tracker API built with Laravel 12. It shows the decisions that make a REST API predictable for its clients: resource naming, validation, response shapes, pagination, filtering, and error handling.

The domain is small on purpose (projects and their issues), so the API design stays the focus.

---

## Problem Statement

Many APIs grow endpoint by endpoint, and each new endpoint works a little differently:

- Lists are paginated differently, or not at all. Unknown query parameters are ignored, so a typo in `sort=prioirty` quietly returns unsorted data.
- Success responses, validation errors, 404s, and 500s each come back in a different JSON shape. Clients need special-case parsing for each one.
- Error messages leak internals, such as `No query results for model [App\Models\Issue]` or stack traces.
- Internal auto-increment IDs leak into URLs, and child resources can be reached through the wrong parent (`/projects/A/issues/{id-of-an-issue-in-B}`).
- Business rules, such as which status changes are allowed, are spread across controllers or not enforced at all.

This project defines **one contract** for all of these and applies it to every endpoint.

## Technical Solution

| Concern | Approach |
|---|---|
| Resource design | Versioned (`/api/v1`), plural nouns, nested only where ownership is real: `/projects/{key}/issues/{number}` |
| Public identifiers | Projects use a human key (`API`). Issues use a per-project number (`API-12`). Database IDs are never exposed. |
| Child isolation | Issues are resolved **through** their parent (scoped route model binding), so an issue from another project returns 404 |
| Identifier constraints | Route patterns reject `/projects/api` and `/issues/1abc` before querying, so MySQL's case-insensitive collation and string-to-integer coercion cannot match a different record than SQLite would |
| Validation | One FormRequest per write operation. Status is `prohibited` on create, and the project key is `prohibited` on update. |
| Responses | API Resources with ISO 8601 timestamps, enum labels, and `links.self` |
| Collections | `?filter[...]`, `?sort=-a,b`, `?per_page=`, `?page=`, validated by one shared base request |
| Pagination | Compact `meta` and `links` blocks. Filters are kept in the page links. A primary-key tie-breaker keeps pages from overlapping. |
| Errors | One envelope, `{"error": {"code", "message", "details"}}`, for every 4xx and 5xx under `/api/*` |
| Domain rules | Status workflow in an enum. Invalid transitions return `422 invalid_status_transition`. Deleting a project with unresolved work returns `409`. |
| Safety nets | `Model::shouldBeStrict()` outside production turns lazy loading and silently dropped attributes into exceptions during tests |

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
│   ├── Requests/           ListRequest (shared list contract) + per-endpoint requests
│   └── Resources/          ProjectResource, IssueResource, PaginatedCollection
├── Models/                 Project, Issue, Concerns/HasLikeSearch
└── Providers/              AppServiceProvider (strict models)
bootstrap/app.php           routing + exception rendering registration
database/                   migrations, factories, demo seeder
tests/                      Feature (HTTP contract) + Unit (workflow rules)
```

### Key design decisions

**Per-project issue numbers.** Each issue gets a readable key such as `API-42`. The number comes from a counter column on `projects`. Allocation runs an `UPDATE … SET issue_counter = issue_counter + 1` inside the transaction that inserts the issue. On MySQL/InnoDB, that UPDATE locks the project row until commit, so two concurrent requests cannot receive the same number. The `UNIQUE(project_id, number)` constraint is the final guarantee. If an insert fails after a number was allocated, the transaction rolls the counter back.

**Priority is stored as an integer and exposed as a label.** `sort=-priority` must order by severity (critical > high > medium > low), not alphabetically. Storing `1..4` makes ordering correct and indexable. The API still accepts and returns readable labels.

**Status changes go through a workflow, not mass assignment.** `status` is not fillable. `PATCH` with a `status` field calls `Issue::transitionTo()`, which applies the rules in `IssueStatus::allowedTransitions()` and maintains `closed_at`. A rejected transition returns the allowed targets in `error.details.allowed`.

**Strict validation of list parameters.** An unknown sort field, an unknown status value, or `per_page` above 100 returns `422`. Ignoring bad parameters looks friendly, but it hides client bugs and returns data the client did not ask for.

**Literal search.** `filter[search]=100%` matches the text "100%". User-supplied `%` and `_` are escaped. The escape character is `!` because backslash escaping behaves differently on MySQL and SQLite.

## Requirements

- PHP 8.3+ with the `pdo_mysql` extension (or `pdo_sqlite` for a quick local run)
- Composer 2
- MySQL 8 (optional for development; tests use in-memory SQLite)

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

## API Reference

All endpoints accept and return `application/json`. Send `Accept: application/json` with every request.

| Method | Endpoint | Description | Success |
|---|---|---|---|
| GET | `/api/v1/projects` | List projects | 200 |
| POST | `/api/v1/projects` | Create a project | 201 + `Location` |
| GET | `/api/v1/projects/{key}` | Show a project | 200 |
| PATCH | `/api/v1/projects/{key}` | Update name/description | 200 |
| DELETE | `/api/v1/projects/{key}` | Delete (only without unresolved issues) | 204 / 409 |
| GET | `/api/v1/projects/{key}/issues` | List issues | 200 |
| POST | `/api/v1/projects/{key}/issues` | Create an issue | 201 + `Location` |
| GET | `/api/v1/projects/{key}/issues/{number}` | Show an issue | 200 |
| PATCH | `/api/v1/projects/{key}/issues/{number}` | Update fields and/or status | 200 / 422 |
| DELETE | `/api/v1/projects/{key}/issues/{number}` | Delete an issue | 204 |

`PUT` is also routed to update. It has the same partial-update semantics as `PATCH`.

### Create a project

```bash
curl -X POST http://localhost:8000/api/v1/projects \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"key": "PAY", "name": "Payments Service"}'
```

```json
{
  "data": {
    "key": "PAY",
    "name": "Payments Service",
    "description": null,
    "open_issues_count": 0,
    "created_at": "2026-10-08T09:30:00+00:00",
    "updated_at": "2026-10-08T09:30:00+00:00",
    "links": {
      "self": "http://localhost:8000/api/v1/projects/PAY",
      "issues": "http://localhost:8000/api/v1/projects/PAY/issues"
    }
  }
}
```

### Create an issue

```bash
curl -X POST http://localhost:8000/api/v1/projects/PAY/issues \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"title": "Refund webhook is processed twice", "priority": "high", "due_date": "2026-12-01"}'
```

```json
{
  "data": {
    "key": "PAY-1",
    "number": 1,
    "title": "Refund webhook is processed twice",
    "description": null,
    "status": "open",
    "priority": "high",
    "due_date": "2026-12-01",
    "closed_at": null,
    "created_at": "2026-10-08T09:31:00+00:00",
    "updated_at": "2026-10-08T09:31:00+00:00",
    "links": { "self": "http://localhost:8000/api/v1/projects/PAY/issues/1" }
  }
}
```

| Field | Rules |
|---|---|
| `title` | required, max 200 |
| `description` | optional, nullable, max 10 000 |
| `priority` | `low` \| `medium` (default) \| `high` \| `critical` |
| `due_date` | `YYYY-MM-DD`, today or later on create |
| `status` | not accepted on create; new issues are always `open` |

### List, filter, sort, paginate

```bash
curl -G http://localhost:8000/api/v1/projects/API/issues \
  -H "Accept: application/json" \
  --data-urlencode "filter[status]=open,in_progress" \
  --data-urlencode "filter[priority]=high,critical" \
  --data-urlencode "sort=-priority,due_date" \
  --data-urlencode "per_page=10"
```

| Parameter | Values |
|---|---|
| `filter[status]` | comma-separated: `open`, `in_progress`, `resolved`, `closed` |
| `filter[priority]` | comma-separated: `low`, `medium`, `high`, `critical` |
| `filter[search]` | substring of the title (wildcards are matched literally) |
| `filter[due_before]` | `YYYY-MM-DD`, exclusive |
| `sort` | `number`, `priority`, `due_date`, `created_at`, `updated_at`; prefix `-` for descending. Default `-created_at` |
| `per_page` | 1–100, default 15 |
| `page` | ≥ 1 |

Projects support `filter[search]` (name or key) and `sort` by `name` (default), `key`, `created_at`.

```json
{
  "data": [ { "key": "API-7", "priority": "critical", "...": "..." } ],
  "meta": { "current_page": 1, "per_page": 10, "total": 23, "last_page": 3 },
  "links": {
    "first": "http://localhost:8000/api/v1/projects/API/issues?filter%5Bstatus%5D=open%2Cin_progress&per_page=10&page=1",
    "last": "...",
    "prev": null,
    "next": "...&page=2"
  }
}
```

### Change status

```bash
curl -X PATCH http://localhost:8000/api/v1/projects/API/issues/7 \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"status": "closed"}'
```

Allowed transitions:

| From | To |
|---|---|
| `open` | `in_progress`, `resolved`, `closed` |
| `in_progress` | `open`, `resolved`, `closed` |
| `resolved` | `open`, `closed` |
| `closed` | `open` |

Moving to `closed` sets `closed_at`. Moving away from `closed` clears it.

### Error format

Every error under `/api/*` has the same shape. `details` is present only when there is something to add.

```json
{
  "error": {
    "code": "invalid_status_transition",
    "message": "An issue cannot move from \"closed\" to \"in_progress\".",
    "details": { "allowed": ["open"] }
  }
}
```

| Status | `code` | When |
|---|---|---|
| 404 | `not_found` | Unknown route, project key, or issue number in that project |
| 405 | `method_not_allowed` | Unsupported method (an `Allow` header is included) |
| 409 | `project_has_open_issues` | Deleting a project with `open` / `in_progress` issues |
| 422 | `validation_failed` | Invalid body or query parameters. `details` maps field → messages |
| 422 | `invalid_status_transition` | Status change not allowed by the workflow |
| 500 | `server_error` | Unexpected failure. Exception details are included only when `APP_DEBUG=true` |

## Testing

Tests use an in-memory SQLite database (configured in `phpunit.xml`), so no database server is needed.

The suite does not run against MySQL. In particular, it does not exercise concurrent issue creation: the row lock that serializes issue numbering only matters on MySQL/InnoDB under real concurrency. A MySQL service in CI is planned (see Future Improvements).

```bash
composer test
# or
php vendor/bin/phpunit
```

| Suite | Covers |
|---|---|
| `tests/Feature/ProjectApiTest.php` | CRUD, key format and immutability, search and sort, pagination shape, 404 envelope, 409 on delete, cascade |
| `tests/Feature/IssueApiTest.php` | Defaults, per-project numbering, validation, scoped binding isolation, status/priority/search/date filters, wildcard escaping, pagination links, tie-breaker ordering, workflow transitions |
| `tests/Feature/ErrorHandlingTest.php` | 404 and 405 envelopes, 500 without leaked internals, debug-only exception details |
| `tests/Unit/IssueStatusTest.php` | Workflow transition table |

Code style uses Laravel Pint:

```bash
composer lint
```

## Engineering Trade-offs

- **Offset pagination instead of cursor pagination.** Page numbers and totals suit an issue list UI. The cost is a `COUNT(*)` per request, and rows can shift between pages when data changes. Cursor pagination would fix both but rules out "jump to page N".
- **Validation errors use 422 with a `code` field, not a separate RFC 9457 `application/problem+json` shape.** The custom envelope is simpler for clients that only read `error.code`. Switching to Problem Details later would be a breaking change, so the choice is documented here.
- **Domain rules live on the model and enum, not in service classes.** With two aggregates, a service layer would mostly forward calls. Logic that grows (notifications, audit log) should move into action classes.
- **The delete-time open-issue check is not atomic.** A new issue can be created between the `exists()` check and the delete. The cascade then removes it. For this domain the race is accepted. A stricter version would lock the project row in the same transaction.
- **Issue numbers are never reused.** Deleting `API-7` leaves a gap rather than freeing the number. A reused key would point old links and references at a different issue.
- **Issue creation is serialized per project.** The counter row lock is held until the insert commits, so concurrent creates in the same project wait for each other. Creates in different projects do not.
- **`PUT` is routed but behaves like `PATCH`.** `apiResource` registers both. Full-replacement `PUT` semantics were not worth a second validation path here.
- **Search uses `LIKE '%term%'`.** It is simple and portable, but a leading wildcard cannot use a B-tree index. A full-text index or a search engine fits large datasets better.
- **No authentication.** Project 02 (Sanctum) and Project 03 (RBAC) cover it. This project isolates API design concerns.

## Future Improvements

- Authentication and per-project authorization (covered in Projects 02 and 03)
- Rate limiting per client (Project 08)
- An OpenAPI 3.1 specification generated from or validated against the FormRequests
- `ETag` / `If-Match` for optimistic concurrency on `PATCH`
- Cursor pagination as an opt-in for API consumers that sync data
- Issue comments and assignees as additional nested resources
- Idempotency keys for `POST` to make client retries safe
- A CI pipeline that runs the suite against MySQL 8 as well as SQLite, plus a concurrency test for issue numbering
- An upper bound on `page` (or cursor pagination) so very deep offsets cannot cause expensive scans

## License

Released under the [MIT License](LICENSE).
