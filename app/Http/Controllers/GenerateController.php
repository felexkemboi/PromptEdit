<?php

namespace App\Http\Controllers;

use App\Exceptions\InsufficientCreditsException;
use App\Services\Generation\GenerationService;
use App\Services\PixelforgePricing;
use App\Services\TokenEstimator;
use App\Support\Money;
use Illuminate\Http\Request;
use Inertia\Inertia;

class GenerateController extends Controller
{
    public function index(Request $request)
    {
        /** @var \App\Models\User $user */
        $user = $request->user();

        return Inertia::render('Generate', [
            'sizes'     => config('pixelforge.sizes'),
            'qualities' => config('pixelforge.qualities'),
            'balance'   => (int) $user->credit_balance_micros,
            'balancesEnabled' => (bool) config('features.balances'),
        ]);
    }

    public function estimate(Request $request, PixelforgePricing $pricing)
    {
        $data = $request->validate([
            'prompt'  => 'required|string|max:4000',
            'size'    => 'required|in:' . implode(',', config('pixelforge.sizes')),
            'quality' => 'required|in:' . implode(',', config('pixelforge.qualities')),
        ]);

        $tokens   = TokenEstimator::forPrompt($data['prompt']);
        $estimate = $pricing->estimate($tokens, $data['quality']);

        return response()->json([
            'user_micros'  => $estimate['user_micros'],
            'user_dollars' => Money::toDollars($estimate['user_micros']),
        ]);
    }

    public function store(Request $request, GenerationService $service)
    {
        $data = $request->validate([
            'prompt'                 => 'required|string|max:4000',
            'size'                   => 'required|in:' . implode(',', config('pixelforge.sizes')),
            'quality'                => 'required|in:' . implode(',', config('pixelforge.qualities')),
            'reference_image_urls'   => 'array|max:3',
            'reference_image_urls.*' => 'url',
        ]);

        /** @var \App\Models\User $user */
        $user = $request->user();

        try {
            $gen = $service->submit($user, $data);
        } catch (InsufficientCreditsException $e) {
            return back()->withErrors(['prompt' => $e->getMessage()]);
        }

        return redirect()
            ->route('history.index')
            ->with('status', $gen->status === 'failed'
                ? 'Generation failed: ' . $gen->error_message
                : 'Generation submitted.');
    }
}
