<?php

declare(strict_types=1);

namespace App\Infrastructure\Pixelforge;

use App\Application\ImageProvider;
use App\Infrastructure\Pixelforge\Exceptions\ConcurrencyLimited;
use App\Infrastructure\Pixelforge\Exceptions\ContentPolicy;
use App\Infrastructure\Pixelforge\Exceptions\DailyLimit;
use App\Infrastructure\Pixelforge\Exceptions\Overloaded;
use App\Infrastructure\Pixelforge\Exceptions\PixelforgeError;
use App\Infrastructure\Pixelforge\Exceptions\RateLimited;
use App\Infrastructure\Pixelforge\Exceptions\Validation;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

final class PixelforgeClient implements ImageProvider
{
    /**
     * Queue a generation. The same idempotency key with the same parameters returns the same generation.
     *
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     *
     * @throws PixelforgeError
     */
    public function createGeneration(array $parameters, string $idempotencyKey): array
    {
        // A key that cannot identify the request would let a retry create a second generation.
        if ($idempotencyKey === '') {
            throw new PixelforgeError('Pixelforge idempotency key is not valid');
        }

        return $this->send('POST', '/generations', $parameters, $idempotencyKey);
    }

    /**
     * Read one generation.
     *
     * @return array<string, mixed>
     *
     * @throws PixelforgeError
     */
    public function getGeneration(string $id): array
    {
        // '', '.' and '..' would change the request path instead of naming a generation.
        if (in_array($id, ['', '.', '..'], true)) {
            throw new PixelforgeError('Pixelforge generation id is not valid');
        }

        return $this->send('GET', '/generations/'.rawurlencode($id));
    }

    /**
     * Read the public price list. This endpoint needs no API key, so none is sent.
     *
     * @return array<string, mixed>
     *
     * @throws PixelforgeError
     */
    public function getPricing(): array
    {
        return $this->send('GET', '/pricing', authenticated: false);
    }

    /**
     * Run one request and return the decoded body or throw a PixelforgeError. Never retries.
     *
     * The request and the response (which can carry the key in their headers) stay inside this method:
     * the key, the request and the response never reach an exception constructor or anything chained.
     * retryAfter() receives the response, but it only reads one header and never throws.
     *
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     *
     * @throws PixelforgeError
     */
    private function send(string $method, string $path, array $parameters = [], ?string $idempotencyKey = null, bool $authenticated = true): array
    {
        $request = $this->newRequest($authenticated);

        if ($idempotencyKey !== null) {
            $request = $request->withHeaders(['Idempotency-Key' => $idempotencyKey]);
        }

        $url = rtrim((string) config('services.pixelforge.base_url'), '/').$path;

        try {
            $response = $method === 'POST' ? $request->post($url, $parameters) : $request->get($url);
        } catch (HttpClientException|TransferException) {
            // The framework text can include the URL or cURL details, and the exception is not chained.
            throw new PixelforgeError('Pixelforge connection failed');
        }

        $status = $response->status();
        $body = trim($response->body());

        if (! $response->successful()) {
            $decoded = json_decode($body, true);
            $error = is_array($decoded) ? ($decoded['error'] ?? null) : null;
            $code = is_array($error) && is_string($error['code'] ?? null) ? $error['code'] : null;
            $message = is_array($error) && is_string($error['message'] ?? null)
                ? $this->redact($error['message'])
                : 'Pixelforge request failed (HTTP '.$status.')';

            // Chosen by the provider code, never by the status: three different errors share 429.
            throw match ($code) {
                'rate_limit_exceeded' => new RateLimited($message, $status, $code, $this->retryAfter($response)),
                'concurrency_limit_exceeded' => new ConcurrencyLimited($message, $status, $code, $this->retryAfter($response)),
                'overloaded' => new Overloaded($message, $status, $code, $this->retryAfter($response)),
                'daily_limit_exceeded' => new DailyLimit($message, $status, $code),
                'content_policy_violation' => new ContentPolicy($message, $status, $code),
                'validation_failed' => new Validation(
                    $message,
                    $status,
                    $code,
                    is_string($error['param'] ?? null) ? $error['param'] : null,
                    is_array($error['errors'] ?? null) ? $error['errors'] : [],
                ),
                default => new PixelforgeError($message, $status, $code),
            };
        }

        // A generation is a JSON object: anything else in a 2xx answer is not what the API documents.
        $decoded = str_starts_with($body, '{') ? json_decode($body, true) : null;

        if (! is_array($decoded)) {
            throw new PixelforgeError('Pixelforge returned an unexpected response body (HTTP '.$status.')', $status);
        }

        return $decoded;
    }

    /**
     * Seconds from the Retry-After header, only when it is digits only ('0' is 0, '007' is 7).
     * A date, a sign, a decimal, an empty or a missing header gives null: the caller picks its own wait.
     */
    private function retryAfter(Response $response): ?int
    {
        $value = $response->header('Retry-After');

        return ctype_digit($value) ? (int) $value : null;
    }

    /**
     * The only place that puts the API key on a request (never for the public pricing call).
     * Never follows a redirect (it would resend the key).
     *
     * @throws PixelforgeError when the key is needed and not configured
     */
    private function newRequest(bool $authenticated): PendingRequest
    {
        $request = Http::withoutRedirecting();

        if ($authenticated) {
            $key = config('services.pixelforge.key');

            if (! is_string($key) || $key === '') {
                throw new PixelforgeError('Pixelforge API key is not configured');
            }

            $request = $request->withToken($key);
        }

        return $request
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout(15);
    }

    /**
     * A provider may echo the key in its message: never let it reach an exception.
     */
    private function redact(string $message): string
    {
        $key = config('services.pixelforge.key');

        return is_string($key) && $key !== '' ? str_replace($key, '[redacted]', $message) : $message;
    }
}
