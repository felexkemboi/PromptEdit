<?php

namespace App\Http\Controllers;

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
            'sizes' => array_keys(config('pixelforge.multipliers.size')),
            'qualities' => array_keys(config('pixelforge.multipliers.quality')),
            'balance' => $user->credit_balance_micros,
        ]);
    }

    public function estimate(Request $request, PixelforgePricing $pricing)
    {
        $data = $request->validate([
            'prompt' => 'required|string|max:4000',
            'size' => 'required|string',
            'quality' => 'required|string',
        ]);

        $tokens = TokenEstimator::forPrompt($data['prompt']);
        $estimate = $pricing->estimate($tokens, $data['size'], $data['quality']);

        return response()->json([
            'user_micros' => $estimate['user_micros'],
            'user_dollars' => Money::toDollars($estimate['user_micros']),
        ]);
    }

    public function store(Request $request, GenerationService $service)
    {
        $data = $request->validate([
            'prompt' => 'required|string|max:4000',
            'size' => 'required|string',
            'quality' => 'required|string',
            'reference_image_urls' => 'array|max:3',
            'reference_image_urls.*' => 'url',
        ]);

        try {
            $gen = $service->submit($request->user(), $data);
        } catch (\DomainException $e) {
            return back()->withErrors(['prompt' => $e->getMessage()]);
        }

        return redirect()->route('history.index')->with('new_generation_id', $gen->id);
    }
}
