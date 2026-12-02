<?php

declare(strict_types=1);

namespace Tests\Feature\Pixelforge;

use App\Application\ImageProvider;
use App\Infrastructure\Pixelforge\Exceptions\Overloaded;
use App\Infrastructure\Pixelforge\PixelforgeClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PixelforgePricingTest extends TestCase
{
    private const BASE_URL = 'https://pixelforge.test/v1';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.pixelforge.key', 'test-pixelforge-key');
        config()->set('services.pixelforge.base_url', self::BASE_URL);
    }

    public function test_get_pricing_returns_the_decoded_body(): void
    {
        Http::fake([self::BASE_URL.'/pricing' => Http::response(['object' => 'pricing', 'currency' => 'usd'], 200)]);

        $pricing = (new PixelforgeClient)->getPricing();

        $this->assertSame(['object' => 'pricing', 'currency' => 'usd'], $pricing);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && $request->url() === self::BASE_URL.'/pricing');
    }

    public function test_get_pricing_sends_no_authorization_header(): void
    {
        config()->set('services.pixelforge.key', null);
        Http::fake([self::BASE_URL.'/pricing' => Http::response(['object' => 'pricing'], 200)]);

        (new PixelforgeClient)->getPricing();

        Http::assertSent(fn (Request $request): bool => ! $request->hasHeader('Authorization'));
    }

    public function test_get_pricing_maps_503_to_overloaded(): void
    {
        Http::fake([self::BASE_URL.'/pricing' => Http::response(
            ['error' => ['type' => 'api_error', 'code' => 'overloaded', 'message' => 'Busy']],
            503,
            ['Retry-After' => '2'],
        )]);

        try {
            (new PixelforgeClient)->getPricing();
            $this->fail('Expected an Overloaded exception');
        } catch (Overloaded $e) {
            $this->assertSame(503, $e->status);
            $this->assertSame(2, $e->retryAfter);
        }
    }

    public function test_container_resolves_image_provider_to_the_client(): void
    {
        $this->assertInstanceOf(PixelforgeClient::class, app(ImageProvider::class));
    }
}
