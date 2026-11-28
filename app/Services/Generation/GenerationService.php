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
use Illuminate\Support\Str;

final class GenerationService
{
    public function __construct(
        private PixelforgeClient $client,
        private PixelforgePricing $pricing,
    ) {}

    public function submit(User $user, array $input): Generation
    {
        $promptTokens = TokenEstimator::forPrompt($input['prompt']);
        $estimate = $this->pricing->estimate($promptTokens, $input['quality']);

        return DB::transaction(function () use ($user, $input, $estimate) {
            if (config('features.balances') && $user->credit_balance_micros < $estimate['user_micros']) {
                throw new \DomainException('Insufficient credits for this generation.');
            }

            $gen = $user->generations()->create([
                'prompt'                => $input['prompt'],
                'size'                  => $input['size'],
                'quality'               => $input['quality'],
                'reference_image_urls'  => $input['reference_image_urls'] ?? [],
                'status'                => 'queued',
                'estimated_cost_micros' => $estimate['user_micros'],
            ]);

            try {
                $resp = $this->client->createGeneration($input, "gen-{$gen->id}-" . Str::uuid());
                $gen->update(['provider_request_id' => $resp['id']]);
            } catch (PixelforgeException $e) {
                $gen->update([
                    'status'               => 'failed',
                    'error_message'        => $e->userMessage(),
                    'actual_cost_micros'   => 0,
                    'provider_cost_micros' => 0,
                    'completed_at'         => now(),
                ]);
                return $gen;
            }

            PollGenerationJob::dispatch($gen->id)->delay(now()->addSeconds(10));

            return $gen;
        });
    }
}
