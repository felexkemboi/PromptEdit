<?php

namespace App\Services;

final class TokenEstimator
{
    public static function forPrompt(string $prompt): int
    {
        return max(1, (int) ceil(mb_strlen($prompt) / 4));
    }
}
