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
        $msg = $body['error']['message'] ?? $body['message'] ?? "Pixelforge HTTP {$resp->status()}";

        return new self($msg, $resp->status(), $body);
    }

    /** User-facing message for the UI. */
    public function userMessage(): string
    {
        return match (true) {
            $this->httpStatus === 429 => 'Rate limited by Pixelforge. Please try again shortly.',
            $this->httpStatus >= 500 => 'Pixelforge is having issues. Please try again.',
            $this->httpStatus === 402 => 'Pixelforge account out of credit.',
            default => $this->getMessage(),
        };
    }
}
