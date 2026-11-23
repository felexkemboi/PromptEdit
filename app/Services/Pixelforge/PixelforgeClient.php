<?php

namespace App\Services\Pixelforge;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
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
            (string) config("pixelforge.base_url"),
            (string) config("pixelforge.api_key"),
        );
    }

    public function createGeneration(array $input, string $idempotencyKey): array
    {
        try {
            $resp = $this->request()
                ->withHeaders(["Idempotency-Key" => $idempotencyKey])
                ->post("/v1/generations", [
                    "prompt"           => $input["prompt"],
                    "size"             => $input["size"],
                    "quality"          => $input["quality"],
                    "reference_images" => $input["reference_image_urls"] ?? [],
                ]);
        } catch (ConnectionException $e) {
            throw new PixelforgeException("Pixelforge network error: " . $e->getMessage());
        }

        if ($resp->failed()) {
            throw PixelforgeException::fromResponse($resp);
        }

        $data = $resp->json() ?? [];
        $id = $data["id"] ?? null;
        if (! $id) {
            throw new PixelforgeException("Pixelforge create response missing id", $resp->status(), $data);
        }

        return [
            "id"     => (string) $id,
            "status" => (string) ($data["status"] ?? "queued"),
        ];
    }

    public function getGeneration(string $providerId): array
    {
        try {
            $resp = $this->request()->get("/v1/generations/{$providerId}");
        } catch (ConnectionException $e) {
            throw new PixelforgeException("Pixelforge network error: " . $e->getMessage());
        }

        if ($resp->failed()) {
            throw PixelforgeException::fromResponse($resp);
        }

        $body = $resp->json() ?? [];
        $status = (string) ($body["status"] ?? "unknown");
        if ($status === "completed") {
            $status = "succeeded";
        }

        return [
            "status" => $status,
            "usage"  => $body["usage"] ?? null,
            "rates"  => $body["rates"] ?? null,
            "output" => isset($body["image_url"]) ? ["image_url" => $body["image_url"]] : null,
            "error"  => is_string($body["error"] ?? null) ? $body["error"] : null,
        ];
    }

    public function getUsage(array $query = []): array
    {
        try {
            $resp = $this->request()->get("/v1/usage", $query);
        } catch (ConnectionException $e) {
            throw new PixelforgeException("Pixelforge network error: " . $e->getMessage());
        }

        if ($resp->failed()) {
            throw PixelforgeException::fromResponse($resp);
        }

        return $resp->json() ?? [];
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->withToken($this->apiKey)
            ->acceptJson()
            ->asJson()
            ->timeout(30)
            ->retry(
                times: 3,
                sleepMilliseconds: fn (int $attempt) => 250 * (2 ** $attempt),
                when: function (\Throwable $e) {
                    if ($e instanceof RequestException) {
                        $status = $e->response->status();
                        return $status === 429 || $status >= 500;
                    }
                    return true;
                },
                throw: false,
            )
            ->beforeSending(function ($request) {
                Log::debug("pixelforge request", [
                    "method" => $request->method(),
                    "url"    => $request->url(),
                ]);
            });
    }
}