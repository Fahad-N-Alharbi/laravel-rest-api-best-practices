<?php

namespace App\Exceptions;

use App\Enums\IssueStatus;
use Symfony\Component\HttpFoundation\Response;

final class InvalidStatusTransition extends ApiException
{
    public function __construct(IssueStatus $from, IssueStatus $to)
    {
        parent::__construct(
            message: "An issue cannot move from \"{$from->value}\" to \"{$to->value}\".",
            errorCode: 'invalid_status_transition',
            status: Response::HTTP_UNPROCESSABLE_ENTITY,
            details: [
                'allowed' => array_map(fn (IssueStatus $status): string => $status->value, $from->allowedTransitions()),
            ],
        );
    }
}
