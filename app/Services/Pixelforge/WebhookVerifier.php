<?php

namespace App\Services\Pixelforge;

use Illuminate\Http\Request;

final class WebhookVerifier
{
    public function __construct(
        private readonly string $secret,
        private readonly int $toleranceSeconds = 300,
    ) {}

    public static function fromConfig(): self
    {
        return new self((string) config('pixelforge.webhook_secret'));
    }

    public function valid(Request $request): bool
    {
        // TODO: confirm header name. Likely "X-Pixelforge-Signature".
        //      Atelier uses "X-Atelier-Signature"; Stripe uses
        //      "Stripe-Signature". The docs will name it.
        $header = $request->header('X-Pixelforge-Signature', '');
        if ($header === '') {
            return false;
        }

        // Format: t=<unix>,v1=<hex_hmac_sha256>
        if (! preg_match('/t=(\d+),v1=([a-f0-9]+)/', $header, $m)) {
            return false;
        }
        [, $timestamp, $signature] = $m;

        // Replay protection: reject anything older than the tolerance window.
        if (abs(time() - (int) $timestamp) > $this->toleranceSeconds) {
            return false;
        }

        $rawBody = $request->getContent();
        $payload = $timestamp . '.' . $rawBody;
        $expected = hash_hmac('sha256', $payload, $this->secret);

        return hash_equals($expected, $signature);
    }
}
