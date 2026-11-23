<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;

class HistoryController extends Controller
{
    public function index(Request $request)
    {
        /** @var \App\Models\User $user */
        $user = $request->user();

        $generations = $user->generations()
            ->latest()
            ->paginate(20)
            ->through(fn ($g) => [
                'id'                    => $g->id,
                'prompt'                => $g->prompt,
                'size'                  => $g->size,
                'quality'               => $g->quality,
                'status'                => $g->status,
                'estimated_cost_micros' => $g->estimated_cost_micros,
                'actual_cost_micros'    => $g->actual_cost_micros,
                'provider_cost_micros'  => $g->provider_cost_micros,
                'output_image_url'      => $g->output_image_url,
                'error_message'         => $g->error_message,
                'created_at'            => $g->created_at->toIso8601String(),
                'completed_at'          => $g->completed_at?->toIso8601String(),
            ]);

        $hasPending = $user->generations()
            ->whereIn('status', ['queued', 'processing'])
            ->exists();

        return Inertia::render('History', [
            'generations' => $generations,
            'hasPending'  => $hasPending,
        ]);
    }
}
