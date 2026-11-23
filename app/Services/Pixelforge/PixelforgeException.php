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
        $body = $resp->json();
        return new self(
            self::extractMessage($body),
            $resp->status(),
            $body,
        );
    }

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
