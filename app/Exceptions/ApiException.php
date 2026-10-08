<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A business rule violation that should reach the client as a structured
 * error. Rendered by ApiExceptionRenderer; never reported to the log.
 */
abstract class ApiException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly int $status,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }
}
