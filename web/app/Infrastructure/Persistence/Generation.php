<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Generation\GenerationStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\GenerationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One image generation request. The id is the local UUID used as the
 * Idempotency-Key; it is never fillable.
 *
 * @property string $id
 * @property GenerationStatus $status
 * @property string|null $provider_id
 * @property string $prompt
 * @property string $size
 * @property string $quality
 * @property array<int, string>|null $reference_images
 * @property array<string, string>|null $rates
 * @property string|null $error_code
 * @property string|null $error_message
 * @property string|null $image_url
 * @property CarbonImmutable|null $image_url_expires_at
 * @property array<string, int>|null $usage
 * @property int|null $cost_nanodollars
 * @property int|null $charge_nanodollars
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $next_submit_at
 * @property CarbonImmutable|null $created_at
 */
class Generation extends Model
{
    /** @use HasFactory<GenerationFactory> */
    use HasFactory, HasUuids;

    protected $table = 'generations';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'status',
        'provider_id',
        'prompt',
        'size',
        'quality',
        'reference_images',
        'estimate_min_nanodollars',
        'estimate_max_nanodollars',
        'rates',
        'error_code',
        'error_message',
        'image_url',
        'image_url_expires_at',
        'usage',
        'cost_nanodollars',
        'charge_nanodollars',
        'completed_at',
        'next_submit_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => GenerationStatus::class,
            'reference_images' => 'array',
            'rates' => 'array',
            'estimate_min_nanodollars' => 'integer',
            'estimate_max_nanodollars' => 'integer',
            'usage' => 'array',
            'cost_nanodollars' => 'integer',
            'charge_nanodollars' => 'integer',
            'image_url_expires_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'next_submit_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected static function newFactory(): GenerationFactory
    {
        return GenerationFactory::new();
    }
}
