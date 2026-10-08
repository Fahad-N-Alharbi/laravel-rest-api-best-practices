<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

final class ErrorHandlingTest extends TestCase
{
    public function test_unknown_endpoints_use_the_error_envelope(): void
    {
        $this->getJson('/api/v1/does-not-exist')
            ->assertNotFound()
            ->assertExactJson([
                'error' => [
                    'code' => 'not_found',
                    'message' => 'The requested resource was not found.',
                ],
            ]);
    }

    public function test_unsupported_methods_return_405_with_an_allow_header(): void
    {
        $response = $this->putJson('/api/v1/projects')
            ->assertStatus(405)
            ->assertJsonPath('error.code', 'method_not_allowed');

        $this->assertStringContainsString('POST', $response->headers->get('Allow'));
    }

    public function test_unexpected_exceptions_do_not_leak_internals(): void
    {
        config(['app.debug' => false]);
        Route::get('/api/test/explode', fn () => throw new RuntimeException('DB password is hunter2'));

        $response = $this->getJson('/api/test/explode')
            ->assertStatus(500)
            ->assertExactJson([
                'error' => [
                    'code' => 'server_error',
                    'message' => 'An unexpected error occurred.',
                ],
            ]);

        $this->assertStringNotContainsString('hunter2', $response->getContent());
    }

    public function test_debug_mode_includes_exception_details(): void
    {
        config(['app.debug' => true]);
        Route::get('/api/test/explode', fn () => throw new RuntimeException('Visible while debugging'));

        $this->getJson('/api/test/explode')
            ->assertStatus(500)
            ->assertJsonPath('error.details.exception', RuntimeException::class)
            ->assertJsonPath('error.details.message', 'Visible while debugging');
    }
}
