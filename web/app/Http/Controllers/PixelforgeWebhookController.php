<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\ApplyProviderUpdate;
use App\Infrastructure\Persistence\WebhookEvent;
use App\Infrastructure\Pixelforge\WebhookSignature;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Receives Pixelforge webhooks. It only verifies, stores in the inbox and hands the work to a job,
 * so the answer is fast. The route is outside the web group: Pixelforge has no CSRF token.
 */
class PixelforgeWebhookController extends Controller
{
    private const MAX_DELIVERY_ATTEMPT = 1000;

    public function __invoke(Request $request): Response
    {
        // Verified against the raw body, before any JSON decoding.
        $payload = $request->getContent();

        $valid = WebhookSignature::isValid(
            $payload,
            (string) $request->header('Pixelforge-Signature'),
            (string) config('services.pixelforge.webhook_secret'),
            now()->getTimestamp(),
        );

        if (! $valid) {
            Log::warning('Pixelforge webhook rejected', ['reason' => 'invalid_signature']);

            return response('Invalid signature.', 400);
        }

        $event = json_decode($payload, true);
        $eventId = is_array($event) ? ($event['id'] ?? null) : null;
        $type = is_array($event) ? ($event['type'] ?? null) : null;

        if (! is_array($event) || ! is_string($eventId) || $eventId === '' || ! is_string($type) || $type === '') {
            Log::warning('Pixelforge webhook rejected', ['reason' => 'not_an_event']);

            return response('Invalid event.', 400);
        }

        // The id and the type come from the signed body: the other headers are not signed.
        $attempt = (string) $request->header('Pixelforge-Delivery-Attempt');

        $inserted = WebhookEvent::query()->insertOrIgnore([
            'event_id' => $eventId,
            'type' => $type,
            'payload' => $payload,
            'delivery_attempt' => $this->deliveryAttempt($attempt),
            'received_at' => now(),
        ]);

        if ($inserted === 0) {
            Log::info('Pixelforge webhook duplicate ignored', ['event_id' => $eventId, 'type' => $type]);

            return response('', 200);
        }

        Log::info('Pixelforge webhook stored', ['event_id' => $eventId, 'type' => $type]);

        $data = $event['data'] ?? null;
        $snapshot = is_array($data) ? ($data['object'] ?? null) : null;

        if (str_starts_with($type, 'generation.') && is_array($snapshot)) {
            ApplyProviderUpdate::dispatch($snapshot, $eventId);
        }

        return response()->noContent();
    }

    /**
     * Informational only (the header is not signed): anything that is not a small number is stored as null.
     */
    private function deliveryAttempt(string $header): ?int
    {
        if (! ctype_digit($header) || strlen($header) > 4 || (int) $header > self::MAX_DELIVERY_ATTEMPT) {
            return null;
        }

        return (int) $header;
    }
}
