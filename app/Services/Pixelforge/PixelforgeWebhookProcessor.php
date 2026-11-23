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
        $payload = $event->payload;
        $type = $payload['type'] ?? '';
        $data = $payload['data'] ?? [];

        $providerId = $data['id'] ?? $data['generation_id'] ?? null;
        if (! $providerId) {
            return;
        }

        $gen = Generation::where('provider_request_id', $providerId)
            ->lockForUpdate()
            ->first();
        if (! $gen) {
            return;
        }

        $normalized = [
            'usage'  => $data['usage'] ?? null,
            'rates'  => $data['rates'] ?? null,
            'output' => isset($data['image_url'])
                ? ['image_url' => $data['image_url']]
                : ($data['output'] ?? null),
            'error'  => is_string($data['error'] ?? null)
                ? $data['error']
                : ($data['error']['message'] ?? null),
        ];

        match ($type) {
            'generation.processing' => $this->finalizer->markProcessing($gen),
            'generation.succeeded'  => $this->finalizer->succeed($gen, $normalized),
            'generation.failed'     => $this->finalizer->fail($gen, $normalized['error'] ?? 'Generation failed'),
            default                 => null,
        };
    }
}
