<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tests render Blade pages but must not depend on a compiled Vite
        // manifest, so they run identically on a clean checkout and in CI.
        $this->withoutVite();
    }
}
