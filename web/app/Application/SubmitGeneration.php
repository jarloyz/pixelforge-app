<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Generation\GenerationStatus;
use App\Infrastructure\Persistence\Generation;
use App\Infrastructure\Pixelforge\Exceptions\ConcurrencyLimited;
use App\Infrastructure\Pixelforge\Exceptions\ContentPolicy;
use App\Infrastructure\Pixelforge\Exceptions\DailyLimit;
use App\Infrastructure\Pixelforge\Exceptions\Overloaded;
use App\Infrastructure\Pixelforge\Exceptions\PixelforgeError;
use App\Infrastructure\Pixelforge\Exceptions\RateLimited;
use App\Infrastructure\Pixelforge\Exceptions\Validation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Sends one generation to the provider. It retries by dispatching itself again, so the queue
 * runs it once per dispatch ($tries = 1). The request is built from the stored row only and the
 * Idempotency-Key is the row id, so every retry is the same request.
 *
 * The status is not touched on success: transitions belong to the provider updates (ApplyProviderUpdate).
 */
class SubmitGeneration implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const MAX_ATTEMPTS = 5;

    /** Cap of the job's own exponential backoff. */
    public const MAX_WAIT_SECONDS = 120;

    /** Bound of a wait taken from a provider Retry-After, so an absurd header cannot park a job for years. */
    public const MAX_PROVIDER_WAIT_SECONDS = 3600;

    /** No re-dispatch is immediate, also when Retry-After is 0. */
    public const MIN_WAIT_SECONDS = 1;

    public const CONCURRENCY_WAIT_LIMIT_SECONDS = 600;

    private const NOT_CHARGED = ' You were not charged.';

    public int $tries = 1;

    public function __construct(
        public string $generationId,
        public int $attempt = 1,
        public ?int $dueAt = null,
    ) {}

    public function handle(ImageProvider $provider): void
    {
        $generation = Generation::find($this->generationId);

        if ($generation === null || $generation->status->isFinal() || $generation->provider_id !== null) {
            return;
        }

        if ($this->anotherJobIsScheduled($generation)) {
            Log::info('Generation submit skipped, another job is scheduled', [
                'generation_id' => $this->generationId,
                'attempt' => $this->attempt,
            ]);

            return;
        }

        $parameters = [
            'prompt' => $generation->prompt,
            'size' => $generation->size,
            'quality' => $generation->quality,
            'metadata' => ['local_id' => $generation->id],
        ];

        if (! empty($generation->reference_images)) {
            $parameters['reference_images'] = $generation->reference_images;
        }

        try {
            $response = $provider->createGeneration($parameters, $generation->id);
        } catch (ConcurrencyLimited $e) {
            $this->waitForConcurrency($generation, $e);

            return;
        } catch (Overloaded|RateLimited $e) {
            $this->retryLater($generation, $e->status, $e->providerCode, $e->retryAfter);

            return;
        } catch (DailyLimit $e) {
            $this->markFailed($generation, $e->providerCode ?? 'daily_limit_exceeded', 'The daily generation limit was reached. Try again tomorrow.'.self::NOT_CHARGED, $e->status);

            return;
        } catch (ContentPolicy|Validation $e) {
            $this->markFailed($generation, $e->providerCode ?? 'provider_rejected', $this->withNotCharged($e->getMessage()), $e->status);

            return;
        } catch (PixelforgeError $e) {
            if ($e->status === null || $e->status >= 500) {
                $this->retryLater($generation, $e->status, $e->providerCode, null);
            } else {
                $this->markFailed($generation, 'provider_rejected', 'The image provider rejected the request.'.self::NOT_CHARGED, $e->status);
            }

            return;
        }

        $providerId = $response['id'] ?? null;

        if (! is_string($providerId) || $providerId === '') {
            // A 2xx without a generation id is not an answer we can use: treat it like a provider outage.
            $this->retryLater($generation, null, null, null);

            return;
        }

        $this->storeProviderId($generation, $providerId, $response['rates'] ?? null);
    }

    /**
     * The row says when the next job is due. A job that was not planned for that time (a duplicate from
     * the poller or a stale one) sends nothing; the planned job carries the same time in $dueAt.
     */
    private function anotherJobIsScheduled(Generation $generation): bool
    {
        $next = $generation->next_submit_at;

        return $next !== null && $next->isFuture() && $next->getTimestamp() !== $this->dueAt;
    }

    private function storeProviderId(Generation $generation, string $providerId, mixed $rates): void
    {
        DB::transaction(function () use ($generation, $providerId, $rates): void {
            $row = Generation::whereKey($generation->id)->lockForUpdate()->first();

            if ($row === null || $row->provider_id !== null) {
                return;
            }

            $row->provider_id = $providerId;
            $row->rates = is_array($rates) ? $rates : null;
            $row->save();
        });
    }

    /**
     * The provider has too many generations running: wait and try again without spending an attempt,
     * until the row has waited longer than the limit.
     */
    private function waitForConcurrency(Generation $generation, ConcurrencyLimited $e): void
    {
        $deadline = $generation->created_at?->addSeconds(self::CONCURRENCY_WAIT_LIMIT_SECONDS);

        if ($deadline !== null && now()->greaterThanOrEqualTo($deadline)) {
            $this->markFailed($generation, 'concurrency_wait_exceeded', 'The image provider stayed busy for too long.'.self::NOT_CHARGED, $e->status);

            return;
        }

        $this->log('Generation submit waiting for provider capacity', $e->status, $e->providerCode);

        $delay = max(min($e->retryAfter ?? 5, self::MAX_PROVIDER_WAIT_SECONDS), self::MIN_WAIT_SECONDS);

        $dueAt = $this->scheduleNext($generation, $delay);

        self::dispatch($this->generationId, $this->attempt, $dueAt)->delay($delay);
    }

    private function retryLater(Generation $generation, ?int $status, ?string $providerCode, ?int $retryAfter): void
    {
        if ($this->attempt >= self::MAX_ATTEMPTS) {
            $this->markFailed($generation, 'submit_attempts_exhausted', 'The image provider is not answering. Please try again later.'.self::NOT_CHARGED, $status);

            return;
        }

        $this->log('Generation submit will be retried', $status, $providerCode);

        $delay = max(min($retryAfter ?? 0, self::MAX_PROVIDER_WAIT_SECONDS), min(2 ** $this->attempt, self::MAX_WAIT_SECONDS), self::MIN_WAIT_SECONDS);

        $dueAt = $this->scheduleNext($generation, $delay);

        self::dispatch($this->generationId, $this->attempt + 1, $dueAt)->delay($delay);
    }

    /**
     * Stores when the delayed job will run, so the stuck-generation poller does not start a second chain.
     *
     * @return int the due time (unix seconds) the delayed job must carry
     */
    private function scheduleNext(Generation $generation, int $delay): int
    {
        $due = now()->addSeconds($delay)->toImmutable();

        $generation->next_submit_at = $due;
        $generation->save();

        return $due->getTimestamp();
    }

    private function markFailed(Generation $generation, string $errorCode, string $errorMessage, ?int $status): void
    {
        $failed = DB::transaction(function () use ($generation, $errorCode, $errorMessage): bool {
            $row = Generation::whereKey($generation->id)->lockForUpdate()->first();

            // A provider id means another job's submit was accepted: the provider's updates decide the end state.
            if ($row === null || $row->provider_id !== null || ! $row->status->canTransitionTo(GenerationStatus::Failed)) {
                return false;
            }

            $row->status = GenerationStatus::Failed;
            $row->error_code = $errorCode;
            $row->error_message = $errorMessage;
            $row->save();

            return true;
        });

        if ($failed) {
            $this->log('Generation submit failed', $status, $errorCode);
        }
    }

    /**
     * Pixelforge's own messages sometimes already say it (the [blocked] answer does): say it once.
     */
    private function withNotCharged(string $message): string
    {
        return str_ends_with($message, trim(self::NOT_CHARGED)) ? $message : $message.self::NOT_CHARGED;
    }

    /**
     * Never receives the exception, its message or the prompt: only ids and codes.
     */
    private function log(string $message, ?int $status, ?string $providerCode): void
    {
        Log::warning($message, [
            'generation_id' => $this->generationId,
            'attempt' => $this->attempt,
            'status' => $status,
            'providerCode' => $providerCode,
        ]);
    }
}
