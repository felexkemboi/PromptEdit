<?php

namespace Tests\Unit;

use App\Services\PixelforgePricing;
use Tests\TestCase;

class PixelforgePricingTest extends TestCase
{
    public function test_known_rates_produce_expected_cost(): void
    {
        config([
            'pixelforge.rates.input_per_1k' => '0.001',
            'pixelforge.rates.output_per_1k' => '0.004',
            'pixelforge.multipliers.size.512x512' => 1.0,
            'pixelforge.multipliers.quality.standard' => 1.0,
            'pixelforge.markup_percent' => 25,
        ]);

        $pricing = new PixelforgePricing();
        $result = $pricing->actual(100, 200, '512x512', 'standard');

        // input: 100 tokens * $0.001/1k = $0.0001 = 100 micros
        // output: 200 tokens * $0.004/1k = $0.0008 = 800 micros
        // provider total: 900 micros
        $this->assertSame(900, $result['provider_micros']);
        // 900 * 1.25 = 1125 → ceil 1125
        $this->assertSame(1125, $result['user_micros']);
    }

    public function test_markup_always_rounds_up(): void
    {
        config([
            'pixelforge.rates.input_per_1k' => '0.001',
            'pixelforge.rates.output_per_1k' => '0.001',
            'pixelforge.multipliers.size.1x1' => 1.0,
            'pixelforge.multipliers.quality.q' => 1.0,
            'pixelforge.markup_percent' => 25,
        ]);

        $pricing = new PixelforgePricing();
        // 1 input token = 1 micro, 0 output → provider 1 micro, user ceil(1.25) = 2
        $result = $pricing->actual(1, 0, '1x1', 'q');
        $this->assertSame(1, $result['provider_micros']);
        $this->assertSame(2, $result['user_micros']);
    }
}
