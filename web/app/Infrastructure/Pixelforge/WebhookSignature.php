<?php

declare(strict_types=1);

namespace App\Infrastructure\Pixelforge;

/**
 * Checks the Pixelforge-Signature header of a webhook (docs/SPEC.md "Verifying signatures").
 *
 * The header is `t=<unix timestamp>,v1=<hex>`, where v1 is the HMAC-SHA256 of
 * `<timestamp>.<raw request body>` keyed with the signing secret. Pure: it receives the
 * secret and the clock, so it needs no config and no facade. It never throws.
 */
final class WebhookSignature
{
    /** Largest accepted distance in seconds between the signed timestamp and now, both ways. */
    public const TOLERANCE_SECONDS = 300;

    public static function isValid(string $payload, string $header, string $secret, int $now): bool
    {
        if ($secret === '') {
            return false;
        }

        $parts = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            $parts[$key] = $value;
        }

        $timestamp = $parts['t'] ?? '';
        $signature = $parts['v1'] ?? '';

        if ($signature === '' || ! ctype_digit($timestamp)) {
            return false;
        }

        if (abs($now - (int) $timestamp) > self::TOLERANCE_SECONDS) {
            return false;
        }

        $expected = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);

        return hash_equals($expected, $signature);
    }
}
