<?php

declare(strict_types=1);

namespace Tests\Feature\Webhook;

use App\Application\ApplyProviderUpdate;
use App\Application\ImageProvider;
use App\Application\SubmitGeneration;
use App\Domain\Generation\GenerationStatus;
use App\Infrastructure\Persistence\Generation;
use App\Infrastructure\Persistence\LedgerEntry;
use App\Infrastructure\Persistence\WebhookEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PixelforgeWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const PRICING_URL = 'https://pixelforge.test/v1/pricing';

    private const GENERATIONS_URL = 'https://pixelforge.test/v1/generations';

    private const PROVIDER_ID = 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.pixelforge.key', 'test-pixelforge-key');
        config()->set('services.pixelforge.base_url', 'https://pixelforge.test/v1');
    }

    /**
     * The generation object of docs/SPEC.md pointing at the given row.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function snapshot(Generation $row, array $overrides = []): array
    {
        return array_replace([
            'id' => $row->provider_id ?? self::PROVIDER_ID,
            'object' => 'generation',
            'status' => 'succeeded',
            'prompt' => 'A lighthouse on a cliff at dawn, oil painting',
            'size' => '1536x1024',
            'quality' => 'high',
            'reference_images' => ['https://example.com/style.png'],
            'metadata' => ['local_id' => $row->id],
            'image_url' => 'https://pixelforge.test/images/example.png?signature=abc',
            'image_url_expires_at' => '2026-11-05T14:03:29Z',
            'usage' => [
                'input_text_tokens' => 12,
                'input_image_tokens' => 765,
                'output_tokens' => 6450,
                'reasoning_tokens' => 3184,
                'total_tokens' => 10411,
            ],
            'rates' => [
                'input_text_tokens' => '5.00',
                'input_image_tokens' => '10.00',
                'output_tokens' => '40.00',
                'reasoning_tokens' => '12.50',
            ],
            'error' => null,
            'created_at' => '2026-11-04T14:03:11Z',
            'started_at' => '2026-11-04T14:03:13Z',
            'completed_at' => '2026-11-04T14:03:29Z',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $object
     * @return array<string, mixed>
     */
    private function event(string $id, string $type, array $object): array
    {
        return [
            'id' => $id,
            'object' => 'event',
            'type' => $type,
            'created_at' => '2026-11-04T14:03:29Z',
            'data' => ['object' => $object],
        ];
    }

    private function sign(string $body, int $timestamp, string $secret): string
    {
        return "t={$timestamp},v1=".hash_hmac('sha256', "{$timestamp}.{$body}", $secret);
    }

    /**
     * @param  array<string, string>  $headers  extra server variables (HTTP_...)
     */
    private function postRaw(string $body, ?int $timestamp = null, ?string $secret = null, array $headers = []): TestResponse
    {
        $timestamp ??= now()->getTimestamp();
        $secret ??= (string) config('services.pixelforge.webhook_secret');

        $server = array_merge([
            'CONTENT_TYPE' => 'application/json',
            'HTTP_PIXELFORGE_SIGNATURE' => $this->sign($body, $timestamp, $secret),
        ], $headers);

        return $this->call('POST', '/webhooks/pixelforge', [], [], [], $server, $body);
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  array<string, string>  $headers
     */
    private function postSigned(array $event, ?int $timestamp = null, ?string $secret = null, array $headers = []): TestResponse
    {
        return $this->postRaw((string) json_encode($event), $timestamp, $secret, $headers);
    }

    public function test_valid_event_is_stored_answered_204_and_dispatched(): void
    {
        Queue::fake();
        $row = Generation::factory()->processing()->create();
        $event = $this->event('evt_1', 'generation.succeeded', $this->snapshot($row));

        $this->postSigned($event, headers: ['HTTP_PIXELFORGE_DELIVERY_ATTEMPT' => '2'])->assertNoContent();

        $stored = WebhookEvent::firstOrFail();
        $this->assertSame('evt_1', $stored->event_id);
        $this->assertSame('generation.succeeded', $stored->type);
        $this->assertSame(json_encode($event), $stored->payload);
        $this->assertSame(2, $stored->delivery_attempt);
        $this->assertNull($stored->processed_at);
        Queue::assertPushed(ApplyProviderUpdate::class, 1);
        Queue::assertPushed(ApplyProviderUpdate::class, fn (ApplyProviderUpdate $job): bool => $job->snapshot === $event['data']['object']
            && $job->eventId === 'evt_1');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badSignatures(): array
    {
        return [
            'missing header' => ['missing header'],
            'wrong secret' => ['wrong secret'],
            'body changed after signing' => ['body changed'],
            'configured secret empty' => ['empty secret'],
            'configured secret null' => ['null secret'],
        ];
    }

    #[DataProvider('badSignatures')]
    public function test_bad_signature_returns_400_and_stores_nothing(string $scenario): void
    {
        Queue::fake();
        $row = Generation::factory()->processing()->create();
        $body = (string) json_encode($this->event('evt_1', 'generation.succeeded', $this->snapshot($row)));
        $known = (string) config('services.pixelforge.webhook_secret');

        $response = match ($scenario) {
            'missing header' => $this->call('POST', '/webhooks/pixelforge', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body),
            'wrong secret' => $this->postRaw($body, secret: 'another-secret'),
            'body changed' => $this->call('POST', '/webhooks/pixelforge', [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_PIXELFORGE_SIGNATURE' => $this->sign($body, now()->getTimestamp(), $known),
            ], $body.' '),
            'empty secret' => $this->postWithConfiguredSecret('', $body, $known),
            'null secret' => $this->postWithConfiguredSecret(null, $body, $known),
        };

        $response->assertStatus(400);
        $this->assertSame(0, WebhookEvent::count());
        Queue::assertNothingPushed();
        $this->assertSame(GenerationStatus::Processing, $row->fresh()->status);
    }

    private function postWithConfiguredSecret(?string $configured, string $body, string $signWith): TestResponse
    {
        config()->set('services.pixelforge.webhook_secret', $configured);

        return $this->postRaw($body, secret: $signWith);
    }

    public function test_invalid_json_with_bad_signature_is_rejected_as_invalid_signature(): void
    {
        Queue::fake();

        $response = $this->postRaw('not json', secret: 'another-secret');

        $response->assertStatus(400);
        $this->assertSame('Invalid signature.', $response->getContent());
        $this->assertSame(0, WebhookEvent::count());
        Queue::assertNothingPushed();
    }

    public function test_oversized_delivery_attempt_is_stored_as_null(): void
    {
        Queue::fake();
        $row = Generation::factory()->processing()->create();
        $event = $this->event('evt_big', 'generation.succeeded', $this->snapshot($row));

        $this->postSigned($event, headers: ['HTTP_PIXELFORGE_DELIVERY_ATTEMPT' => '99999999999999999999'])->assertNoContent();

        $stored = WebhookEvent::where('event_id', 'evt_big')->firstOrFail();
        $this->assertNull($stored->delivery_attempt);
        Queue::assertPushed(ApplyProviderUpdate::class, 1);
    }

    public function test_old_or_future_timestamp_is_rejected(): void
    {
        Queue::fake();
        $row = Generation::factory()->processing()->create();
        $event = $this->event('evt_1', 'generation.succeeded', $this->snapshot($row));

        $this->postSigned($event, now()->getTimestamp() - 301)->assertStatus(400);
        $this->postSigned($event, now()->getTimestamp() + 301)->assertStatus(400);

        $this->assertSame(0, WebhookEvent::count());
        Queue::assertNothingPushed();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function notEvents(): array
    {
        return [
            'list' => ['[1,2]'],
            'string' => ['"x"'],
            'object without id' => ['{"type":"ping"}'],
            'object without type' => ['{"id":"evt_1"}'],
            'empty id' => ['{"id":"","type":"ping"}'],
            'id is not a string' => ['{"id":5,"type":"ping"}'],
            'not json' => ['not json'],
        ];
    }

    #[DataProvider('notEvents')]
    public function test_signed_body_that_is_not_an_event_returns_400(string $body): void
    {
        Queue::fake();

        $this->postRaw($body)->assertStatus(400);

        $this->assertSame(0, WebhookEvent::count());
        Queue::assertNothingPushed();
    }

    public function test_duplicate_event_returns_200_and_dispatches_nothing_the_second_time(): void
    {
        Queue::fake();
        $row = Generation::factory()->processing()->create();
        $event = $this->event('evt_1', 'generation.succeeded', $this->snapshot($row));

        $this->postSigned($event)->assertNoContent();
        $this->postSigned($event)->assertStatus(200);

        $this->assertSame(1, WebhookEvent::count());
        Queue::assertPushed(ApplyProviderUpdate::class, 1);
    }

    public function test_ping_is_stored_and_dispatches_nothing(): void
    {
        Queue::fake();
        Http::fake();
        $row = Generation::factory()->processing()->create();

        $this->postSigned($this->event('evt_ping', 'ping', $this->snapshot($row)))->assertNoContent();

        $this->assertSame('ping', WebhookEvent::firstOrFail()->type);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
        $this->assertSame(GenerationStatus::Processing, $row->fresh()->status);
    }

    public function test_event_id_and_type_come_from_the_body_not_the_headers(): void
    {
        Queue::fake();
        $row = Generation::factory()->processing()->create();

        $this->postSigned(
            $this->event('evt_body', 'ping', $this->snapshot($row)),
            headers: [
                'HTTP_PIXELFORGE_EVENT_ID' => 'evt_header',
                'HTTP_PIXELFORGE_EVENT_TYPE' => 'generation.succeeded',
            ],
        )->assertNoContent();

        $stored = WebhookEvent::firstOrFail();
        $this->assertSame('evt_body', $stored->event_id);
        $this->assertSame('ping', $stored->type);
        Queue::assertNothingPushed();
    }

    public function test_route_is_outside_the_web_group(): void
    {
        $route = app('router')->getRoutes()->getByName('webhooks.pixelforge');

        $this->assertNotNull($route);
        $this->assertNotContains('web', $route->gatherMiddleware());

        Queue::fake();
        $response = $this->postSigned($this->event('evt_1', 'ping', []));

        $response->assertNoContent();
        $this->assertSame([], $response->headers->getCookies());
    }

    public function test_request_submit_and_webhook_succeeded_charge_exactly_once(): void
    {
        $pricing = json_decode((string) file_get_contents(base_path('tests/Fixtures/pixelforge_pricing.json')), true);
        Http::fake([
            self::PRICING_URL => Http::response($pricing, 200),
            self::GENERATIONS_URL => Http::response([
                'id' => self::PROVIDER_ID,
                'object' => 'generation',
                'status' => 'queued',
                'rates' => $this->snapshot(new Generation)['rates'],
            ], 202),
        ]);
        $this->actingAs(User::factory()->create());

        $this->post(route('generations.store'), [
            'prompt' => 'A lighthouse on a cliff at dawn, oil painting',
            'size' => '1536x1024',
            'quality' => 'high',
            'reference_images' => ['https://example.com/style.png'],
        ]);

        $row = Generation::firstOrFail();
        $this->assertSame(self::PROVIDER_ID, $row->provider_id);

        $this->postSigned($this->event('evt_1', 'generation.succeeded', $this->snapshot($row)))->assertNoContent();

        $this->assertSame(GenerationStatus::Succeeded, $row->fresh()->status);
        $this->assertSame(1, LedgerEntry::where('type', LedgerEntry::TYPE_CHARGE)->count());
        $this->assertSame(1, LedgerEntry::where('type', LedgerEntry::TYPE_PROVIDER_COST)->count());
        $this->assertSame(381887500, LedgerEntry::where('type', LedgerEntry::TYPE_CHARGE)->firstOrFail()->amount_nanodollars);
        $this->assertNotNull(WebhookEvent::firstOrFail()->processed_at);
    }

    public function test_duplicate_webhook_charges_once(): void
    {
        $row = Generation::factory()->processing()->create();
        $event = $this->event('evt_1', 'generation.succeeded', $this->snapshot($row));

        $this->postSigned($event)->assertNoContent();
        $this->postSigned($event)->assertStatus(200);
        $this->postSigned([...$event, 'id' => 'evt_2'])->assertNoContent();

        $this->assertSame(2, WebhookEvent::count());
        $this->assertSame(2, LedgerEntry::count());
        $this->assertSame(1, LedgerEntry::where('type', LedgerEntry::TYPE_CHARGE)->count());
    }

    public function test_processing_after_succeeded_changes_nothing(): void
    {
        $row = Generation::factory()->processing()->create();
        $this->postSigned($this->event('evt_1', 'generation.succeeded', $this->snapshot($row)))->assertNoContent();
        $before = $row->fresh()->getAttributes();

        $late = $this->snapshot($row, ['status' => 'processing', 'usage' => null, 'image_url' => null]);
        $this->postSigned($this->event('evt_2', 'generation.processing', $late))->assertNoContent();

        $this->assertSame(2, WebhookEvent::count());
        $this->assertNotNull(WebhookEvent::where('event_id', 'evt_2')->firstOrFail()->processed_at);
        $this->assertSame($before, $row->fresh()->getAttributes());
        $this->assertSame(GenerationStatus::Succeeded, $row->fresh()->status);
        $this->assertSame(2, LedgerEntry::count());
    }

    public function test_webhook_before_the_submit_returns_is_applied_and_submit_then_does_nothing(): void
    {
        $row = Generation::factory()->create();
        $this->assertNull($row->provider_id);

        $this->postSigned($this->event('evt_1', 'generation.succeeded', $this->snapshot($row)))->assertNoContent();

        $applied = $row->fresh();
        $this->assertSame(GenerationStatus::Succeeded, $applied->status);
        $this->assertSame(self::PROVIDER_ID, $applied->provider_id);

        Http::fake();
        (new SubmitGeneration($row->id))->handle(app(ImageProvider::class));

        Http::assertNothingSent();
        $this->assertSame(2, LedgerEntry::count());
        $this->assertSame(1, LedgerEntry::where('type', LedgerEntry::TYPE_CHARGE)->count());
    }

    public function test_failed_webhook_costs_nothing(): void
    {
        $row = Generation::factory()->processing()->create();
        $failed = $this->snapshot($row, [
            'status' => 'failed',
            'usage' => null,
            'image_url' => null,
            'error' => ['code' => 'internal_error', 'message' => 'Something went wrong on our side while generating.'],
        ]);

        $this->postSigned($this->event('evt_1', 'generation.failed', $failed))->assertNoContent();

        $fresh = $row->fresh();
        $this->assertSame(GenerationStatus::Failed, $fresh->status);
        $this->assertSame('internal_error', $fresh->error_code);
        $this->assertNotSame('', (string) $fresh->error_message);
        $this->assertSame(0, LedgerEntry::count());
        $this->assertNull($fresh->charge_nanodollars);
    }

    public function test_logs_no_body_and_no_signature(): void
    {
        $logged = [];
        Log::listen(function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event;
        });
        $row = Generation::factory()->processing()->create();
        $timestamp = now()->getTimestamp();
        $secret = (string) config('services.pixelforge.webhook_secret');
        $body = (string) json_encode($this->event('evt_1', 'generation.succeeded', $this->snapshot($row, ['prompt' => 'A very secret prompt'])));
        $signature = $this->sign($body, $timestamp, $secret);

        $this->postRaw($body, $timestamp)->assertNoContent();
        $this->postRaw($body, $timestamp, 'another-secret')->assertStatus(400);

        $this->assertNotEmpty($logged);

        foreach ($logged as $event) {
            $text = $event->message.(json_encode($event->context, JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '');
            $this->assertStringNotContainsString('A very secret prompt', $text);
            $this->assertStringNotContainsString($signature, $text);
            $this->assertStringNotContainsString(substr($signature, -64), $text);
            $this->assertStringNotContainsString($secret, $text);
        }
    }
}
