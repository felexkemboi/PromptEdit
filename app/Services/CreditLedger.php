<?php

namespace App\Services;

use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class CreditLedger
{
    /**
     * Debit the user for a completed generation.
     *
     * Idempotent: safe to call twice for the same generation.
     * MUST be called inside a DB transaction that has the generation row locked
     * (GenerationFinalizer::succeed guarantees this).
     */
    public function charge(Generation $gen): void
    {
        $amount = (int) $gen->actual_cost_micros;

        if ($amount <= 0) {
            return; // failed or free generation — nothing to charge
        }

        // Idempotency belt: never write two ledger rows for one generation.
        $already = CreditTransaction::query()
            ->where('reference_type', Generation::class)
            ->where('reference_id', $gen->id)
            ->where('type', 'generation_charge')
            ->exists();

        if ($already) {
            return;
        }

        $user = User::query()->lockForUpdate()->find($gen->user_id);

        // Allow balance to go negative: the generation already happened,
        // the actual cost is real, and refusing to record it would mean
        // we lose money silently. Documented as a known limitation.
        $user->decrement('credit_balance_micros', $amount);

        CreditTransaction::create([
            'user_id' => $user->id,
            'amount_micros' => -$amount,
            'type' => 'generation_charge',
            'reference_type' => Generation::class,
            'reference_id' => $gen->id,
        ]);
    }

    /**
     * Add credits (fake purchase for the stretch goal).
     */
    public function purchase(User $user, int $micros): void
    {
        if ($micros <= 0) {
            return;
        }

        DB::transaction(function () use ($user, $micros) {
            $locked = User::query()->lockForUpdate()->find($user->id);
            $locked->increment('credit_balance_micros', $micros);

            CreditTransaction::create([
                'user_id' => $locked->id,
                'amount_micros' => $micros,
                'type' => 'purchase',
            ]);
        });
    }
}
