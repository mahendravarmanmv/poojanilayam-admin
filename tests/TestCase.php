<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Admin pages load the Bootstrap theme through @vite; tests must not need a built manifest.
        $this->withoutVite();
    }
}
