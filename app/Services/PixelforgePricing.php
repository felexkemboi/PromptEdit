<?php

namespace App\Services;

use App\Support\Money;

final class PixelforgePricing
{
    public function providerCost(
        int $inputTokens,
        int $outputTokens,
        string $size,
        string $quality
    ): int {
        $sizeMult = (float) (config("pixelforge.multipliers.size.$size") ?? 1.0);
        $qualityMult = (float) (config("pixelforge.multipliers.quality.$quality") ?? 1.0);

        $inputMicros = Money::fromTokens($inputTokens, config('pixelforge.rates.input_per_1k'));
        $outputMicros = Money::fromTokens($outputTokens, config('pixelforge.rates.output_per_1k'));

        $combined = (int) ceil($inputMicros * $sizeMult * $qualityMult)
                  + (int) ceil($outputMicros * $sizeMult * $qualityMult);

        return $combined;
    }

    /**
     * Estimate for the generate page — output tokens unknown, use heuristic.
     */
    public function estimate(int $promptTokens, string $size, string $quality): array
    {
        $expectedOutput = (int) (config("pixelforge.expected_output_tokens.$size.$quality") ?? 400);
        $provider = $this->providerCost($promptTokens, $expectedOutput, $size, $quality);
        $user = Money::applyMarkup($provider, config('pixelforge.markup_percent'));

        return [
            'provider_micros' => $provider,
            'user_micros' => $user,
        ];
    }

    /**
     * Actual cost once Pixelforge reports usage on success.
     */
    public function actual(
        int $inputTokens,
        int $outputTokens,
        string $size,
        string $quality
    ): array {
        $provider = $this->providerCost($inputTokens, $outputTokens, $size, $quality);
        $user = Money::applyMarkup($provider, config('pixelforge.markup_percent'));

        return [
            'provider_micros' => $provider,
            'user_micros' => $user,
        ];
    }
}
