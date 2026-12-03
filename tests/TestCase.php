<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Asset compilation is verified by the dedicated frontend/E2E jobs.
        // PHP feature tests should not require public/build/manifest.json.
        $this->withoutVite();
    }
}
