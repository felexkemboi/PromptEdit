<?php

namespace App\Services\Pixelforge;

use App\Models\Generation;
use App\Models\WebhookEvent;
use App\Services\Generation\GenerationFinalizer;

final class PixelforgeWebhookProcessor
{
    public function __construct(private GenerationFinalizer $finalizer) {}

    public function process(WebhookEvent $event): void
    {
        $data = $event->payload['data'] ?? [];
        // TODO: confirm field name from docs — could be 'generation_id', 'id', etc.
        $providerId = $data['generation_id'] ?? $data['id'] ?? null;
        if (! $providerId) {
            return;
        }

        $gen = Generation::where('provider_request_id', $providerId)
            ->lockForUpdate()
            ->first();
        if (! $gen) {
            return; // unknown — logged by the outer transaction
        }

        match ($event->payload['type'] ?? null) {
            'generation.processing' => $this->finalizer->markProcessing($gen),
            'generation.succeeded' => $this->finalizer->succeed($gen, $data),
            'generation.failed' => $this->finalizer->fail($gen, $data['error'] ?? 'failed'),
            default => null,
        };
    }
}
