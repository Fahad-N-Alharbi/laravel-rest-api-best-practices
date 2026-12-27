# Changelog

## 1.0.0 - 2026-12-27

First tagged release. The changes below are relative to the untagged code on `main` before this date (`d901cc4`).

### Breaking changes for API clients

Clients that relied on lenient input need to change these requests.

| Request | Before | Now |
|---|---|---|
| Unknown filter, such as `filter[statuss]=open` | Ignored, full list returned | 422 |
| Filter list with no values, such as `filter[status]=,` | Ignored, full list returned | 422 |
| Repeated sort prefix, such as `sort=--priority` | 500 on MySQL, unsorted on SQLite | 422 |
| `page` above 10,000 | Accepted | 422 |
| `status` sent as `null` or empty when creating an issue | Ignored | 422 |
| JSON request whose body is malformed or not an object | Treated as an empty body | 400 |
| Invalid UTF-8 in a form body | 500, and the row was stored on SQLite | 400 |
| Invalid UTF-8 in a query string | Accepted | 400 |

The accepted filters are `search` for projects, and `status`, `priority`, `search` and `due_before` for issues. Remove any other `filter[...]` key. An empty value such as `filter[status]=` still means no filter.

### Upgrading an existing checkout to Laravel 13

The project moves from Laravel 12 to 13 and from PHPUnit 11 to 12. The PHP requirement stays at 8.3, and there are no new migrations or environment variables.

```bash
git pull
composer install
```

None of the framework changes in the [upgrade guide](https://laravel.com/docs/13.x/upgrade) affect this code. The project uses no cache, sessions, queues or upserts. If you add caching of objects, read the section on `serializable_classes` first.

### Fixed

- Concurrent status changes could leave an issue `resolved` with `closed_at` set.
- Deleting a project could remove an issue that was being created or reopened at the same time.
- Creating an issue in a project that was being deleted returned 500. It now returns 404.
- Updating a project with an empty `key` returned 500. It now returns 422.
- `filter[search]=0` returned every row.
- Errors for a URL path with invalid UTF-8 did not use the error envelope.
- `composer install` failed on PHP 8.3 because the lock file needed PHP 8.4.
- Carbon is updated to 3.17.0, which fixes two published denial-of-service advisories (GHSA-5cvh-686p-h46c, GHSA-3hfg-7jjg-93f8).

### Added

- OpenAPI document with contract tests for responses.
- CI with static analysis, dependency audit, and tests on SQLite and MySQL 8.4.
- Concurrency tests that run separate processes against MySQL.
