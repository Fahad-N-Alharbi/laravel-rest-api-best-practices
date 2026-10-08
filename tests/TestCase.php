<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Console output mocking requires Mockery. No test asserts on Artisan
     * output, so it is disabled instead of adding the dependency.
     */
    public $mockConsoleOutput = false;
}
