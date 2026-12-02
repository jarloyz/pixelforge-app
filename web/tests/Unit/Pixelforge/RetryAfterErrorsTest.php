<?php

declare(strict_types=1);

namespace Tests\Unit\Pixelforge;

use App\Infrastructure\Pixelforge\Exceptions\ConcurrencyLimited;
use App\Infrastructure\Pixelforge\Exceptions\Overloaded;
use App\Infrastructure\Pixelforge\Exceptions\PixelforgeError;
use App\Infrastructure\Pixelforge\Exceptions\RateLimited;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RetryAfterErrorsTest extends TestCase
{
    /**
     * @return array<string, array{class-string<PixelforgeError>}>
     */
    public static function retryAfterClasses(): array
    {
        return [
            'rate limited' => [RateLimited::class],
            'concurrency limited' => [ConcurrencyLimited::class],
            'overloaded' => [Overloaded::class],
        ];
    }

    /**
     * @param  class-string<RateLimited|ConcurrencyLimited|Overloaded>  $class
     */
    #[DataProvider('retryAfterClasses')]
    public function test_each_is_a_pixelforge_error_exposing_status_code_and_message(string $class): void
    {
        $error = new $class('Slow down.', 429, 'rate_limit_exceeded', 7);

        $this->assertInstanceOf(PixelforgeError::class, $error);
        $this->assertSame(429, $error->status);
        $this->assertSame('rate_limit_exceeded', $error->providerCode);
        $this->assertSame('Slow down.', $error->getMessage());
    }

    /**
     * @param  class-string<RateLimited|ConcurrencyLimited|Overloaded>  $class
     */
    #[DataProvider('retryAfterClasses')]
    public function test_each_exposes_retry_after_seconds(string $class): void
    {
        $this->assertSame(7, (new $class('Slow down.', 429, 'x', 7))->retryAfter);
        $this->assertSame(0, (new $class('Slow down.', 429, 'x', 0))->retryAfter);
    }

    /**
     * @param  class-string<RateLimited|ConcurrencyLimited|Overloaded>  $class
     */
    #[DataProvider('retryAfterClasses')]
    public function test_retry_after_can_be_null(string $class): void
    {
        $this->assertNull((new $class('Slow down.', 429, 'x', null))->retryAfter);
    }

    public function test_classes_do_not_extend_each_other(): void
    {
        $concurrency = new ConcurrencyLimited('m', 429, 'concurrency_limit_exceeded', 1);
        $rate = new RateLimited('m', 429, 'rate_limit_exceeded', 1);
        $overloaded = new Overloaded('m', 503, 'overloaded', 1);

        $this->assertNotInstanceOf(RateLimited::class, $concurrency);
        $this->assertNotInstanceOf(ConcurrencyLimited::class, $rate);
        $this->assertNotInstanceOf(RateLimited::class, $overloaded);
        $this->assertNotInstanceOf(ConcurrencyLimited::class, $overloaded);
    }
}
