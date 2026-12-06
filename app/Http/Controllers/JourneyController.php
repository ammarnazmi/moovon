<?php

namespace App\Http\Controllers;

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
        // Leave times today, every half hour from 5:00 AM to 11:30 PM
        $leaveTimes = collect(range(10, 47))->map(fn ($half) => sprintf('%02d:%02d', intdiv($half, 2), $half % 2 * 30));

        // A field sent empty means the form was submitted without it, so it's required then
        $validated = $request->validate([
            'from' => [Rule::requiredIf($request->has('from')), 'nullable', 'string', Rule::exists('stations', 'name')],
            'to' => [Rule::requiredIf($request->has('to')), 'nullable', 'string', Rule::exists('stations', 'name'), 'different:from'],
            'at' => ['nullable', Rule::in($leaveTimes)],
            'sort' => ['nullable', Rule::in(['transfers'])],
        ], [
            'from.required' => __('Choose the station you start from.'),
            'to.required' => __('Choose the station you are going to.'),
            'to.different' => __('Choose a different station from where you start.'),
            'exists' => __('Choose a station from the list.'),
        ]);

        $now = now('Asia/Kuala_Lumpur');
        // A time well before now means tomorrow, e.g. planning the morning commute at night
        $leaveAt = function (string $time) use ($now) {
            $at = $now->copy()->setTimeFromTimeString($time);

            return $at->lt($now->copy()->subHour()) ? $at->addDay() : $at;
        };
        $at = isset($validated['at']) ? $leaveAt($validated['at']) : $now;

        $journeys = isset($validated['from'], $validated['to'])
            ? $finder->options($validated['from'], $validated['to'], $at)
            : [];

        if (($validated['sort'] ?? null) === 'transfers') {
            $journeys = collect($journeys)->sortBy([['transfers', 'asc'], ['total_seconds', 'asc']])->values()->all();
        }

        if ($request->wantsJson()) {
            return response()->json(['journeys' => $journeys]);
        }

        // From the finder's cached network, so the page doesn't reload every station
        $stationsByName = $finder->stations()
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->groupBy('name');
        $places = $stationsByName->map(fn ($stations, $name) => $name . ' (' . $stations->pluck('line.code')->unique()->implode(', ') . ')');
        // Hidden search words, so "ERL Salak Tinggi" or "Kelana Jaya Masjid" finds the station
        $keywords = $stationsByName->map(fn ($stations) => $stations->map(fn ($station) => "{$station->line->category} {$station->line->name}")->unique()->implode(' '));

        return view('journey.index', [
            'places' => $places,
            'keywords' => $keywords,
            // So each field can show the line icons of the station picked in it
            'stationLines' => $stationsByName->map(fn ($stations) => $stations->pluck('line_id')->unique()->values()),
            'lines' => $finder->lines()->sortBy([['category', 'asc'], ['name', 'asc']])->values(),
            // In time order: tonight's times before tomorrow morning's
            'leaveTimes' => $leaveTimes->sortBy(fn ($time) => $leaveAt($time)->timestamp)->mapWithKeys(fn ($time) => [$time => ($leaveAt($time)->isSameDay($now) ? __('Today') : __('Tomorrow')) . ' · ' . $leaveAt($time)->format('g:i A')]),
            'now' => $now,
            'journeys' => $journeys,
            'sort' => $validated['sort'] ?? null,
            'searched' => isset($validated['from'], $validated['to']),
        ]);
    }
}
