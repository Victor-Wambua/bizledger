<?php

use Tests\TestCase;

pest()->extend(TestCase::class)->use(Illuminate\Foundation\Testing\RefreshDatabase::class)->in('Feature', 'Unit', 'Perf');

require_once __DIR__.'/Support/helpers.php';
