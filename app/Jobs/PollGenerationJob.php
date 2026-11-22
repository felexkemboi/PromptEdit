<?php

namespace App\Jobs;

use App\Models\Generation;
use App\Services\Generation\GenerationFinalizer;
use App\Services\Pixelforge\PixelforgeClient;
use App\Services\Pixelforge\PixelforgeException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Queue\InteractsWithQueue;

class PollGenerationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 20;

    public function __construct(public int $generationId) {}

    public function handle(PixelforgeClient $client, GenerationFinalizer $finalizer): void
    {
        $gen = Generation::find($this->generationId);
        if (! $gen || $gen->isTerminal()) {
            return;
        }

        try {
            $resp = $client->getGeneration($gen->provider_request_id);
        } catch (PixelforgeException $e) {
            Log::warning('poll failed', ['id' => $this->generationId, 'msg' => $e->getMessage()]);
            $this->release(now()->addSeconds(30));
            return;
        }

        DB::transaction(function () use ($gen, $resp, $finalizer) {
            $locked = Generation::lockForUpdate()->find($gen->id);
            if (! $locked || $locked->isTerminal()) {
                return;
            }
            match ($resp['status']) {
                'succeeded' => $finalizer->succeed($locked, $resp),
                'failed' => $finalizer->fail($locked, $resp['error'] ?? 'failed'),
                'processing' => $finalizer->markProcessing($locked),
                default => null,
            };
        });

        if (! $gen->fresh()->isTerminal()) {
            $this->release(now()->addSeconds(10));
        }
    }
}
