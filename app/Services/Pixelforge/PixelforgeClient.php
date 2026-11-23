<?php

namespace App\Services\Pixelforge;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class PixelforgeClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiKey,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            (string) config('pixelforge.base_url'),
            (string) config('pixelforge.api_key'),
        );
    }

    /**
     * Submit a generation.
     *
     * @param array{prompt:string,size:string,quality:string,reference_image_urls?:array} $input
     * @return array{id:string,status:string}
     * @throws PixelforgeException
     */
    public function createGeneration(array $input, string $idempotencyKey): array
    {
        $resp = $this->request()
            // Idempotency-Key prevents double-submits if the network drops
            // after Pixelforge accepted the request. Verify the exact header
            // name in the docs — some providers use "Idempotency-Key",
            // others "X-Idempotency-Key".
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post('/v1/generations', [
                'prompt'           => $input['prompt'],
                'size'             => $input['size'],
                'quality'          => $input['quality'],
                'reference_images' => $input['reference_image_urls'] ?? [],
            ]);

        if (! $resp->successful()) {
            throw PixelforgeException::fromResponse($resp);
        }

        $data = $resp->json() ?? [];

        // TODO: verify the identifier field. Likely "id"; Pixazo-style
        // APIs use "request_id". Normalize to "id" either way.
        $id = $data['id']
            ?? $data['request_id']
            ?? $data['generation_id']
            ?? throw new PixelforgeException('Pixelforge create response missing id');

        return [
            'id'     => (string) $id,
            'status' => (string) ($data['status'] ?? 'queued'),
        ];
    }

    /**
     * Poll a generation's current state.
     *
     * @return array{status:string, usage?:array, output?:array, error?:string}
     * @throws PixelforgeException
     */
    public function getGeneration(string $providerId): array
    {
        $resp = $this->request()->get("/v1/generations/{$providerId}");

        if (! $resp->successful()) {
            throw PixelforgeException::fromResponse($resp);
        }

        $data = $resp->json() ?? [];

        // Pixelforge might wrap the payload in "data" or return it at the top.
        $body = $data['data'] ?? $data;

        // TODO: confirm status values. Common: "queued", "processing",
        // "succeeded", "failed". Pixevo uses "completed" instead of
        // "succeeded" — normalize both here.
        $status = (string) ($body['status'] ?? 'unknown');
        if ($status === 'completed') {
            $status = 'succeeded';
        }

        return [
            'status' => $status,
            'usage'  => $body['usage'] ?? null,
            'rates'  => $body['rates'] ?? null,
            'output' => isset($body['image_url'])   ? ['image_url' => $body['image_url']]: ($body['output'] ?? null),
            'error'  => is_string($body['error'] ?? null) ? $body['error'] : null,
        ];

    }

    /**
     * Usage report for reconciliation (stretch goal).
     */
    public function getUsage(array $query = []): array
    {
        $resp = $this->request()->get('/v1/usage', $query);

        if (! $resp->successful()) {
            throw PixelforgeException::fromResponse($resp);
        }

        return $resp->json() ?? [];
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            // TODO: confirm auth style. Pixelforge.ai uses "Authorization:
            // Bearer pf_live_...". Pixazo uses "Ocp-Apim-Subscription-Key".
            // Use whichever the docs say. withToken() sends Bearer.
            ->withToken($this->apiKey)
            ->acceptJson()
            ->asJson()
            ->timeout(30)
            // Retry on 429, 5xx, and network errors. Never retry 4xx client
            // errors — a bad prompt will not get better on retry.
            ->retry(
                times: 3,
                sleepMilliseconds: fn (int $attempt) => 250 * (2 ** $attempt),
                when: function (\Throwable $e) {
                    if ($e instanceof \Illuminate\Http\Client\RequestException) {
                        $status = $e->response?->status() ?? 0;
                        return $status === 429 || $status >= 500;
                    }
                    return true; // network error
                },
                throw: true,
            )
            ->beforeSending(function ($request) {
                // Never log the Authorization header. Log only method + URL.
                Log::debug('pixelforge request', [
                    'method' => $request->method(),
                    'url'    => $request->url(),
                ]);
            });
    }
}
