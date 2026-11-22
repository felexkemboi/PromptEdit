<?php

namespace App\Services\Pixelforge;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Services\Pixelforge\PixelforgeException;


final class PixelforgeClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiKey,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            config('pixelforge.base_url'),
            config('pixelforge.api_key'),
        );
    }

    /**
     * Submit a generation request.
     *
     * @return array{ id: string, status: string }  // normalized
     * @throws PixelforgeException
     */
    public function createGeneration(array $input, string $idempotencyKey): array
    {
        $resp = $this->request()
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post('/v1/generations', [
                // TODO: map $input to Pixelforge's field names from the docs.
                // Expected something like:
                'prompt' => $input['prompt'],
                'size' => $input['size'],
                'quality' => $input['quality'],
                'reference_images' => $input['reference_image_urls'] ?? [],
            ]);

        if (! $resp->successful()) {
            throw PixelforgeException::fromResponse($resp);
        }

        $data = $resp->json();

        // TODO: verify field names from docs. Normalize to {id, status}.
        return [
            'id' => $data['id'] ?? throw new PixelforgeException('Missing id in create response'),
            'status' => $data['status'] ?? 'queued',
        ];
    }

    /**
     * Fetch a generation's current state.
     *
     * @return array{ status: string, usage?: array, output?: array, error?: string }
     */
    public function getGeneration(string $providerId): array
    {
        $resp = $this->request()->get("/v1/generations/{$providerId}");

        if (! $resp->successful()) {
            throw PixelforgeException::fromResponse($resp);
        }

        $data = $resp->json();

        // TODO: verify field names from docs. Normalize.
        return [
            'status' => $data['status'] ?? 'unknown',
            'usage' => $data['usage'] ?? null,
            'output' => $data['output'] ?? null,
            'error' => $data['error'] ?? null,
        ];
    }

    /**
     * Usage report for the admin reconciliation.
     */
    public function getUsage(array $query = []): array
    {
        $resp = $this->request()->get('/v1/usage', $query);

        if (! $resp->successful()) {
            throw PixelforgeException::fromResponse($resp);
        }

        return $resp->json();
    }

    private function request()
    {
        return Http::baseUrl($this->baseUrl)
            ->withToken($this->apiKey)
            ->acceptJson()
            ->timeout(30)
            ->retry(3, function (int $attempt, \Throwable $e) {
                // Retry on 429 and 5xx only — never on 4xx client errors
                if ($e instanceof \Illuminate\Http\Client\RequestException) {
                    $status = $e->response?->status() ?? 0;
                    return $status === 429 || $status >= 500;
                }
                return true; // network errors — retry
            }, throw: true)
            ->beforeSending(fn ($req) => Log::debug('pixelforge request', [
                'method' => $req->method(),
                'url' => $req->url(),
            ]));
    }
}
