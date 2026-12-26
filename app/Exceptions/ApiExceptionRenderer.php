<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Renders every exception raised under /api/* into one envelope:
 *
 *     { "error": { "code": "...", "message": "...", "details": {...} } }
 *
 * Laravel converts ModelNotFoundException into NotFoundHttpException before
 * render callbacks run, so missing records and unknown routes share one shape.
 */
final class ApiExceptionRenderer
{
    private const CODES = [
        400 => 'bad_request',
        401 => 'unauthenticated',
        403 => 'forbidden',
        404 => 'not_found',
        405 => 'method_not_allowed',
        409 => 'conflict',
        415 => 'unsupported_media_type',
        429 => 'too_many_requests',
        503 => 'service_unavailable',
    ];

    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        // is('api/*') does not match a path that contains invalid UTF-8.
        if (! str_starts_with($request->getPathInfo(), '/api/')) {
            return null;
        }

        return match (true) {
            $e instanceof ApiException => $this->respond($e->status, $e->errorCode, $e->getMessage(), $e->details),
            $e instanceof ValidationException => $this->respond($e->status, 'validation_failed', 'The given data was invalid.', $e->errors()),
            $e instanceof AuthenticationException => $this->respond(401, 'unauthenticated', 'Authentication is required.'),
            // Generic message: the framework's message names the internal model class.
            $e instanceof NotFoundHttpException => $this->respond(404, 'not_found', 'The requested resource was not found.'),
            $e instanceof HttpExceptionInterface => $this->fromHttpException($e),
            default => $this->serverError($e),
        };
    }

    private function fromHttpException(HttpExceptionInterface $e): JsonResponse
    {
        $status = $e->getStatusCode();
        $message = $status < 500 && $e->getMessage() !== ''
            ? $e->getMessage()
            : (Response::$statusTexts[$status] ?? 'HTTP error');

        return $this->respond($status, self::CODES[$status] ?? 'http_error', $message, headers: $e->getHeaders());
    }

    private function serverError(Throwable $e): JsonResponse
    {
        // Internal details are only exposed when debugging locally.
        $details = config('app.debug')
            ? ['exception' => $e::class, 'message' => $e->getMessage()]
            : [];

        return $this->respond(500, 'server_error', 'An unexpected error occurred.', $details);
    }

    /**
     * @param  array<string, mixed>  $details
     * @param  array<string, string>  $headers
     */
    private function respond(int $status, string $code, string $message, array $details = [], array $headers = []): JsonResponse
    {
        $error = ['code' => $code, 'message' => $message];

        if ($details !== []) {
            $error['details'] = $details;
        }

        return new JsonResponse(['error' => $error], $status, $headers);
    }
}
