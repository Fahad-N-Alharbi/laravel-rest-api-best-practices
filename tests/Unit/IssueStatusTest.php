<?php

namespace Tests\Unit;

use App\Enums\IssueStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IssueStatusTest extends TestCase
{
    /**
     * @return iterable<string, array{IssueStatus, IssueStatus, bool}>
     */
    public static function transitions(): iterable
    {
        yield 'open to in_progress' => [IssueStatus::Open, IssueStatus::InProgress, true];
        yield 'open to closed' => [IssueStatus::Open, IssueStatus::Closed, true];
        yield 'in_progress to resolved' => [IssueStatus::InProgress, IssueStatus::Resolved, true];
        yield 'resolved to open (reopen)' => [IssueStatus::Resolved, IssueStatus::Open, true];
        yield 'closed to open (reopen)' => [IssueStatus::Closed, IssueStatus::Open, true];
        yield 'resolved to in_progress' => [IssueStatus::Resolved, IssueStatus::InProgress, false];
        yield 'closed to in_progress' => [IssueStatus::Closed, IssueStatus::InProgress, false];
        yield 'closed to resolved' => [IssueStatus::Closed, IssueStatus::Resolved, false];
        yield 'open to open' => [IssueStatus::Open, IssueStatus::Open, false];
    }

    #[DataProvider('transitions')]
    public function test_transition_rules(IssueStatus $from, IssueStatus $to, bool $allowed): void
    {
        $this->assertSame($allowed, $from->canTransitionTo($to));
    }

    public function test_no_status_is_a_dead_end(): void
    {
        foreach (IssueStatus::cases() as $status) {
            $this->assertNotEmpty($status->allowedTransitions(), "{$status->value} is a dead end");
        }
    }
}
