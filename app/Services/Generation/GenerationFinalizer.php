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
            return; // idempotent — already finalized
        }

        $usage = $data['usage'] ?? [];
        $inputTokens = (int) ($usage['input_tokens'] ?? 0);
        $outputTokens = (int) ($usage['output_tokens'] ?? 0);

        $cost = $this->pricing->actual($inputTokens, $outputTokens, $gen->size, $gen->quality);

        $gen->update([
            'status' => 'succeeded',
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
            'provider_cost_micros' => $cost['provider_micros'],
            'actual_cost_micros' => $cost['user_micros'],
            'output_image_url' => $data['output']['image_url'] ?? $data['output']['url'] ?? null,
            'completed_at' => now(),
        ]);

        // Stretch: debit the balance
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
