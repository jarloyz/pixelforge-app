<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Generation\GenerationStatus;
use App\Infrastructure\Persistence\Generation;
use App\Infrastructure\Pixelforge\Exceptions\PixelforgeError;
use Illuminate\Support\Facades\Log;

/**
 * Safety net for generations that never got their update (a lost webhook, a lost submit).
 * It runs from the scheduler and looks at queued/processing rows not touched for two minutes:
 *
 * - with a provider id: read the generation at the provider and hand the snapshot to
 *   ApplyProviderUpdate, the same path as a webhook. The poller never writes a status, a cost or a ledger row.
 * - without a provider id: send the submit job again. The row id is the Idempotency-Key,
 *   so the provider returns the same generation if the first submit did arrive.
 *
 * One failing row never stops the others.
 */
class PollStuckGenerations
{
    public const STUCK_AFTER_SECONDS = 120;

    public const MAX_ROWS_PER_RUN = 50;

    public function __construct(private readonly ImageProvider $provider) {}

    /**
     * @return int how many rows were handled
     */
    public function handle(): int
    {
        $rows = Generation::query()
            ->whereIn('status', [GenerationStatus::Queued->value, GenerationStatus::Processing->value])
            ->where('updated_at', '<=', now()->subSeconds(self::STUCK_AFTER_SECONDS))
            ->orderBy('updated_at')
            ->limit(self::MAX_ROWS_PER_RUN)
            ->get();

        $handled = 0;

        foreach ($rows as $row) {
            $done = $row->provider_id !== null
                ? $this->poll($row, $row->provider_id)
                : $this->submitAgain($row);

            if ($done) {
                $handled++;
            }
        }

        if ($handled > 0) {
            Log::info('Stuck generations handled', ['count' => $handled]);
        }

        return $handled;
    }

    private function poll(Generation $row, string $providerId): bool
    {
        try {
            $snapshot = $this->provider->getGeneration($providerId);
        } catch (PixelforgeError $e) {
            // Ids and codes only: never the exception, its message or the prompt.
            Log::warning('Polling a stuck generation failed', [
                'generation_id' => $row->id,
                'status' => $e->status,
                'providerCode' => $e->providerCode,
            ]);

            return false;
        }

        ApplyProviderUpdate::dispatch($snapshot);

        return true;
    }

    private function submitAgain(Generation $row): bool
    {
        // A submit job was dispatched or scheduled recently (or is due later): do not start a second chain.
        if ($row->next_submit_at !== null && $row->next_submit_at->greaterThan(now()->subSeconds(self::STUCK_AFTER_SECONDS))) {
            return false;
        }

        // Saving also moves updated_at, so the row is not picked again for two minutes.
        $row->next_submit_at = now();
        $row->save();

        SubmitGeneration::dispatch($row->id);

        return true;
    }
}
