<?php

namespace Tests\Unit;

use App\Services\PixelforgePricing;
use Tests\TestCase;

class PixelforgePricingTest extends TestCase
{
    public function test_real_usage_and_rates_produce_the_documented_cost(): void
    {
        $usage = [
            'input_text_tokens'  => 3,
            'input_image_tokens' => 0,
            'output_tokens'      => 4300,
            'reasoning_tokens'   => 1385,
        ];
        $rates = [
            'input_text_tokens'  => '5.00',
            'input_image_tokens' => '10.00',
            'output_tokens'      => '40.00',
            'reasoning_tokens'   => '12.50',
        ];

        $pricing = new PixelforgePricing();
        $cost = $pricing->actual($usage, $rates);

        $this->assertSame(189_328, $cost['provider_micros']);
        $this->assertSame(236_660, $cost['user_micros']);
    }

    public function test_zero_usage_costs_zero(): void
    {
        $pricing = new PixelforgePricing();
        $cost = $pricing->actual([], []);
        $this->assertSame(0, $cost['provider_micros']);
        $this->assertSame(0, $cost['user_micros']);
    }

    public function test_markup_always_rounds_up(): void
    {
        $pricing = new PixelforgePricing();
        $this->assertSame(2, $pricing->applyMarkup(1));
        $this->assertSame(5, $pricing->applyMarkup(4));
        $this->assertSame(0, $pricing->applyMarkup(0));
    }

    public function test_estimate_is_close_to_actual_for_high_quality(): void
    {
        config(['pixelforge.rates' => [
            'input_text_tokens'  => '5.00',
            'input_image_tokens' => '10.00',
            'output_tokens'      => '40.00',
            'reasoning_tokens'   => '12.50',
        ]]);
        config(['pixelforge.expected_output_tokens' => [
            'low' => 1100, 'medium' => 2200, 'high' => 4300,
        ]]);
        config(['pixelforge.expected_reasoning_ratio' => 0.322]);

        $pricing = new PixelforgePricing();
        $est = $pricing->estimate(promptTokens: 13, quality: 'high');

        // Pin the math: 13×5 + 4300×40 + 1385×12.5 = 189,377.5 → ceil 189,378
        $this->assertSame(189_378, $est['provider_micros']);
        $this->assertSame(236_723, $est['user_micros']); // ceil(189_378 × 5/4)

        // Sanity: within 1% of the real observed actual (189,328).
        $realActualProvider = 189_328;
        $this->assertLessThan(
            (int) ($realActualProvider * 1.01),
            $est['provider_micros'],
            'Estimator drifted more than 1% from a real completed generation'
        );
    }
}
