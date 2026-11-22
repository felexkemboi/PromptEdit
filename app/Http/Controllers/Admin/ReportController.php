<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Generation;
use App\Services\Pixelforge\PixelforgeClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->is_admin ?? true, 403); // add real admin flag

        $byDay = Generation::query()
            ->whereNotNull('completed_at')
            ->selectRaw("DATE(completed_at) AS day")
            ->selectRaw("SUM(CASE WHEN status='succeeded' THEN actual_cost_micros ELSE 0 END) AS user_charged")
            ->selectRaw("SUM(COALESCE(provider_cost_micros,0)) AS provider_cost")
            ->groupByRaw('DATE(completed_at)')
            ->orderByDesc('day')
            ->limit(30)
            ->get()
            ->map(fn ($r) => [
                'day' => $r->day,
                'user_charged' => (int) $r->user_charged,
                'provider_cost' => (int) $r->provider_cost,
                'profit' => (int) $r->user_charged - (int) $r->provider_cost,
            ]);

        $byUser = Generation::query()
            ->join('users', 'users.id', '=', 'generations.user_id')
            ->whereNotNull('generations.completed_at')
            ->selectRaw('users.id AS user_id')
            ->selectRaw('users.name AS user_name')
            ->selectRaw("SUM(CASE WHEN generations.status='succeeded' THEN generations.actual_cost_micros ELSE 0 END) AS user_charged")
            ->selectRaw('SUM(COALESCE(generations.provider_cost_micros,0)) AS provider_cost')
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('user_charged')
            ->get()
            ->map(fn ($r) => [
                'user_id' => $r->user_id,
                'user_name' => $r->user_name,
                'user_charged' => (int) $r->user_charged,
                'provider_cost' => (int) $r->provider_cost,
                'profit' => (int) $r->user_charged - (int) $r->provider_cost,
            ]);

        return Inertia::render('Admin/Report', [
            'byDay' => $byDay,
            'byUser' => $byUser,
        ]);
    }

    public function reconcile(PixelforgeClient $client)
    {
        $pixelforge = $client->getUsage();
        // TODO: normalize Pixelforge's usage shape from the docs.
        // Expected: list of { date, total_cost_micros } or similar.

        $ours = Generation::query()
            ->whereNotNull('completed_at')
            ->selectRaw("DATE(completed_at) AS day")
            ->selectRaw('SUM(COALESCE(provider_cost_micros,0)) AS total')
            ->groupByRaw('DATE(completed_at)')
            ->pluck('total', 'day')
            ->toArray();

        // Diff and return
        return response()->json([
            'pixelforge' => $pixelforge,
            'ours' => $ours,
        ]);
    }
}
