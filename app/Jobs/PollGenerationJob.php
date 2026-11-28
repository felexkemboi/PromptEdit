<?php

namespace App\Jobs;

use App\Models\Generation;
use App\Services\Generation\GenerationFinalizer;
use App\Services\Pixelforge\PixelforgeClient;
use App\Services\Pixelforge\PixelforgeException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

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

        $shouldRetry = false;

        DB::transaction(function () use ($gen, $resp, $finalizer, &$shouldRetry) {
            $locked = Generation::lockForUpdate()->find($gen->id);
            if (! $locked || $locked->isTerminal()) {
                return;
            }

            switch ($resp['status']) {
                case 'succeeded':
                    $finalizer->succeed($locked, $resp);
                    break;
                case 'failed':
                    $finalizer->fail($locked, $resp['error'] ?? 'Generation failed');
                    break;
                case 'processing':
                    $finalizer->markProcessing($locked);
                    $shouldRetry = true;
                    break;
                default:
                    $shouldRetry = true;
            }
        });

        if ($shouldRetry) {
            $this->release(now()->addSeconds(10));
        }
    }
}
