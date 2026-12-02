<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Generation\GenerationStatus;
use App\Domain\Money\Markup;
use App\Domain\Pricing\PricingService;
use App\Infrastructure\Persistence\Generation;
use App\Infrastructure\Persistence\LedgerEntry;
use App\Infrastructure\Persistence\WebhookEvent;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Applies one provider snapshot (a webhook's data.object or the answer of GET /v1/generations/{id})
 * to the local generation. This is the only place a generation changes status after submit.
 *
 * Everything runs on the row locked with lockForUpdate(): the status only moves up
 * (GenerationStatus::canTransitionTo), and on `succeeded` the result and the two ledger rows
 * (provider_cost and charge) are written in the same transaction, so a generation is charged once.
 * The cost uses the rates stored on the generation, never the current /v1/pricing.
 */
class ApplyProviderUpdate implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $backoff = 5;

    /**
     * @param  array<mixed>  $snapshot  the provider's generation object
     * @param  string|null  $eventId  the evt_ id of the webhook delivery; null from the poller
     */
    public function __construct(
        public array $snapshot,
        public ?string $eventId = null,
    ) {}

    public function handle(PricingService $pricing): void
    {
        $status = $this->snapshotStatus();

        if ($status !== null) {
            DB::transaction(function () use ($status, $pricing): void {
                $this->applyToRow($status, $pricing);
            });
        }

        $this->markEventProcessed();
    }

    private function snapshotStatus(): ?GenerationStatus
    {
        $status = $this->snapshot['status'] ?? null;

        return is_string($status) ? GenerationStatus::tryFrom($status) : null;
    }

    private function snapshotId(): ?string
    {
        $id = $this->snapshot['id'] ?? null;

        return is_string($id) && $id !== '' ? $id : null;
    }

    private function applyToRow(GenerationStatus $new, PricingService $pricing): void
    {
        $row = $this->lockRow();

        if ($row === null) {
            return;
        }

        $snapshotId = $this->snapshotId();

        if ($row->provider_id !== null && $row->provider_id !== $snapshotId) {
            Log::warning('Provider update ignored, the provider id does not match', [
                'generation_id' => $row->id,
                'stored_provider_id' => $row->provider_id,
                'snapshot_provider_id' => $snapshotId,
                'event_id' => $this->eventId,
            ]);

            return;
        }

        $this->fillSubmitResult($row, $snapshotId);

        if (! $row->status->canTransitionTo($new)) {
            if ($row->status === GenerationStatus::Failed && $new === GenerationStatus::Succeeded) {
                // A provider contradicting itself: the failed row stays failed and is never billed.
                Log::warning('Provider reported succeeded for a failed generation', [
                    'generation_id' => $row->id,
                    'provider_id' => $row->provider_id,
                ]);
            }

            return;
        }

        $from = $row->status;
        $row->status = $new;

        match ($new) {
            GenerationStatus::Failed => $this->storeFailure($row),
            GenerationStatus::Succeeded => $this->storeSuccess($row, $pricing),
            default => null,
        };

        $row->save();

        if ($new === GenerationStatus::Succeeded) {
            $this->writeLedger($row);
        }

        Log::info('Generation updated by the provider', [
            'generation_id' => $row->id,
            'provider_id' => $row->provider_id,
            'from' => $from->value,
            'to' => $new->value,
            'event_id' => $this->eventId,
        ]);
    }

    private function lockRow(): ?Generation
    {
        $metadata = $this->snapshot['metadata'] ?? null;
        $localId = is_array($metadata) ? ($metadata['local_id'] ?? null) : null;

        if (is_string($localId) && Str::isUuid($localId)) {
            return Generation::whereKey($localId)->lockForUpdate()->first();
        }

        $snapshotId = $this->snapshotId();

        if ($snapshotId === null) {
            return null;
        }

        return Generation::where('provider_id', $snapshotId)->lockForUpdate()->first();
    }

    /**
     * An update can arrive before the submit call returned: keep the id and the rates it carries.
     * The row is saved even when no transition follows.
     */
    private function fillSubmitResult(Generation $row, ?string $snapshotId): void
    {
        if ($row->provider_id !== null) {
            return;
        }

        $row->provider_id = $snapshotId;

        $rates = $this->snapshot['rates'] ?? null;

        if ($row->rates === null && is_array($rates)) {
            $row->rates = $rates;
        }

        $row->save();
    }

    private function storeFailure(Generation $row): void
    {
        $error = $this->snapshot['error'] ?? null;
        $code = is_array($error) ? ($error['code'] ?? null) : null;
        $message = is_array($error) ? ($error['message'] ?? null) : null;

        $row->error_code = is_string($code) && $code !== '' ? $code : 'generation_failed';
        $row->error_message = is_string($message) && $message !== ''
            ? $message
            : 'The image could not be generated. You were not charged.';
        $row->completed_at = $this->completedAt();
    }

    /**
     * Throws when the usage or the stored rates cannot be priced: the transaction rolls back and
     * the job is retried, so a bad snapshot never leaves a half-billed generation.
     */
    private function storeSuccess(Generation $row, PricingService $pricing): void
    {
        $usage = $this->snapshot['usage'] ?? null;

        if (! is_array($usage)) {
            throw new InvalidArgumentException('A succeeded generation needs a usage object.');
        }

        if ($row->rates === null) {
            throw new InvalidArgumentException('A succeeded generation needs stored rates.');
        }

        $cost = $pricing->actual($usage, $row->rates);
        $imageUrl = $this->snapshot['image_url'] ?? null;

        $row->usage = $usage;
        $row->image_url = is_string($imageUrl) && str_starts_with($imageUrl, 'https://') ? $imageUrl : null;
        $row->image_url_expires_at = $this->parseTime($this->snapshot['image_url_expires_at'] ?? null);
        $row->cost_nanodollars = $cost->nanodollars;
        $row->charge_nanodollars = Markup::apply($cost)->nanodollars;
        $row->completed_at = $this->completedAt();
    }

    private function writeLedger(Generation $row): void
    {
        $entries = [
            LedgerEntry::TYPE_PROVIDER_COST => $row->cost_nanodollars,
            LedgerEntry::TYPE_CHARGE => $row->charge_nanodollars,
        ];

        foreach ($entries as $type => $amount) {
            LedgerEntry::create([
                'user_id' => $row->user_id,
                'generation_id' => $row->id,
                'type' => $type,
                'amount_nanodollars' => $amount,
                'occurred_at' => $row->completed_at,
            ]);
        }
    }

    private function completedAt(): CarbonImmutable
    {
        return $this->parseTime($this->snapshot['completed_at'] ?? null) ?? CarbonImmutable::now();
    }

    private function parseTime(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value, 'UTC');
        } catch (Throwable) {
            return null;
        }
    }

    private function markEventProcessed(): void
    {
        if ($this->eventId === null) {
            return;
        }

        WebhookEvent::where('event_id', $this->eventId)->update(['processed_at' => now()]);
    }
}
