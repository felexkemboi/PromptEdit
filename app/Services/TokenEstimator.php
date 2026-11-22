<?php

namespace App\Services;

final class TokenEstimator
{
    /**
     * Rough prompt-token estimate. Real tokenization lives server-side at
     * Pixelforge; this is what the *estimate* is based on. Documented as
     * approximate in the README.
     */
    public static function forPrompt(string $prompt): int
    {
        // ~4 chars per token is a reasonable heuristic
        return max(1, (int) ceil(strlen($prompt) / 4));
    }
}
