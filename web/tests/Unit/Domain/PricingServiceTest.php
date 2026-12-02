<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Pricing\PricingService;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PricingServiceTest extends TestCase
{
    /** @var array<mixed> */
    private array $pricing;

    /** @var array<string, string> */
    private array $rates = [
        'input_text_tokens' => '5.00',
        'input_image_tokens' => '10.00',
        'output_tokens' => '40.00',
        'reasoning_tokens' => '12.50',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $json = file_get_contents(__DIR__.'/../../Fixtures/pixelforge_pricing.json');
        $this->assertIsString($json);
        $decoded = json_decode($json, true);
        $this->assertIsArray($decoded);
        $this->pricing = $decoded;
    }

    public function test_estimate_matches_the_docs_worked_example(): void
    {
        $estimate = (new PricingService)->estimate(str_repeat('a', 400), '1536x1024', 'high', 2, $this->pricing);

        $this->assertSame(286225000, $estimate['cost_min']->nanodollars);
        $this->assertSame(373875000, $estimate['cost_max']->nanodollars);
        $this->assertSame(357781250, $estimate['price_min']->nanodollars);
        $this->assertSame(467343750, $estimate['price_max']->nanodollars);
    }

    public function test_text_token_bounds_round_inward(): void
    {
        // 28 chars = 7 tokens; -15% = 5.95 rounds up to 6, +15% = 8.05 rounds down to 8.
        $estimate = (new PricingService)->estimate(str_repeat('a', 28), '1024x1024', 'low', 0, $this->pricing);

        // output 280 * 40000 = 11,200,000; text 6 or 8 * 5000; reasoning 0 or 500 * 12500.
        $this->assertSame(11230000, $estimate['cost_min']->nanodollars);
        $this->assertSame(17490000, $estimate['cost_max']->nanodollars);
    }

    public function test_prompt_length_counts_unicode_characters(): void
    {
        // Four emoji are 16 bytes but 4 characters: 1 text token.
        $estimate = (new PricingService)->estimate('😀😀😀😀', '1024x1024', 'low', 0, $this->pricing);

        $this->assertSame(11205000, $estimate['cost_min']->nanodollars);
        $this->assertSame(17455000, $estimate['cost_max']->nanodollars);
    }

    public function test_empty_prompt_has_zero_text_tokens(): void
    {
        $estimate = (new PricingService)->estimate('', '1024x1024', 'low', 0, $this->pricing);

        $this->assertSame(11200000, $estimate['cost_min']->nanodollars);
        $this->assertSame(17450000, $estimate['cost_max']->nanodollars);
    }

    public function test_actual_matches_the_docs_succeeded_example(): void
    {
        $usage = [
            'input_text_tokens' => 12,
            'input_image_tokens' => 765,
            'output_tokens' => 6450,
            'reasoning_tokens' => 3184,
            'total_tokens' => 10411,
        ];

        $this->assertSame(305510000, (new PricingService)->actual($usage, $this->rates)->nanodollars);
    }

    public function test_actual_matches_the_docs_usage_day(): void
    {
        $usage = [
            'input_text_tokens' => 41,
            'input_image_tokens' => 0,
            'output_tokens' => 3300,
            'reasoning_tokens' => 2950,
        ];

        $this->assertSame(169080000, (new PricingService)->actual($usage, $this->rates)->nanodollars);
    }

    public function test_rate_with_more_than_three_decimals_is_rejected(): void
    {
        $usage = ['input_text_tokens' => 1, 'input_image_tokens' => 0, 'output_tokens' => 0, 'reasoning_tokens' => 0];

        $ok = (new PricingService)->actual($usage, ['input_text_tokens' => '5.0000'] + $this->rates);
        $this->assertSame(5000, $ok->nanodollars);

        $this->expectException(InvalidArgumentException::class);
        (new PricingService)->actual($usage, ['input_text_tokens' => '5.0001'] + $this->rates);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function unknownSizeOrQuality(): array
    {
        return [
            'unknown size' => ['512x512', 'low'],
            'unknown quality' => ['1024x1024', 'ultra'],
        ];
    }

    #[DataProvider('unknownSizeOrQuality')]
    public function test_unknown_size_or_quality_is_rejected(string $size, string $quality): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new PricingService)->estimate('a prompt', $size, $quality, 0, $this->pricing);
    }

    public function test_missing_usage_key_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new PricingService)->actual(['input_text_tokens' => 1, 'output_tokens' => 1, 'reasoning_tokens' => 1], $this->rates);
    }
}
