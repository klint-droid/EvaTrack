<?php

namespace App\Domains\Analytics\Support;

use App\Domains\EvacuationEvents\Models\DisasterEvent;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Resolves the analytics/report time window.
 *
 * Supported window presets (via `range` query param):
 *   - 24h : 24 hours (from now, or anchored to event.ended_at for ended events)
 *   - 3d  : 3 days / 72 hours
 *   - 7d  : 7 days / 168 hours
 *   - all : full duration of the selected disaster event (or all time)
 *
 * Falls back to explicit `start_date` / `end_date` (date-only values are
 * expanded to start-of-day / end-of-day) for backward compatibility.
 */
class AnalyticsDateRange
{
    public const RANGES = [
        '24h' => ['hours' => 24,  'label' => 'Last 24 Hours'],
        '3d'  => ['hours' => 72,  'label' => 'Last 3 Days'],
        '7d'  => ['hours' => 168, 'label' => 'Last 7 Days'],
    ];

    /**
     * @return array{0: ?string, 1: ?string} [start, end] formatted as 'Y-m-d H:i:s'
     */
    public static function fromRequest(Request $request, ?DisasterEvent $event = null): array
    {
        $eventId = $request->input('event_id');
        if (!$event && $eventId && $eventId !== 'all') {
            $event = DisasterEvent::find($eventId);
        }

        return self::resolve(
            $request->input('range'),
            $request->input('start_date'),
            $request->input('end_date'),
            $event
        );
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    public static function resolve(
        ?string $range,
        ?string $startDate = null,
        ?string $endDate = null,
        ?DisasterEvent $event = null
    ): array {
        $range = $range ? strtolower(trim($range)) : null;

        if ($range === 'all') {
            return [null, null];
        }

        if ($range && isset(self::RANGES[$range])) {
            // For an ended disaster event, anchor rolling windows to the event's end
            // so admins inspecting a past disaster still see its final 24h / 3d / 7d.
            $end = ($event && $event->ended_at)
                ? Carbon::parse($event->ended_at)
                : Carbon::now();

            $start = $end->copy()->subHours(self::RANGES[$range]['hours']);

            if ($event && $event->started_at) {
                $eventStart = Carbon::parse($event->started_at);
                if ($start->lt($eventStart)) {
                    $start = $eventStart;
                }
            }

            return [$start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')];
        }

        return self::normalize($startDate, $endDate);
    }

    /**
     * Expands date-only values to full-day datetime bounds; keeps datetime values as-is.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function normalize($startDate = null, $endDate = null): array
    {
        $start = null;
        $end   = null;

        if (!empty($startDate)) {
            $start = self::isDateOnly($startDate)
                ? Carbon::parse($startDate)->startOfDay()
                : Carbon::parse($startDate);
        }

        if (!empty($endDate)) {
            $end = self::isDateOnly($endDate)
                ? Carbon::parse($endDate)->endOfDay()
                : Carbon::parse($endDate);
        }

        return [
            $start?->format('Y-m-d H:i:s'),
            $end?->format('Y-m-d H:i:s'),
        ];
    }

    public static function label(?string $range, ?DisasterEvent $event = null): ?string
    {
        $range = $range ? strtolower(trim($range)) : null;

        if ($range === 'all') {
            return $event ? 'Event Full Duration' : 'All Time';
        }

        if ($range && isset(self::RANGES[$range])) {
            if ($event && $event->ended_at) {
                return match ($range) {
                    '24h' => 'Final 24 Hours of Event',
                    '3d'  => 'Final 3 Days of Event',
                    '7d'  => 'Final 7 Days of Event',
                };
            }

            return self::RANGES[$range]['label'];
        }

        return null;
    }

    private static function isDateOnly($value): bool
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($value)) === 1;
    }
}
