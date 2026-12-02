<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class StrayRequestGuardTest extends TestCase
{
    public function test_unfaked_request_fails(): void
    {
        $this->expectException(RuntimeException::class);

        Http::get('https://pixelforge.test/v1/pricing');
    }
}
