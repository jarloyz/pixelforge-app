<?php

declare(strict_types=1);

namespace App\Infrastructure\Pixelforge;

use App\Infrastructure\Pixelforge\Exceptions\PixelforgeError;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

final class PixelforgeClient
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
        return $this->send('GET', '/generations/'.rawurlencode($id));
    }

    /**
     * Run one request and return the decoded body or throw a PixelforgeError. Never retries.
     *
     * The request and the response (which can carry the key in their headers) stay inside this method:
     * they are never an argument of a call that can throw, so no exception trace can hold them.
     *
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     *
     * @throws PixelforgeError
     */
    private function send(string $method, string $path, array $parameters = [], ?string $idempotencyKey = null): array
    {
        $request = $this->newRequest();

        if ($idempotencyKey !== null) {
            $request = $request->withHeaders(['Idempotency-Key' => $idempotencyKey]);
        }

        $url = rtrim((string) config('services.pixelforge.base_url'), '/').$path;

        try {
            $response = $method === 'POST' ? $request->post($url, $parameters) : $request->get($url);
        } catch (ConnectionException) {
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

            throw new PixelforgeError($message, $status, $code);
        }

        // A generation is a JSON object: anything else in a 2xx answer is not what the API documents.
        $decoded = str_starts_with($body, '{') ? json_decode($body, true) : null;

        if (! is_array($decoded)) {
            throw new PixelforgeError('Pixelforge returned an unexpected response body (HTTP '.$status.')', $status);
        }

        return $decoded;
    }

    /**
     * The only place that puts the API key on a request.
     */
    private function newRequest(): PendingRequest
    {
        return Http::withToken((string) config('services.pixelforge.key'))
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout(15);
    }

    /**
     * A provider may echo the key in its message: never let it reach an exception.
     */
    private function redact(string $message): string
    {
        $key = (string) config('services.pixelforge.key');

        return $key === '' ? $message : str_replace($key, '[redacted]', $message);
    }
}
