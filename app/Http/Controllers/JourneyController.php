<?php

namespace App\Http\Controllers;

use App\Models\Station;
use App\Services\RouteFinderService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class JourneyController extends Controller
{
    /**
     * Show the journey planner, and the journey when both stations are given.
     */
    public function index(Request $request, RouteFinderService $finder)
    {
        $validated = $request->validate([
            'from' => ['nullable', 'string', Rule::exists('stations', 'name')],
            'to' => ['nullable', 'string', Rule::exists('stations', 'name'), 'different:from'],
        ]);

        $journeys = isset($validated['from'], $validated['to'])
            ? $finder->options($validated['from'], $validated['to'], now('Asia/Kuala_Lumpur'))
            : [];

        if ($request->wantsJson()) {
            return response()->json(['journeys' => $journeys]);
        }

        $places = Station::query()
            ->with('line')
            ->get()
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->groupBy('name')
            ->map(fn ($stations, $name) => $name . ' (' . $stations->pluck('line.code')->unique()->implode(', ') . ')');

        return view('journey.index', [
            'places' => $places,
            'journeys' => $journeys,
            'searched' => isset($validated['from'], $validated['to']),
        ]);
    }
}
