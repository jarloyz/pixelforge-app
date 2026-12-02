<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\GetPricing;
use App\Application\RequestGeneration;
use App\Domain\Generation\GenerationOptions;
use App\Domain\Generation\GenerationStatus;
use App\Domain\Money\Money;
use App\Domain\Pricing\PricingService;
use App\Infrastructure\Persistence\Generation;
use App\Infrastructure\Pixelforge\Exceptions\PixelforgeError;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class GenerationController extends Controller
{
    private const HISTORY_LIMIT = 50;

    private const PRICING_UNAVAILABLE = 'The price is not available right now. Please try again in a moment.';

    public function create(): Response
    {
        return Inertia::render('Generate', [
            'sizes' => GenerationOptions::SIZES,
            'qualities' => GenerationOptions::QUALITIES,
            'maxReferenceImages' => GenerationOptions::MAX_REFERENCE_IMAGES,
            'maxPromptCharacters' => GenerationOptions::MAX_PROMPT_CHARACTERS,
            'status' => session('status'),
        ]);
    }

    public function estimate(Request $request, GetPricing $getPricing, PricingService $pricing): JsonResponse
    {
        $data = $request->validate([
            'prompt' => ['nullable', 'string', 'max:'.GenerationOptions::MAX_PROMPT_CHARACTERS],
            'size' => ['required', Rule::in(GenerationOptions::SIZES)],
            'quality' => ['required', Rule::in(GenerationOptions::QUALITIES)],
            'reference_image_count' => ['required', 'integer', 'min:0', 'max:'.GenerationOptions::MAX_REFERENCE_IMAGES],
        ]);

        try {
            $estimate = $pricing->estimate(
                (string) ($data['prompt'] ?? ''),
                $data['size'],
                $data['quality'],
                (int) $data['reference_image_count'],
                $getPricing->handle(),
            );
        } catch (PixelforgeError|InvalidArgumentException $e) {
            Log::warning('Estimate unavailable', ['error' => $e::class]);

            return response()->json(['message' => self::PRICING_UNAVAILABLE], 503);
        }

        return response()->json([
            'min' => $estimate['price_min']->toDecimalString(),
            'max' => $estimate['price_max']->toDecimalString(),
        ]);
    }

    public function store(Request $request, RequestGeneration $requestGeneration): RedirectResponse
    {
        $data = $request->validate([
            'prompt' => ['required', 'string', 'max:'.GenerationOptions::MAX_PROMPT_CHARACTERS],
            'size' => ['required', Rule::in(GenerationOptions::SIZES)],
            'quality' => ['required', Rule::in(GenerationOptions::QUALITIES)],
            'reference_images' => ['nullable', 'array', 'max:'.GenerationOptions::MAX_REFERENCE_IMAGES],
            'reference_images.*' => ['required', 'string', 'url:http,https', 'max:2048'],
        ]);

        /** @var User $user */
        $user = $request->user();

        try {
            $requestGeneration->handle(
                $user,
                $data['prompt'],
                $data['size'],
                $data['quality'],
                array_values($data['reference_images'] ?? []),
            );
        } catch (PixelforgeError|InvalidArgumentException $e) {
            Log::warning('Generation refused: pricing unavailable', ['user_id' => $user->id, 'error' => $e::class]);

            throw ValidationException::withMessages(['pricing' => self::PRICING_UNAVAILABLE]);
        }

        return to_route('generations.index')->with('status', 'Your image is queued. We will start it shortly.');
    }

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $generations = Generation::query()
            ->where('user_id', $user->id)
            ->latest()
            ->orderByDesc('id')
            ->limit(self::HISTORY_LIMIT)
            ->get()
            ->map(fn (Generation $generation): array => $this->historyItem($generation))
            ->all();

        return Inertia::render('History', [
            'generations' => $generations,
            'status' => session('status'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function historyItem(Generation $generation): array
    {
        $failed = $generation->status === GenerationStatus::Failed;

        return [
            'id' => $generation->id,
            'status' => $generation->status->value,
            'prompt' => $generation->prompt,
            'size' => $generation->size,
            'quality' => $generation->quality,
            'reference_image_count' => count($generation->reference_images ?? []),
            'estimate_min' => Money::fromNanodollars((int) $generation->estimate_min_nanodollars)->toDecimalString(),
            'estimate_max' => Money::fromNanodollars((int) $generation->estimate_max_nanodollars)->toDecimalString(),
            'charge' => $generation->charge_nanodollars === null
                ? null
                : Money::fromNanodollars($generation->charge_nanodollars)->toDecimalString(),
            'image_url' => $generation->image_url,
            'image_url_expires_at' => $generation->image_url_expires_at?->toIso8601String(),
            'error_message' => $failed ? $generation->error_message : null,
            'created_at' => $generation->created_at?->toIso8601String(),
            'completed_at' => $generation->completed_at?->toIso8601String(),
        ];
    }
}
