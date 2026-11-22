<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\Pixelforge\PixelforgeWebhookProcessor;
use App\Services\Pixelforge\WebhookVerifier;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\WebhookEvent;

final class PixelforgeWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        WebhookVerifier $verifier,
        PixelforgeWebhookProcessor $processor,
    ) {
        if (! $verifier->valid($request)) {
            return response('invalid signature', 401);
        }

        $payload = $request->json()->all();
        $eventId = $payload['id'] ?? null;
        if (! $eventId) {
            return response('missing event id', 400);
        }

        try {
            DB::transaction(function () use ($eventId, $payload, $processor) {
                $event = WebhookEvent::create([
                    'provider_event_id' => $eventId,
                    'type' => $payload['type'] ?? 'unknown',
                    'payload' => $payload,
                ]);

                $processor->process($event);
                $event->update(['processed_at' => now()]);
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23505') { // pgsql unique violation
                return response('duplicate', 200);
            }
            throw $e;
        }

        return response('ok', 200);
    }
}
