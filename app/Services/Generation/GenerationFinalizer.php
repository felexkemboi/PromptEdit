<?php

namespace App\Services\Generation;

use App\Models\Generation;
use App\Services\CreditLedger;
use App\Services\PixelforgePricing;

final class GenerationFinalizer
{
    public function __construct(private PixelforgePricing $pricing) {}

    public function succeed(Generation $gen, array $data): void
    {
        if ($gen->isTerminal()) {
            return;
        }

        $usage = $data['usage'] ?? [];
        $rates = $data['rates'] ?? config('pixelforge.rates');

        $cost = $this->pricing->actual($usage, $rates);

        $inputText  = (int) ($usage['input_text_tokens'] ?? 0);
        $inputImage = (int) ($usage['input_image_tokens'] ?? 0);

        $gen->update([
            'status'               => 'succeeded',
            'input_tokens'         => $inputText + $inputImage,
            'output_tokens'        => (int) ($usage['output_tokens'] ?? 0),
            'provider_cost_micros' => $cost['provider_micros'],
            'actual_cost_micros'   => $cost['user_micros'],
            'output_image_url'     => $data['output']['image_url'] ?? null,
            'completed_at'         => now(),
        ]);

        if (config('features.balances')) {
            app(CreditLedger::class)->charge($gen);
        }
    }

    public function fail(Generation $gen, string $message): void
    {
        if ($gen->isTerminal()) {
            return;
        }

        $gen->update([
            'status'               => 'failed',
            'error_message'        => $message,
            'provider_cost_micros' => 0,
            'actual_cost_micros'   => 0,
            'completed_at'         => now(),
        ]);
    }

    public function markProcessing(Generation $gen): void
    {
        if ($gen->status === 'queued') {
            $gen->update(['status' => 'processing']);
        }
    }
}
