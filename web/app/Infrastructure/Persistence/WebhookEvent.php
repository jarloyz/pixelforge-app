<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Inbox of received webhook deliveries. The unique event_id makes a
 * redelivery a no-op; only processed_at is ever updated.
 *
 * @property int $id
 * @property string $event_id
 * @property string $type
 * @property string $payload
 * @property int|null $delivery_attempt
 * @property CarbonImmutable $received_at
 * @property CarbonImmutable|null $processed_at
 */
class WebhookEvent extends Model
{
    protected $table = 'webhook_events';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'event_id',
        'type',
        'payload',
        'delivery_attempt',
        'received_at',
        'processed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'delivery_attempt' => 'integer',
            'received_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
        ];
    }
}
