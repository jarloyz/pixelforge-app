<?php

declare(strict_types=1);

namespace Tests\Feature\Pixelforge;

use App\Infrastructure\Pixelforge\Exceptions\ConcurrencyLimited;
use App\Infrastructure\Pixelforge\Exceptions\ContentPolicy;
use App\Infrastructure\Pixelforge\Exceptions\DailyLimit;
use App\Infrastructure\Pixelforge\Exceptions\Overloaded;
use App\Infrastructure\Pixelforge\Exceptions\PixelforgeError;
use App\Infrastructure\Pixelforge\Exceptions\RateLimited;
use App\Infrastructure\Pixelforge\Exceptions\Validation;
use App\Infrastructure\Pixelforge\PixelforgeClient;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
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

    /**
     * @return array<string, array{int, string}>
     */
    public static function nonJsonErrorBodies(): array
    {
        return [
            '500 html' => [500, '<html>oops</html>'],
            '502 empty' => [502, ''],
        ];
    }

    #[DataProvider('nonJsonErrorBodies')]
    public function test_non_json_error_body_gives_null_code_and_fixed_message(int $status, string $rawBody): void
    {
        Http::fake(['*' => Http::response($rawBody, $status)]);

        try {
            (new PixelforgeClient)->getGeneration('gen_1');
            $this->fail('PixelforgeError was not thrown');
        } catch (PixelforgeError $e) {
            $this->assertSame(PixelforgeError::class, $e::class);
            $this->assertSame($status, $e->status);
            $this->assertNull($e->providerCode);
            $this->assertSame('Pixelforge request failed (HTTP '.$status.')', $e->getMessage());
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function oddErrorShapes(): array
    {
        return [
            'error is a string' => ['{"error":"boom"}'],
            'error is null' => ['{"error":null}'],
            'error is a list' => ['{"error":[1,2]}'],
            'body is a list' => ['[1,2]'],
            'body is a string' => ['"boom"'],
            'code and message of wrong type' => ['{"error":{"code":123,"message":["x"]}}'],
        ];
    }

    #[DataProvider('oddErrorShapes')]
    public function test_error_body_of_any_json_shape_gives_a_plain_pixelforge_error(string $rawBody): void
    {
        Http::fake(['*' => Http::response($rawBody, 500)]);

        try {
            (new PixelforgeClient)->getGeneration('gen_1');
            $this->fail('PixelforgeError was not thrown');
        } catch (PixelforgeError $e) {
            $this->assertSame(PixelforgeError::class, $e::class);
            $this->assertSame(500, $e->status);
            $this->assertNull($e->providerCode);
            $this->assertSame('Pixelforge request failed (HTTP 500)', $e->getMessage());
        }
    }

    public function test_timeout_throws_a_pixelforge_error_with_the_fixed_message(): void
    {
        Http::fake(function (): never {
            throw new ConnectionException('cURL error 28: Operation timed out');
        });

        try {
            (new PixelforgeClient)->getGeneration('gen_1');
            $this->fail('PixelforgeError was not thrown');
        } catch (PixelforgeError $e) {
            $this->assertSame(PixelforgeError::class, $e::class);
            $this->assertSame('Pixelforge connection failed', $e->getMessage());
            $this->assertNull($e->status);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function transportExceptions(): array
    {
        return [
            'guzzle transfer exception' => ['transfer'],
            'http client exception' => ['http client'],
        ];
    }

    #[DataProvider('transportExceptions')]
    public function test_other_transport_exceptions_throw_a_pixelforge_error(string $kind): void
    {
        Http::fake(function (Request $request) use ($kind): never {
            throw $kind === 'transfer'
                ? new TransferException('boom for '.self::KEY, $request->toPsrRequest())
                : new HttpClientException('boom for '.self::KEY);
        });

        try {
            (new PixelforgeClient)->getGeneration('gen_1');
            $this->fail('PixelforgeError was not thrown');
        } catch (PixelforgeError $e) {
            $this->assertSame(PixelforgeError::class, $e::class);
            $this->assertSame('Pixelforge connection failed', $e->getMessage());
            $this->assertNull($e->status);
            $this->assertNull($e->getPrevious());
        }
    }

    public function test_stray_request_exception_is_not_converted(): void
    {
        Http::fake(['https://other.test/*' => Http::response('{}', 200)]);

        $this->expectException(StrayRequestException::class);

        (new PixelforgeClient)->getGeneration('gen_1');
    }

    public function test_redirects_are_not_followed(): void
    {
        $options = [];
        Http::fake(function (Request $request, array $guzzleOptions) use (&$options) {
            $options = $guzzleOptions;

            return Http::response('', 302, ['Location' => 'https://evil.test/steal']);
        });

        try {
            (new PixelforgeClient)->getGeneration('gen_1');
            $this->fail('PixelforgeError was not thrown');
        } catch (PixelforgeError $e) {
            $this->assertSame(302, $e->status);
        }

        $this->assertCount(1, Http::recorded());
        $this->assertFalse($options['allow_redirects']);
        $this->assertNotFalse($options['verify'] ?? true);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unusableIds(): array
    {
        return [
            'empty' => [''],
            'dot' => ['.'],
            'two dots' => ['..'],
        ];
    }

    #[DataProvider('unusableIds')]
    public function test_get_generation_rejects_unusable_ids(string $id): void
    {
        Http::fake(['*' => Http::response($this->generation(), 200)]);

        try {
            (new PixelforgeClient)->getGeneration($id);
            $this->fail('PixelforgeError was not thrown');
        } catch (PixelforgeError $e) {
            $this->assertSame(PixelforgeError::class, $e::class);
            $this->assertSame('Pixelforge generation id is not valid', $e->getMessage());
            $this->assertNull($e->status);
            $this->assertNull($e->providerCode);
        }

        Http::assertNothingSent();
    }

    public function test_create_generation_rejects_an_empty_idempotency_key(): void
    {
        Http::fake(['*' => Http::response($this->generation(), 200)]);

        try {
            (new PixelforgeClient)->createGeneration(['prompt' => 'a cat'], '');
            $this->fail('PixelforgeError was not thrown');
        } catch (PixelforgeError $e) {
            $this->assertSame(PixelforgeError::class, $e::class);
            $this->assertSame('Pixelforge idempotency key is not valid', $e->getMessage());
            $this->assertNull($e->status);
            $this->assertNull($e->providerCode);
        }

        Http::assertNothingSent();
    }

    /**
     * @return array<string, array{string|null}>
     */
    public static function unsetKeys(): array
    {
        return [
            'null' => [null],
            'empty string' => [''],
        ];
    }

    #[DataProvider('unsetKeys')]
    public function test_missing_api_key_still_throws_a_pixelforge_error(?string $key): void
    {
        config()->set('services.pixelforge.key', $key);
        Http::fake(['*' => Http::response($this->generation(), 202)]);

        try {
            (new PixelforgeClient)->createGeneration(['prompt' => 'x'], 'uuid-123');
            $this->fail('PixelforgeError was not thrown');
        } catch (PixelforgeError $e) {
            $this->assertSame(PixelforgeError::class, $e::class);
            $this->assertSame('Pixelforge API key is not configured', $e->getMessage());
            $this->assertNull($e->status);
            $this->assertNull($e->providerCode);
        }

        Http::assertNothingSent();
    }

    public function test_base_url_trailing_slash_is_ignored(): void
    {
        config()->set('services.pixelforge.base_url', self::BASE_URL.'/');
        Http::fake(['*' => Http::response($this->generation(), 200)]);

        (new PixelforgeClient)->getGeneration('gen_1');

        Http::assertSent(function (Request $request): bool {
            return $request->url() === self::BASE_URL.'/generations/gen_1';
        });
    }

    public function test_client_writes_no_log_line(): void
    {
        Log::spy();
        Http::fake(['*' => Http::sequence()
            ->push($this->generation(), 200)
            ->push(['error' => ['code' => 'x', 'message' => 'm']], 500)]);

        $client = new PixelforgeClient;
        $client->getGeneration('gen_1');

        try {
            $client->getGeneration('gen_1');
            $this->fail('PixelforgeError was not thrown');
        } catch (PixelforgeError $e) {
            $this->assertSame(500, $e->status);
        }

        Log::shouldNotHaveReceived('log');
        foreach (['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'] as $level) {
            Log::shouldNotHaveReceived($level);
        }
    }

    /**
     * An error body shaped as docs/SPEC.md.
     *
     * @param  array<string, mixed>  $extra
     * @return array{error: array<string, mixed>}
     */
    private function errorBody(string $code, string $message = 'Provider message', array $extra = []): array
    {
        return ['error' => array_merge(['type' => 'x', 'code' => $code, 'message' => $message], $extra)];
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function fakeError(int $status, string $code, array $headers = []): void
    {
        Http::fake(['*' => Http::response($this->errorBody($code), $status, $headers)]);
    }

    private function catchError(): PixelforgeError
    {
        try {
            (new PixelforgeClient)->getGeneration('gen_1');
        } catch (PixelforgeError $e) {
            return $e;
        }

        $this->fail('PixelforgeError was not thrown');
    }

    public function test_rate_limit_exceeded_throws_rate_limited_with_retry_after(): void
    {
        $this->fakeError(429, 'rate_limit_exceeded', ['Retry-After' => '7']);

        $e = $this->catchError();

        $this->assertSame(RateLimited::class, $e::class);
        $this->assertSame(7, $e->retryAfter);
        $this->assertSame(429, $e->status);
        $this->assertSame('rate_limit_exceeded', $e->providerCode);
    }

    public function test_concurrency_limit_exceeded_throws_concurrency_limited(): void
    {
        $this->fakeError(429, 'concurrency_limit_exceeded', ['Retry-After' => '5']);

        $e = $this->catchError();

        $this->assertSame(ConcurrencyLimited::class, $e::class);
        $this->assertNotInstanceOf(RateLimited::class, $e);
        $this->assertSame(5, $e->retryAfter);
    }

    public function test_daily_limit_exceeded_throws_daily_limit(): void
    {
        $this->fakeError(429, 'daily_limit_exceeded');

        $e = $this->catchError();

        $this->assertSame(DailyLimit::class, $e::class);
        $this->assertSame(429, $e->status);
    }

    public function test_overloaded_throws_overloaded_with_retry_after(): void
    {
        $this->fakeError(503, 'overloaded', ['Retry-After' => '2']);

        $e = $this->catchError();

        $this->assertSame(Overloaded::class, $e::class);
        $this->assertSame(2, $e->retryAfter);
        $this->assertSame(503, $e->status);
    }

    /**
     * @return array<string, array{int, string, class-string<PixelforgeError>, string|null, int|null}>
     */
    public static function retryAfterValues(): array
    {
        $codes = [
            ['rate_limit_exceeded', 429, RateLimited::class],
            ['concurrency_limit_exceeded', 429, ConcurrencyLimited::class],
            ['overloaded', 503, Overloaded::class],
        ];
        $values = [
            "'7'" => ['7', 7],
            "'0'" => ['0', 0],
            "'007'" => ['007', 7],
            'missing' => [null, null],
            'empty' => ['', null],
            "'-1'" => ['-1', null],
            "'+5'" => ['+5', null],
            "'1.5'" => ['1.5', null],
            "'7s'" => ['7s', null],
            'http date' => ['Wed, 21 Oct 2026 07:28:00 GMT', null],
        ];

        $rows = [];
        foreach ($codes as [$code, $status, $class]) {
            foreach ($values as $label => [$header, $expected]) {
                $rows["{$code} {$label}"] = [$status, $code, $class, $header, $expected];
            }
        }

        return $rows;
    }

    /**
     * @param  class-string<PixelforgeError>  $class
     */
    #[DataProvider('retryAfterValues')]
    public function test_retry_after_is_an_integer_only_when_digits_only(int $status, string $code, string $class, ?string $header, ?int $expected): void
    {
        $this->fakeError($status, $code, $header === null ? [] : ['Retry-After' => $header]);

        $e = $this->catchError();

        $this->assertSame($class, $e::class);
        $this->assertSame($expected, $e->retryAfter);
    }

    public function test_huge_retry_after_is_a_positive_integer(): void
    {
        $this->fakeError(429, 'rate_limit_exceeded', ['Retry-After' => '99999999999999999999']);

        $e = $this->catchError();

        $this->assertSame(RateLimited::class, $e::class);
        $this->assertTrue(is_int($e->retryAfter));
        $this->assertGreaterThan(0, $e->retryAfter);
    }

    public function test_validation_failed_exposes_param_and_errors(): void
    {
        $errors = ['size' => ['The size must be one of: 1024x1024, 1536x1024, 1024x1536.']];
        Http::fake(['*' => Http::response($this->errorBody(
            'validation_failed',
            'The selected size is invalid.',
            ['type' => 'invalid_request_error', 'param' => 'size', 'errors' => $errors],
        ), 422)]);

        $e = $this->catchError();

        $this->assertSame(Validation::class, $e::class);
        $this->assertSame('size', $e->param);
        $this->assertSame($errors, $e->errors);
        $this->assertSame(422, $e->status);
        $this->assertSame('The selected size is invalid.', $e->getMessage());
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function validationWithoutDetails(): array
    {
        return [
            'both absent' => [[]],
            'param is a number' => [['param' => 12]],
            'errors is a string' => [['errors' => 'bad']],
            'errors is null' => [['errors' => null]],
        ];
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    #[DataProvider('validationWithoutDetails')]
    public function test_validation_failed_without_param_or_errors_uses_defaults(array $extra): void
    {
        Http::fake(['*' => Http::response($this->errorBody('validation_failed', 'Invalid.', $extra), 422)]);

        $e = $this->catchError();

        $this->assertSame(Validation::class, $e::class);
        $this->assertNull($e->param);
        $this->assertSame([], $e->errors);
        $this->assertSame('Invalid.', $e->getMessage());
    }

    public function test_content_policy_violation_throws_content_policy(): void
    {
        $this->fakeError(400, 'content_policy_violation');

        $e = $this->catchError();

        $this->assertSame(ContentPolicy::class, $e::class);
        $this->assertSame(400, $e->status);
    }

    /**
     * @return array<string, array{int, string, class-string<PixelforgeError>, bool}>
     */
    public static function mappedCodes(): array
    {
        return [
            'rate_limit_exceeded' => [429, 'rate_limit_exceeded', RateLimited::class, true],
            'concurrency_limit_exceeded' => [429, 'concurrency_limit_exceeded', ConcurrencyLimited::class, false],
            'daily_limit_exceeded' => [429, 'daily_limit_exceeded', DailyLimit::class, true],
            'overloaded' => [503, 'overloaded', Overloaded::class, false],
            'validation_failed' => [422, 'validation_failed', Validation::class, true],
            'content_policy_violation' => [400, 'content_policy_violation', ContentPolicy::class, false],
        ];
    }

    /**
     * Runs the call through getGeneration or createGeneration, so both entry points are covered.
     */
    private function callAndCatch(bool $viaGet): PixelforgeError
    {
        try {
            $viaGet
                ? (new PixelforgeClient)->getGeneration('gen_1')
                : (new PixelforgeClient)->createGeneration(['prompt' => 'x'], 'uuid-123');
        } catch (PixelforgeError $e) {
            return $e;
        }

        $this->fail('PixelforgeError was not thrown');
    }

    /**
     * @param  class-string<PixelforgeError>  $class
     */
    #[DataProvider('mappedCodes')]
    public function test_typed_errors_expose_status_code_and_message(int $status, string $code, string $class, bool $viaGet): void
    {
        Http::fake(['*' => Http::response($this->errorBody($code, 'Message for '.$code), $status)]);

        $e = $this->callAndCatch($viaGet);

        $this->assertSame($class, $e::class);
        $this->assertInstanceOf(PixelforgeError::class, $e);
        $this->assertSame($status, $e->status);
        $this->assertSame($code, $e->providerCode);
        $this->assertSame('Message for '.$code, $e->getMessage());
    }

    /**
     * @return array<string, array{int, string, string}>
     */
    public static function unknownCodes(): array
    {
        return [
            '429 some_new_limit' => [429, 'some_new_limit', '{"error":{"code":"some_new_limit","message":"m"}}'],
            '503 maintenance' => [503, 'maintenance', '{"error":{"code":"maintenance","message":"m"}}'],
            '503 html' => [503, '', '<html>down</html>'],
        ];
    }

    #[DataProvider('unknownCodes')]
    public function test_errors_are_chosen_by_code_not_by_status(int $status, string $code, string $rawBody): void
    {
        Http::fake(['*' => Http::response($rawBody, $status, ['Retry-After' => '3'])]);

        $e = $this->catchError();

        $this->assertSame(PixelforgeError::class, $e::class);
        $this->assertSame($status, $e->status);
        $this->assertSame($code === '' ? null : $code, $e->providerCode);
    }

    /**
     * @param  class-string<PixelforgeError>  $class
     */
    #[DataProvider('mappedCodes')]
    public function test_typed_failures_send_exactly_one_request(int $status, string $code, string $class, bool $viaGet): void
    {
        $this->fakeError($status, $code, ['Retry-After' => '1']);

        $e = $this->callAndCatch($viaGet);

        $this->assertSame($class, $e::class);
        $this->assertCount(1, Http::recorded());
    }

    public function test_typed_error_message_never_contains_the_api_key(): void
    {
        Http::fake(['*' => Http::response(
            $this->errorBody('rate_limit_exceeded', 'Slow down '.self::KEY.' now'),
            429,
            ['Retry-After' => '7'],
        )]);

        $e = $this->catchError();

        $this->assertSame(RateLimited::class, $e::class);
        $this->assertSame('Slow down [redacted] now', $e->getMessage());
        $this->assertStringNotContainsString(self::KEY, $e->getMessage());
        $this->assertStringNotContainsString(self::KEY, print_r($e->getTrace(), true));
        $this->assertNull($e->getPrevious());
    }
}
