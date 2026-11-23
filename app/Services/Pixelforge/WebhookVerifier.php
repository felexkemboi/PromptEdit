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
        $header = $request->header('X-Pixelforge-Signature', '');
        if ($header === '') {
            return false;
        }

        if (! preg_match('/t=(\d+),v1=([a-f0-9]+)/', $header, $m)) {
            return false;
        }
        [, $timestamp, $signature] = $m;

        if (abs(time() - (int) $timestamp) > $this->toleranceSeconds) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $request->getContent(), $this->secret);

        return hash_equals($expected, $signature);
    }
}
