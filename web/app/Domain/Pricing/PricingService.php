<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\Money\Markup;
use App\Domain\Money\Money;
use InvalidArgumentException;

/**
 * Works out what a generation costs from the provider's /v1/pricing body
 * (estimate) or from the usage and rates of a finished generation (actual).
 * Integers only: no float touches money, rates or token counts.
 */
final class PricingService
{
    private const USAGE_KEYS = [
        'input_text_tokens',
        'input_image_tokens',
        'output_tokens',
        'reasoning_tokens',
    ];

    /**
     * @param  array<mixed>  $pricing  the decoded /v1/pricing body
     * @return array{cost_min: Money, cost_max: Money, price_min: Money, price_max: Money}
     */
    public function estimate(string $prompt, string $size, string $quality, int $referenceImages, array $pricing): array
    {
        if ($referenceImages < 0) {
            throw new InvalidArgumentException('The number of reference images cannot be negative.');
        }

        $charsPerToken = $this->intAt($pricing, ['tokens', 'characters_per_text_token']);
        if ($charsPerToken < 1) {
            throw new InvalidArgumentException('characters_per_text_token must be at least 1.');
        }

        // The one float read in the Domain: the provider sends the variance as 0.15.
        // It is turned into an integer percent at once (15) and never used as money.
        $variance = $this->valueAt($pricing, ['tokens', 'text_token_variance']);
        if (! is_int($variance) && ! is_float($variance)) {
            throw new InvalidArgumentException('text_token_variance must be a number.');
        }
        $percent = (int) round($variance * 100);

        $chars = mb_strlen($prompt);
        $textTokens = intdiv($chars + $charsPerToken - 1, $charsPerToken);
        $textMin = intdiv($textTokens * (100 - $percent) + 99, 100);
        $textMax = intdiv($textTokens * (100 + $percent), 100);

        $imageTokens = $referenceImages * $this->intAt($pricing, ['tokens', 'per_reference_image']);
        $outputTokens = $this->intAt($pricing, ['tokens', 'output', $quality, $size]);
        $reasoningMin = $this->intAt($pricing, ['tokens', 'reasoning', $quality, 'min']);
        $reasoningMax = $this->intAt($pricing, ['tokens', 'reasoning', $quality, 'max']);

        $rates = $this->valueAt($pricing, ['rates']);
        if (! is_array($rates)) {
            throw new InvalidArgumentException('Pricing has no rates.');
        }

        $costMin = $this->cost([
            'input_text_tokens' => $textMin,
            'input_image_tokens' => $imageTokens,
            'output_tokens' => $outputTokens,
            'reasoning_tokens' => $reasoningMin,
        ], $rates);
        $costMax = $this->cost([
            'input_text_tokens' => $textMax,
            'input_image_tokens' => $imageTokens,
            'output_tokens' => $outputTokens,
            'reasoning_tokens' => $reasoningMax,
        ], $rates);

        return [
            'cost_min' => $costMin,
            'cost_max' => $costMax,
            'price_min' => Markup::apply($costMin),
            'price_max' => Markup::apply($costMax),
        ];
    }

    /**
     * Provider cost of a finished generation. `total_tokens` is ignored.
     *
     * @param  array<mixed>  $usage  the provider's `usage` object
     * @param  array<mixed>  $rates  the provider's `rates` object (USD per 1M tokens)
     */
    public function actual(array $usage, array $rates): Money
    {
        return $this->cost($usage, $rates);
    }

    /**
     * @param  array<mixed>  $tokens
     * @param  array<mixed>  $rates
     */
    private function cost(array $tokens, array $rates): Money
    {
        $total = Money::zero();

        foreach (self::USAGE_KEYS as $key) {
            $count = $tokens[$key] ?? null;
            if (! is_int($count) || $count < 0) {
                throw new InvalidArgumentException("Usage key {$key} must be a non-negative integer.");
            }

            $rate = $rates[$key] ?? null;
            if (! is_string($rate)) {
                throw new InvalidArgumentException("Rate {$key} must be a string.");
            }

            $total = $total->plus(Money::fromNanodollars($this->nanodollarsPerToken($rate))->times($count));
        }

        return $total;
    }

    /**
     * USD per 1M tokens as a decimal string to integer nanodollars per token:
     * "12.50" -> 12500, "5" -> 5000, "0.001" -> 1. One USD per 1M tokens is
     * 1000 nanodollars per token, so the string is read as digits and times 1000.
     */
    private function nanodollarsPerToken(string $rate): int
    {
        if (preg_match('/^[0-9]+(\.[0-9]+)?$/', $rate) !== 1) {
            throw new InvalidArgumentException("Rate {$rate} is not a decimal number.");
        }

        $parts = explode('.', $rate);
        $whole = $parts[0];
        $fraction = rtrim($parts[1] ?? '', '0');

        if (strlen($fraction) > 3) {
            throw new InvalidArgumentException("Rate {$rate} is not an exact number of nanodollars per token.");
        }

        return (int) $whole * 1000 + (int) str_pad($fraction, 3, '0');
    }

    /**
     * @param  array<mixed>  $data
     * @param  list<string>  $path
     */
    private function valueAt(array $data, array $path): mixed
    {
        $value = $data;
        foreach ($path as $key) {
            if (! is_array($value) || ! array_key_exists($key, $value)) {
                throw new InvalidArgumentException('Pricing is missing '.implode('.', $path).'.');
            }
            $value = $value[$key];
        }

        return $value;
    }

    /**
     * @param  array<mixed>  $data
     * @param  list<string>  $path
     */
    private function intAt(array $data, array $path): int
    {
        $value = $this->valueAt($data, $path);
        if (! is_int($value) || $value < 0) {
            throw new InvalidArgumentException('Pricing '.implode('.', $path).' must be a non-negative integer.');
        }

        return $value;
    }
}
