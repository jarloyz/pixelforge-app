<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Append-only money ledger. One row per generation and type; rows outlive
 * their user and generation (foreign keys are set null).
 *
 * @property int $id
 * @property int|null $user_id
 * @property string|null $generation_id
 * @property string $type
 * @property int $amount_nanodollars
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable|null $created_at
 */
class LedgerEntry extends Model
{
    public const UPDATED_AT = null;

    public const TYPE_CHARGE = 'charge';

    public const TYPE_PROVIDER_COST = 'provider_cost';

    protected $table = 'ledger_entries';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'generation_id',
        'type',
        'amount_nanodollars',
        'occurred_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_nanodollars' => 'integer',
            'occurred_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
