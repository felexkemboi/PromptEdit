<?php

namespace App\Services;

final class PixelforgePricing
{
    /** Rate keys in the order Pixelforge returns them. */
    private const RATE_KEYS = [
        'input_text_tokens',
        'input_image_tokens',
        'output_tokens',
        'reasoning_tokens',
    ];

    /**
     * Compute provider cost in microdollars from usage + rates.
     *
     * Both shapes come straight from Pixelforge's response. Because
     *  $X per 1,000,000 tokens  ≡  X micros per token,
     * the math is simply sum(tokens × rate) rounded up.
     *
     * @param array<string,int>    $usage  e.g. ['output_tokens' => 4300, ...]
     * @param array<string,string> $rates  e.g. ['output_tokens' => '40.00', ...]
     */
    public function providerCost(array $usage, array $rates): int
    {
        $total = 0.0;
        foreach (self::RATE_KEYS as $key) {
            $tokens = (int) ($usage[$key] ?? 0);
            $rate   = (float) ($rates[$key] ?? 0);
            if ($tokens > 0 && $rate > 0) {
                $total += $tokens * $rate;
            }
        }
        return (int) ceil($total);
    }

    /** Apply 25% markup, round up. */
    public function applyMarkup(int $providerMicros): int
    {
        if ($providerMicros <= 0) {
            return 0;
        }
        // ceil(x * 1.25) = ceil(x * 5 / 4) = (x * 5 + 3) / 4
        return intdiv($providerMicros * 5 + 3, 4);
    }

    /**
     * Actual cost from a completed generation response.
     * Uses the API's own rates — guarantees reconciliation with /v1/usage.
     *
     * @return array{provider_micros:int, user_micros:int}
     */
    public function actual(array $usage, array $rates): array
    {
        $provider = $this->providerCost($usage, $rates);
        return [
            'provider_micros' => $provider,
            'user_micros'     => $this->applyMarkup($provider),
        ];
    }

    /**
     * Pre-submit estimate for the generate page. Uses config rates +
     * heuristic output tokens. Accuracy: within ~2x based on one sample.
     *
     * @return array{provider_micros:int, user_micros:int}
     */
    public function estimate(int $promptTokens, string $quality): array
    {
        $expectedOutput = (int) (config("pixelforge.expected_output_tokens.$quality") ?? 2200);
        $expectedReasoning = (int) round($expectedOutput * (float) config('pixelforge.expected_reasoning_ratio', 0.322));

        $usage = [
            'input_text_tokens'  => $promptTokens,
            'input_image_tokens' => 0,
            'output_tokens'      => $expectedOutput,
            'reasoning_tokens'   => $expectedReasoning,
        ];

        $provider = $this->providerCost($usage, config('pixelforge.rates'));
        return [
            'provider_micros' => $provider,
            'user_micros'     => $this->applyMarkup($provider),
        ];
    }
}
