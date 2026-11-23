<?php

namespace App\Services\Generation;

use App\Jobs\PollGenerationJob;
use App\Models\Generation;
use App\Models\User;
use App\Services\Pixelforge\PixelforgeClient;
use App\Services\Pixelforge\PixelforgeException;
use App\Services\PixelforgePricing;
use App\Services\TokenEstimator;
use Illuminate\Support\Facades\DB;

final class GenerationService
{
    public function __construct(
        private PixelforgeClient $client,
        private PixelforgePricing $pricing,
    ) {}

    /**
     * @param array{prompt:string, size:string, quality:string, reference_image_urls?:array} $input
     */
    public function submit(User $user, array $input): Generation
    {
        $promptTokens = TokenEstimator::forPrompt($input['prompt']);
        $estimate = $this->pricing->estimate($promptTokens, $input['size'], $input['quality']);

        return DB::transaction(function () use ($user, $input, $estimate) {
            if (config('features.balances') && $user->credit_balance_micros < $estimate['user_micros']) {
                throw new \App\Exceptions\InsufficientCreditsException();
            }

            $gen = $user->generations()->create([
                'prompt' => $input['prompt'],
                'size' => $input['size'],
                'quality' => $input['quality'],
                'reference_image_urls' => $input['reference_image_urls'] ?? [],
                'status' => 'queued',
                'estimated_cost_micros' => $estimate['user_micros'],
            ]);

            try {
                $resp = $this->client->createGeneration($input, "gen-{$gen->id}");
                $gen->update(['provider_request_id' => $resp['id']]);
            } catch (PixelforgeException $e) {
                $gen->update([
                    'status' => 'failed',
                    'error_message' => $e->userMessage(),
                    'actual_cost_micros' => 0,
                    'provider_cost_micros' => 0,
                    'completed_at' => now(),
                ]);
                return $gen;
            }

            // Safety net: poll in case the webhook is lost
            PollGenerationJob::dispatch($gen->id)->delay(now()->addSeconds(10));

            return $gen;
        });
    }
}
