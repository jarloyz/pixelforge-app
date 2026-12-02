<?php

declare(strict_types=1);

namespace Tests\Unit\Pixelforge;

use App\Infrastructure\Pixelforge\WebhookSignature;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class WebhookSignatureTest extends TestCase
{
    private const SECRET = 'unit-test-secret';

    private const BODY = '{"id":"evt_1","type":"ping"}';

    private const NOW = 1762265009;

    private function header(string $body, int $t, string $secret = self::SECRET): string
    {
        return "t={$t},v1=".hash_hmac('sha256', "{$t}.{$body}", $secret);
    }

    public function test_accepts_a_correctly_signed_body(): void
    {
        $header = $this->header(self::BODY, self::NOW);

        $this->assertTrue(WebhookSignature::isValid(self::BODY, $header, self::SECRET, self::NOW));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidHeaders(): array
    {
        $valid = hash_hmac('sha256', self::NOW.'.'.self::BODY, self::SECRET);

        return [
            'empty' => [''],
            'no t' => ["v1={$valid}"],
            'no v1' => ['t='.self::NOW],
            'empty v1' => ['t='.self::NOW.',v1='],
            't is not a number' => ["t=abc,v1={$valid}"],
            't is negative' => ["t=-5,v1={$valid}"],
            'signature of another body' => ['t='.self::NOW.',v1='.hash_hmac('sha256', self::NOW.'.{"other":1}', self::SECRET)],
            'another secret' => ['t='.self::NOW.',v1='.hash_hmac('sha256', self::NOW.'.'.self::BODY, 'other-secret')],
        ];
    }

    #[DataProvider('invalidHeaders')]
    public function test_rejects_invalid_headers(string $header): void
    {
        $this->assertFalse(WebhookSignature::isValid(self::BODY, $header, self::SECRET, self::NOW));
    }

    public function test_window_is_300_seconds_both_ways(): void
    {
        foreach ([-300 => true, 300 => true, -301 => false, 301 => false] as $offset => $expected) {
            $header = $this->header(self::BODY, self::NOW + $offset);

            $this->assertSame(
                $expected,
                WebhookSignature::isValid(self::BODY, $header, self::SECRET, self::NOW),
                "offset {$offset}",
            );
        }
    }

    public function test_empty_secret_never_validates(): void
    {
        $header = $this->header(self::BODY, self::NOW, '');

        $this->assertFalse(WebhookSignature::isValid(self::BODY, $header, '', self::NOW));
    }
}
