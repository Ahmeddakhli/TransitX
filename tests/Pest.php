<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)
    ->in('Architecture');

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in(dirname(__DIR__).'/Modules/*/tests/Feature');

pest()->extend(TestCase::class)
    ->in(dirname(__DIR__).'/Modules/*/tests/Unit');
