<?php

namespace App\Http\Controllers;

use App\Models\Line;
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

        $stationsByName = Station::query()
            ->with('line')
            ->get()
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->groupBy('name');
        $places = $stationsByName->map(fn ($stations, $name) => $name . ' (' . $stations->pluck('line.code')->unique()->implode(', ') . ')');
        // Hidden search words, so "ERL Salak Tinggi" or "Kelana Jaya Masjid" finds the station
        $keywords = $stationsByName->map(fn ($stations) => $stations->map(fn ($station) => "{$station->line->category} {$station->line->name}")->unique()->implode(' '));

        return view('journey.index', [
            'places' => $places,
            'keywords' => $keywords,
            'lines' => Line::query()->orderBy('category')->orderBy('name')->get(),
            'journeys' => $journeys,
            'searched' => isset($validated['from'], $validated['to']),
        ]);
    }
}
