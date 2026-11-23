<?php

namespace App\Services\Pixelforge;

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

    public static function fromResponse(Response $resp): self
    {
        $body = $resp->json() ?: null;
        $msg = $body['error']['message']
            ?? $body['message']
            ?? "Pixelforge HTTP {$resp->status()}";

        return new self($msg, $resp->status(), $body);
    }

    /**
     * User-facing message for the UI. The assessment says failures should be
     * visible and understandable, so map the noisy HTTP reality to something
     * a human can act on.
     */
    public function userMessage(): string
    {
        return match (true) {
            $this->httpStatus === 429 => 'Pixelforge rate limit hit. Please try again in a moment.',
            $this->httpStatus === 503 => 'Pixelforge is overloaded. Please try again shortly.',
            $this->httpStatus >= 500 => 'Pixelforge had a server error. Please try again.',
            $this->httpStatus === 402 => 'Pixelforge account is out of credit.',
            $this->httpStatus === 401 => 'Pixelforge rejected our API key. Check .env.',
            default => $this->getMessage(),
        };
    }
}
