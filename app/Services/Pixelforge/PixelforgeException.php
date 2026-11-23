<?php

namespace App\Services\Pixelforge;

use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;

final class PixelforgeException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $httpStatus = 0,
        public readonly ?array $body = null,
    ) {
        parent::__construct($message);
    }

    /**
     * Build from a plain Laravel Response (success path that turned out non-2xx).
     */
    public static function fromResponse(Response $resp): self
    {
        return new self(
            self::extractMessage($resp->json()),
            $resp->status(),
            $resp->json(),
        );
    }

    /**
     * Build from the RequestException that `retry(throw: true)` raises on
     * non-retryable HTTP errors. This is the path the client actually hits
     * when Pixelforge returns 4xx — the exception escapes before we can
     * inspect $resp->successful().
     */
    public static function fromRequestException(RequestException $e): self
    {
        $resp = $e->response;
        return new self(
            self::extractMessage($resp->json()),
            $resp->status(),
            $resp->json(),
        );
    }

    /**
     * Pixelforge error body shape: {"error": {"message": "...", ...}}.
     * Fall through a few plausible shapes so an unexpected payload still
     * produces a usable message rather than an empty string.
     */
    private static function extractMessage(?array $body): string
    {
        if (! is_array($body)) {
            return 'Pixelforge returned an unparseable response';
        }

        return $body['error']['message']
            ?? (is_string($body['error'] ?? null) ? $body['error'] : null)
            ?? $body['message']
            ?? 'Pixelforge error';
    }

    public function userMessage(): string
    {
        return match (true) {
            $this->httpStatus === 429 => 'Pixelforge rate limit hit. Please try again in a moment.',
            $this->httpStatus === 503 => 'Pixelforge is overloaded. Please try again shortly.',
            $this->httpStatus === 402 => 'Pixelforge account is out of credit.',
            $this->httpStatus === 401 => 'Pixelforge rejected our API key.',
            $this->httpStatus >= 500 => 'Pixelforge had a server error. Please try again.',
            $this->httpStatus === 422 => 'Pixelforge rejected the request: ' . $this->getMessage(),
            default                   => $this->getMessage(),
        };
    }
}
