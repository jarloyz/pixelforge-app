<?php

declare(strict_types=1);

namespace Tests\Feature\Pixelforge;

use App\Infrastructure\Pixelforge\Exceptions\PixelforgeError;
use App\Infrastructure\Pixelforge\PixelforgeClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PixelforgeClientTest extends TestCase
{
    private const KEY = 'test-pixelforge-key';

    private const BASE_URL = 'https://pixelforge.test/v1';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        config()->set('services.pixelforge.key', self::KEY);
        config()->set('services.pixelforge.base_url', self::BASE_URL);
    }

    /**
     * The generation object of docs/SPEC.md (queued, as returned by the create call).
     *
     * @return array<string, mixed>
     */
    private function generation(): array
    {
        return [
            'id' => 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K',
            'object' => 'generation',
            'status' => 'queued',
            'prompt' => 'A lighthouse on a cliff at dawn, oil painting',
            'size' => '1536x1024',
            'quality' => 'high',
            'reference_images' => ['https://example.com/style.png'],
            'metadata' => ['order_id' => '1042'],
            'image_url' => null,
            'image_url_expires_at' => null,
            'usage' => null,
            'rates' => [
                'input_text_tokens' => '5.00',
                'input_image_tokens' => '10.00',
                'output_tokens' => '40.00',
                'reasoning_tokens' => '12.50',
            ],
            'error' => null,
            'created_at' => '2026-11-04T14:03:11Z',
            'started_at' => null,
            'completed_at' => null,
        ];
    }

    public function test_create_generation_posts_parameters_with_bearer_and_idempotency_key(): void
    {
        Http::fake(['*' => Http::response($this->generation(), 202)]);

        $parameters = [
            'prompt' => 'A lighthouse on a cliff at dawn, oil painting',
            'size' => '1536x1024',
            'quality' => 'high',
            'reference_images' => ['https://example.com/style.png'],
            'metadata' => ['order_id' => '1042', 'local_id' => 'abc'],
        ];

        (new PixelforgeClient)->createGeneration($parameters, 'uuid-123');

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) use ($parameters): bool {
            return $request->method() === 'POST'
                && $request->url() === self::BASE_URL.'/generations'
                && $request->header('Authorization') === ['Bearer '.self::KEY]
                && $request->header('Accept') === ['application/json']
                && $request->header('Idempotency-Key') === ['uuid-123']
                && $request->data() === $parameters;
        });
    }

    public function test_create_generation_returns_the_decoded_body_unchanged(): void
    {
        Http::fake(['*' => Http::response($this->generation(), 202)]);

        $result = (new PixelforgeClient)->createGeneration(['prompt' => 'x'], 'uuid-123');

        $this->assertSame($this->generation(), $result);
    }

    public function test_get_generation_sends_one_get_with_bearer(): void
    {
        $body = $this->generation();
        $body['status'] = 'processing';
        Http::fake(['*' => Http::response($body, 200)]);

        $result = (new PixelforgeClient)->getGeneration('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K');

        $this->assertSame($body, $result);
        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            return $request->method() === 'GET'
                && $request->url() === self::BASE_URL.'/generations/gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K'
                && $request->header('Authorization') === ['Bearer '.self::KEY];
        });
    }

    public function test_get_generation_encodes_the_id_in_the_path(): void
    {
        Http::fake(['*' => Http::response($this->generation(), 200)]);

        (new PixelforgeClient)->getGeneration('gen_1/../x');

        Http::assertSent(function (Request $request): bool {
            return $request->url() === self::BASE_URL.'/generations/gen_1%2F..%2Fx';
        });
    }

    public function test_rates_stay_decimal_strings(): void
    {
        $json = '{"id":"gen_1","rates":{"input_text_tokens":"12.50","input_image_tokens":"12.50","output_tokens":"12.50","reasoning_tokens":"12.50"}}';
        Http::fake(['*' => Http::response($json, 200, ['Content-Type' => 'application/json'])]);

        $rates = (new PixelforgeClient)->getGeneration('gen_1')['rates'];

        foreach (['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'] as $key) {
            $this->assertSame('12.50', $rates[$key]);
        }
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function providerErrors(): array
    {
        return [
            '401 invalid_api_key' => [401, 'invalid_api_key'],
            '404 not_found' => [404, 'not_found'],
            '409 idempotency_key_reused' => [409, 'idempotency_key_reused'],
            '418 some_new_code' => [418, 'some_new_code'],
            '500 internal_error' => [500, 'internal_error'],
        ];
    }

    #[DataProvider('providerErrors')]
    public function test_unmapped_code_throws_a_plain_pixelforge_error(int $status, string $code): void
    {
        Http::fake(['*' => Http::response([
            'error' => ['type' => 'x', 'code' => $code, 'message' => 'Message for '.$code],
        ], $status)]);

        try {
            (new PixelforgeClient)->getGeneration('gen_1');
            $this->fail('PixelforgeError was not thrown');
        } catch (PixelforgeError $e) {
            $this->assertSame(PixelforgeError::class, $e::class);
            $this->assertSame($status, $e->status);
            $this->assertSame($code, $e->providerCode);
            $this->assertSame('Message for '.$code, $e->getMessage());
        }
    }

    public function test_error_without_a_provider_body_uses_a_generic_message(): void
    {
        Http::fake(['*' => Http::response('<html>bad gateway</html>', 502)]);

        try {
            (new PixelforgeClient)->getGeneration('gen_1');
            $this->fail('PixelforgeError was not thrown');
        } catch (PixelforgeError $e) {
            $this->assertSame(502, $e->status);
            $this->assertNull($e->providerCode);
            $this->assertSame('Pixelforge request failed (HTTP 502)', $e->getMessage());
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nonObjectBodies(): array
    {
        return [
            'empty' => [''],
            'html' => ['<html>ok</html>'],
            'json string' => ['"ok"'],
            'number' => ['42'],
            'null' => ['null'],
            'empty list' => ['[]'],
            'list' => ['[1,2]'],
            'broken json' => ['{broken'],
        ];
    }

    #[DataProvider('nonObjectBodies')]
    public function test_success_with_non_object_body_throws_a_plain_pixelforge_error(string $rawBody): void
    {
        Http::fake(['*' => Http::response($rawBody, 200)]);

        try {
            (new PixelforgeClient)->getGeneration('gen_1');
            $this->fail('PixelforgeError was not thrown');
        } catch (PixelforgeError $e) {
            $this->assertSame(PixelforgeError::class, $e::class);
            $this->assertSame(200, $e->status);
            $this->assertNull($e->providerCode);
            $this->assertSame('Pixelforge returned an unexpected response body (HTTP 200)', $e->getMessage());
        }
    }

    public function test_success_with_empty_object_returns_an_empty_array(): void
    {
        Http::fake(['*' => Http::response('{}', 200)]);

        $this->assertSame([], (new PixelforgeClient)->getGeneration('gen_1'));
    }

    public function test_connection_failure_throws_a_pixelforge_error(): void
    {
        Http::fake(['*' => Http::failedConnection()]);

        try {
            (new PixelforgeClient)->getGeneration('gen_1');
            $this->fail('PixelforgeError was not thrown');
        } catch (PixelforgeError $e) {
            $this->assertSame(PixelforgeError::class, $e::class);
            $this->assertSame('Pixelforge connection failed', $e->getMessage());
            $this->assertNull($e->status);
            $this->assertNull($e->providerCode);
        }
    }

    /**
     * Fakes are built inside the tests: the Http facade is not available while PHPUnit runs data providers.
     */
    private function failureFake(string $scenario): mixed
    {
        return match ($scenario) {
            'http error' => Http::response(['error' => ['code' => 'invalid_api_key', 'message' => 'm']], 500),
            'non-object 2xx' => Http::response('[]', 200),
            default => Http::failedConnection('cURL error 7 for '.self::KEY),
        };
    }

    /**
     * @return array<string, array{string}>
     */
    public static function failureScenarios(): array
    {
        return [
            'http error' => ['http error'],
            'non-object 2xx' => ['non-object 2xx'],
            'connection failure' => ['connection failure'],
        ];
    }

    #[DataProvider('failureScenarios')]
    public function test_failures_send_exactly_one_request(string $scenario): void
    {
        Http::fake(['*' => $this->failureFake($scenario)]);

        try {
            (new PixelforgeClient)->createGeneration(['prompt' => 'x'], 'uuid-123');
            $this->fail("PixelforgeError was not thrown for {$scenario}");
        } catch (PixelforgeError) {
            // expected
        }

        $this->assertCount(1, Http::recorded(), $scenario.' must send exactly one request');
    }

    /**
     * @return array<string, array{string, int|null, string}>
     */
    public static function messageScenarios(): array
    {
        return [
            'http error' => ['http error', 401, 'The key [redacted] is revoked.'],
            'connection failure' => ['connection failure', null, 'Pixelforge connection failed'],
        ];
    }

    #[DataProvider('messageScenarios')]
    public function test_exception_message_never_contains_the_api_key(string $scenario, ?int $expectedStatus, string $expectedMessage): void
    {
        $fake = $scenario === 'http error'
            ? Http::response(['error' => ['code' => 'invalid_api_key', 'message' => 'The key '.self::KEY.' is revoked.']], 401)
            : Http::failedConnection('cURL error 7 for '.self::KEY);
        Http::fake(['*' => $fake]);

        try {
            (new PixelforgeClient)->getGeneration('gen_1');
            $this->fail('PixelforgeError was not thrown');
        } catch (PixelforgeError $e) {
            $this->assertSame($expectedStatus, $e->status);
            $this->assertStringNotContainsString(self::KEY, $e->getMessage());
            $this->assertSame($expectedMessage, $e->getMessage());
        }
    }

    /**
     * @return array<string, array{string, int|null}>
     */
    public static function traceScenarios(): array
    {
        return [
            'http error' => ['http error', 500],
            'connection failure' => ['connection failure', null],
        ];
    }

    #[DataProvider('traceScenarios')]
    public function test_exception_trace_never_contains_the_api_key(string $scenario, ?int $expectedStatus): void
    {
        Http::fake(['*' => $this->failureFake($scenario)]);

        try {
            (new PixelforgeClient)->getGeneration('gen_1');
            $this->fail('PixelforgeError was not thrown');
        } catch (PixelforgeError $e) {
            $this->assertSame($expectedStatus, $e->status);
            $this->assertStringNotContainsString(self::KEY, print_r($e->getTrace(), true));
            $this->assertNull($e->getPrevious());
        }
    }

    public function test_requests_use_fixed_timeouts(): void
    {
        $options = [];
        Http::fake(function (Request $request, array $guzzleOptions) use (&$options) {
            $options = $guzzleOptions;

            return Http::response($this->generation(), 200);
        });

        (new PixelforgeClient)->getGeneration('gen_1');

        $this->assertEquals(5, $options['connect_timeout']);
        $this->assertEquals(15, $options['timeout']);
    }
}
