<?php

namespace App\Services\Generation;

use App\Models\Generation;
use App\Services\CreditLedger;
use App\Services\PixelforgePricing;

final class GenerationFinalizer
{
    public function __construct(private PixelforgePricing $pricing) {}

    /**
     * Mark success. MUST be called inside a transaction with the row locked.
     */
public function succeed(Generation $gen, array $data): void
{
    if ($gen->isTerminal()) {
        return;
    }

    $usage = $data['usage'] ?? [];
    $rates = $data['rates'] ?? config('pixelforge.rates'); // fallback to config if webhook omits rates

    $cost = $this->pricing->actual($usage, $rates);

    $gen->update([
        'status'               => 'succeeded',
        'input_tokens'         => ($usage['input_text_tokens'] ?? 0) + ($usage['input_image_tokens'] ?? 0),
        'output_tokens'        => $usage['output_tokens'] ?? 0,
        'provider_cost_micros' => $cost['provider_micros'],
        'actual_cost_micros'   => $cost['user_micros'],
        'output_image_url'     => $data['output']['image_url'] ?? null,
        'completed_at'         => now(),
    ]);

    if (config('features.balances')) {
        app(CreditLedger::class)->charge($gen);
    }
}

    /**
     * Mark failed. Free. MUST be called inside a transaction with the row locked.
     */
    public function fail(Generation $gen, string $message): void
    {
        if ($gen->isTerminal()) {
            return;
        }

        $gen->update([
            'status' => 'failed',
            'error_message' => $message,
            'provider_cost_micros' => 0,
            'actual_cost_micros' => 0,
            'completed_at' => now(),
        ]);
    }

    /** Only advance queued → processing; never regress a terminal state. */
    public function markProcessing(Generation $gen): void
    {
        if ($gen->status === 'queued') {
            $gen->update(['status' => 'processing']);
        }
    }
}
