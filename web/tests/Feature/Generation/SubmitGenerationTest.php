<?php

declare(strict_types=1);

namespace Tests\Feature\Generation;

use App\Application\ImageProvider;
use App\Application\SubmitGeneration;
use App\Domain\Generation\GenerationStatus;
use App\Infrastructure\Persistence\Generation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use Throwable;

class SubmitGenerationTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://pixelforge.test/v1/generations';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.pixelforge.key', 'test-pixelforge-key');
        config()->set('services.pixelforge.base_url', 'https://pixelforge.test/v1');
    }

    /**
     * The 202 object of docs/SPEC.md.
     *
     * @return array<string, mixed>
     */
    private function accepted(): array
    {
        return [
            'id' => 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K',
            'object' => 'generation',
            'status' => 'queued',
            'rates' => [
                'input_text_tokens' => '5.00',
                'input_image_tokens' => '10.00',
                'output_tokens' => '40.00',
                'reasoning_tokens' => '12.50',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function error(string $code, string $message = 'Provider message'): array
    {
        return ['error' => ['type' => 'x_error', 'code' => $code, 'message' => $message]];
    }

    private function submit(Generation $generation, int $attempt = 1): void
    {
        (new SubmitGeneration($generation->id, $attempt))->handle(app(ImageProvider::class));
    }

    public function test_sends_idempotency_key_and_local_id_and_stores_provider_id_and_rates(): void
    {
        Http::fake([self::URL => Http::response($this->accepted(), 202)]);
        $generation = Generation::factory()->create(['reference_images' => ['https://example.com/a.png']]);

        $this->submit($generation);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->header('Idempotency-Key') === [$generation->id]
            && $request->data() === [
                'prompt' => 'A lighthouse at dawn',
                'size' => '1024x1024',
                'quality' => 'medium',
                'metadata' => ['local_id' => $generation->id],
                'reference_images' => ['https://example.com/a.png'],
            ]);

        $generation->refresh();
        $this->assertSame('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K', $generation->provider_id);
        $this->assertSame($this->accepted()['rates'], $generation->rates);
        $this->assertSame(GenerationStatus::Queued, $generation->status);
    }

    public function test_omits_reference_images_when_there_are_none(): void
    {
        Http::fake([self::URL => Http::response($this->accepted(), 202)]);
        $generation = Generation::factory()->create(['reference_images' => []]);

        $this->submit($generation);

        Http::assertSent(fn (Request $request): bool => ! array_key_exists('reference_images', $request->data()));
    }

    public function test_503_then_success_uses_the_same_key_and_body(): void
    {
        Http::fake([self::URL => Http::sequence()
            ->push($this->error('overloaded'), 503, ['Retry-After' => '2'])
            ->push($this->accepted(), 202)]);
        $generation = Generation::factory()->create();

        $this->submit($generation);

        $requests = [];
        Http::assertSentCount(2);
        Http::assertSent(function (Request $request) use (&$requests): bool {
            $requests[] = $request;

            return true;
        });
        $this->assertCount(2, $requests);
        $this->assertSame($requests[0]->header('Idempotency-Key'), $requests[1]->header('Idempotency-Key'));
        $this->assertSame([$generation->id], $requests[1]->header('Idempotency-Key'));
        $this->assertSame($requests[0]->data(), $requests[1]->data());
        $this->assertSame('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K', $generation->refresh()->provider_id);
    }

    /**
     * @return array<string, array{int, array<string, string>, array<string, mixed>, int, int}>
     */
    public static function retryWaits(): array
    {
        $overloaded = ['error' => ['type' => 'api_error', 'code' => 'overloaded', 'message' => 'Busy']];
        $rateLimited = ['error' => ['type' => 'rate_limit_error', 'code' => 'rate_limit_exceeded', 'message' => 'Slow down']];

        return [
            'retry-after header' => [503, ['Retry-After' => '2'], $overloaded, 1, 2],
            'backoff on attempt 3' => [503, [], $overloaded, 3, 8],
            'rate limit header' => [429, ['Retry-After' => '30'], $rateLimited, 1, 30],
            'large retry-after is respected' => [503, ['Retry-After' => '3000'], $overloaded, 1, 3000],
            'retry-after at the bound' => [503, ['Retry-After' => '3600'], $overloaded, 1, 3600],
            'retry-after over the bound is bounded' => [503, ['Retry-After' => '9999'], $overloaded, 1, 3600],
            'absurd retry-after is bounded' => [503, ['Retry-After' => '99999999999999999999'], $overloaded, 1, 3600],
            'retry-after 0 waits the backoff' => [503, ['Retry-After' => '0'], $overloaded, 2, 4],
        ];
    }

    /**
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('retryWaits')]
    public function test_retry_waits_for_retry_after_or_backoff(int $status, array $headers, array $body, int $attempt, int $delay): void
    {
        Http::fake([self::URL => Http::response($body, $status, $headers)]);
        Queue::fake();
        $generation = Generation::factory()->create();

        $this->submit($generation, $attempt);

        Queue::assertPushed(SubmitGeneration::class, fn (SubmitGeneration $job): bool => $job->generationId === $generation->id
            && $job->attempt === $attempt + 1
            && $job->delay === $delay);
        $this->assertSame(GenerationStatus::Queued, $generation->refresh()->status);
    }

    /**
     * @return array<string, array{int, array<string, string>, array<string, mixed>, int}>
     */
    public static function redispatchDelays(): array
    {
        return [
            '503 with retry-after 30' => [503, ['Retry-After' => '30'], ['error' => ['type' => 'api_error', 'code' => 'overloaded', 'message' => 'Busy']], 30],
            'concurrency limit' => [429, [], ['error' => ['type' => 'rate_limit_error', 'code' => 'concurrency_limit_exceeded', 'message' => 'Too many']], 5],
        ];
    }

    /**
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('redispatchDelays')]
    public function test_redispatch_stores_when_the_next_attempt_is_due(int $status, array $headers, array $body, int $delay): void
    {
        Http::fake([self::URL => Http::response($body, $status, $headers)]);
        Queue::fake();
        $this->travelTo(now()->startOfSecond());
        $generation = Generation::factory()->create();

        $this->submit($generation);

        Queue::assertPushed(SubmitGeneration::class, fn (SubmitGeneration $job): bool => $job->delay === $delay);
        $this->assertEquals(now()->addSeconds($delay), $generation->refresh()->next_submit_at);
    }

    public function test_a_second_job_for_the_same_row_sends_nothing_while_a_retry_is_scheduled(): void
    {
        Http::fake([self::URL => Http::response($this->accepted(), 202)]);
        $generation = Generation::factory()->create(['next_submit_at' => now()->addMinutes(2)]);

        $this->submit($generation);

        Http::assertNothingSent();
        $this->assertNull($generation->refresh()->provider_id);
    }

    public function test_the_scheduled_retry_itself_runs_when_it_is_due(): void
    {
        Http::fake([self::URL => Http::response($this->accepted(), 202)]);
        $due = now()->addMinutes(2)->toImmutable();
        $generation = Generation::factory()->create(['next_submit_at' => $due]);

        (new SubmitGeneration($generation->id, 2, $due->getTimestamp()))->handle(app(ImageProvider::class));

        Http::assertSentCount(1);
        $this->assertNotNull($generation->refresh()->provider_id);
    }

    public function test_fails_readably_after_5_attempts(): void
    {
        Http::fake([self::URL => Http::response($this->error('overloaded'), 503)]);
        Queue::fake();
        $generation = Generation::factory()->create();

        $this->submit($generation, 5);

        Queue::assertNothingPushed();
        Http::assertSentCount(1);
        $generation->refresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame('submit_attempts_exhausted', $generation->error_code);
        $this->assertStringEndsWith('You were not charged.', (string) $generation->error_message);
    }

    public function test_does_not_fail_a_row_whose_submit_was_accepted_by_another_job(): void
    {
        $generation = Generation::factory()->create();
        // While this job waits for its answer, another job's submit is accepted and stored.
        Http::fake([self::URL => function () use ($generation) {
            Generation::whereKey($generation->id)->update(['provider_id' => 'gen_accepted_elsewhere']);

            return Http::response($this->error('overloaded'), 503);
        }]);
        Queue::fake();

        $this->submit($generation, 5);

        Queue::assertNothingPushed();
        $generation->refresh();
        $this->assertSame(GenerationStatus::Queued, $generation->status);
        $this->assertSame('gen_accepted_elsewhere', $generation->provider_id);
        $this->assertNull($generation->error_code);
        $this->assertNull($generation->error_message);
    }

    public function test_concurrency_limit_requeues_without_spending_an_attempt(): void
    {
        Http::fake([self::URL => Http::response($this->error('concurrency_limit_exceeded'), 429)]);
        Queue::fake();
        $generation = Generation::factory()->create();

        $this->submit($generation, 3);

        Queue::assertPushed(SubmitGeneration::class, fn (SubmitGeneration $job): bool => $job->attempt === 3 && $job->delay === 5);
        $this->assertSame(GenerationStatus::Queued, $generation->refresh()->status);
    }

    public function test_concurrency_retry_after_zero_waits_at_least_one_second(): void
    {
        Http::fake([self::URL => Http::response($this->error('concurrency_limit_exceeded'), 429, ['Retry-After' => '0'])]);
        Queue::fake();
        $generation = Generation::factory()->create();

        $this->submit($generation, 2);

        Queue::assertPushed(SubmitGeneration::class, fn (SubmitGeneration $job): bool => $job->attempt === 2 && $job->delay === 1);
        $this->assertSame(GenerationStatus::Queued, $generation->refresh()->status);
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function concurrencyWaits(): array
    {
        return [
            'retry-after at the bound' => ['3600', 3600],
            'retry-after over the bound is bounded' => ['9999', 3600],
            'absurd retry-after is bounded' => ['99999999999999999999', 3600],
        ];
    }

    #[DataProvider('concurrencyWaits')]
    public function test_concurrency_retry_after_is_bounded(string $retryAfter, int $delay): void
    {
        Http::fake([self::URL => Http::response($this->error('concurrency_limit_exceeded'), 429, ['Retry-After' => $retryAfter])]);
        Queue::fake();
        $generation = Generation::factory()->create();

        $this->submit($generation, 2);

        Queue::assertPushed(SubmitGeneration::class, fn (SubmitGeneration $job): bool => $job->attempt === 2 && $job->delay === $delay);
        $this->assertSame(GenerationStatus::Queued, $generation->refresh()->status);
    }

    public function test_concurrency_limit_fails_after_10_minutes(): void
    {
        Http::fake([self::URL => Http::response($this->error('concurrency_limit_exceeded'), 429, ['Retry-After' => '5'])]);
        Queue::fake();
        $generation = Generation::factory()->create();
        $generation->forceFill(['created_at' => now()->subMinutes(11)])->save();

        $this->submit($generation);

        Queue::assertNothingPushed();
        $generation->refresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame('concurrency_wait_exceeded', $generation->error_code);
        $this->assertStringEndsWith('You were not charged.', (string) $generation->error_message);
    }

    public function test_transport_failure_is_retried(): void
    {
        Http::fake([self::URL => Http::sequence()
            ->pushFailedConnection()
            ->push($this->accepted(), 202)]);
        $generation = Generation::factory()->create();

        $this->submit($generation);

        Http::assertSentCount(2);
        $this->assertSame('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K', $generation->refresh()->provider_id);
    }

    /**
     * @return array<string, array{int, string, string}>
     */
    public static function nonRetryable(): array
    {
        return [
            'daily limit' => [429, 'daily_limit_exceeded', 'daily_limit_exceeded'],
            'content policy' => [400, 'content_policy_violation', 'content_policy_violation'],
            'validation' => [422, 'validation_failed', 'validation_failed'],
            'invalid key' => [401, 'invalid_api_key', 'provider_rejected'],
            'key reused' => [409, 'idempotency_key_reused', 'provider_rejected'],
        ];
    }

    #[DataProvider('nonRetryable')]
    public function test_non_retryable_errors_fail_the_generation(int $status, string $providerCode, string $errorCode): void
    {
        Http::fake([self::URL => Http::response($this->error($providerCode, 'Provider says no.'), $status)]);
        Queue::fake();
        $generation = Generation::factory()->create();

        $this->submit($generation);

        Queue::assertNothingPushed();
        Http::assertSentCount(1);
        $generation->refresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame($errorCode, $generation->error_code);
        $this->assertNotSame('', (string) $generation->error_message);
        $this->assertStringEndsWith('You were not charged.', (string) $generation->error_message);
        $this->assertNull($generation->provider_id);
    }

    public function test_a_provider_message_that_already_says_not_charged_is_not_repeated(): void
    {
        // The real [blocked] answer in production already ends with this sentence.
        Http::fake([self::URL => Http::response($this->error('content_policy_violation', 'Your prompt was rejected by our content policy. You were not charged.'), 400)]);
        Queue::fake();
        $generation = Generation::factory()->create();

        $this->submit($generation);

        $this->assertSame(
            'Your prompt was rejected by our content policy. You were not charged.',
            $generation->refresh()->error_message,
        );
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function notSubmittable(): array
    {
        return [
            'succeeded' => [['status' => GenerationStatus::Succeeded]],
            'failed' => [['status' => GenerationStatus::Failed]],
            'already submitted' => [['provider_id' => 'gen_existing']],
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    #[DataProvider('notSubmittable')]
    public function test_does_nothing_when_final_or_already_submitted(array $attributes): void
    {
        Http::fake();
        $generation = Generation::factory()->create($attributes);

        $this->submit($generation);

        Http::assertNothingSent();
    }

    public function test_does_nothing_when_the_row_is_missing(): void
    {
        Http::fake();

        (new SubmitGeneration('00000000-0000-4000-8000-000000000000'))->handle(app(ImageProvider::class));

        Http::assertNothingSent();
    }

    public function test_logs_no_prompt_and_no_exception(): void
    {
        $prompt = 'A very secret lighthouse prompt';
        Http::fake([self::URL => Http::sequence()
            ->push($this->error('overloaded', 'Busy: '.$prompt), 503)
            ->push($this->error('content_policy_violation', 'Rejected: '.$prompt), 400)]);

        $logged = [];
        Log::listen(function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event;
        });
        $generation = Generation::factory()->create(['prompt' => $prompt]);

        $this->submit($generation);

        $this->assertSame(GenerationStatus::Failed, $generation->refresh()->status);
        $submitLogs = array_filter($logged, fn (MessageLogged $event): bool => array_key_exists('generation_id', $event->context));
        $this->assertNotEmpty($submitLogs);

        foreach ($logged as $event) {
            $this->assertStringNotContainsString($prompt, $event->message);
            $this->assertStringNotContainsString($prompt, json_encode($event->context, JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '');
            foreach ($event->context as $value) {
                $this->assertNotInstanceOf(Throwable::class, $value);
            }
        }
    }
}
