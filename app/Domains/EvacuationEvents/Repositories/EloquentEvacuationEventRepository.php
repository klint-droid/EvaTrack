<?php

namespace App\Domains\EvacuationEvents\Repositories;

use App\Domains\EvacuationEvents\Models\DisasterEvent;
use App\Domains\EvacuationEvents\DTOs\EventFilterDTO;
use App\Domains\EvacuationCenters\Models\EvacuationCenter;
use App\Domains\Evacuations\Models\EvacuationRecord;
use App\Domains\AccommodationUnits\Models\UnitAllocation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class EloquentEvacuationEventRepository implements EvacuationEventRepositoryInterface
{
    public function getAllEvents(): Collection
    {
        $events = DisasterEvent::with(['primaryType', 'severity', 'evacuationCenters', 'historicalCenters'])
            ->latest('started_at')
            ->get();

        if ($events->isEmpty()) {
            return $events;
        }

        $eventIds = $events->pluck('event_id')->all();

        $recordedRows = DB::connection('mysql_v2')
            ->table('evacuation_records as er')
            ->join('evacuation_centers as ec', 'ec.evacuation_center_id', '=', 'er.center_id')
            ->whereIn('er.event_id', $eventIds)
            ->select([
                'er.event_id',
                'ec.evacuation_center_id',
                'ec.name',
                'ec.osm_address',
                'ec.capacity',
                'ec.status',
                DB::raw('COUNT(er.evacuation_id) AS records_count'),
                DB::raw('COUNT(DISTINCT er.household_id) AS households_count'),
                DB::raw('COALESCE(SUM(er.evacuated_count), 0) AS evacuees_count'),
                DB::raw('MAX(COALESCE(er.verified_at, er.updated_at, er.created_at)) AS last_activity_at'),
            ])
            ->groupBy('er.event_id', 'ec.evacuation_center_id', 'ec.name', 'ec.osm_address', 'ec.capacity', 'ec.status')
            ->orderByDesc('evacuees_count')
            ->get()
            ->groupBy('event_id');

        foreach ($events as $event) {
            $rows = $recordedRows->get($event->event_id, collect())
                ->map(function ($row) {
                    return [
                        'evacuation_center_id' => $row->evacuation_center_id,
                        'name'                 => $row->name,
                        'osm_address'          => $row->osm_address,
                        'capacity'             => (int) ($row->capacity ?? 0),
                        'status'               => $row->status ?? 'active',
                        'records_count'        => (int) $row->records_count,
                        'households_count'     => (int) $row->households_count,
                        'evacuees_count'       => (int) $row->evacuees_count,
                        'last_activity_at'     => $row->last_activity_at,
                    ];
                })
                ->values()
                ->all();

            $event->setAttribute('recorded_centers', $rows);
        }

        return $events;
    }

    public function getHistoricalEvents(EventFilterDTO $filter): LengthAwarePaginator
    {
        $query = DisasterEvent::with(['primaryType', 'severity', 'evacuationCenters', 'historicalCenters'])
            ->whereNotNull('ended_at');

        if ($filter->typeId !== null) {
            $query->where('type_id', $filter->typeId);
        }

        if ($filter->startDate !== null) {
            $query->whereDate('started_at', '>=', $filter->startDate);
        }

        if ($filter->endDate !== null) {
            $query->whereDate('ended_at', '<=', $filter->endDate);
        }

        return $query->latest('started_at')->paginate(10);
    }

    public function getActiveEvent(): ?DisasterEvent
    {
        return DisasterEvent::with(['primaryType', 'evacuationCenters'])
            ->whereNull('ended_at')
            ->latest('started_at')
            ->first();
    }

    public function getPublicActiveEvents(): Collection
    {
        return DisasterEvent::with(['primaryType', 'severity', 'evacuationCenters', 'historicalCenters'])
            ->whereNull('ended_at')
            ->latest('started_at')
            ->get();
    }

    public function create(array $data): DisasterEvent
    {
        return DisasterEvent::create($data);
    }

    public function endEvent(DisasterEvent $event): DisasterEvent
    {
        return DB::connection('mysql_v2')->transaction(function () use ($event) {
            \App\Domains\Households\Models\HouseholdStatus::ensureSeeded();
            Cache::forget('all_centers_occupancy');

            $evacIds = EvacuationRecord::where('event_id', $event->event_id)->pluck('evacuation_id')->toArray();
            if (!empty($evacIds)) {
                EvacuationRecord::whereIn('evacuation_id', $evacIds)
                    ->where('household_status_id', \App\Domains\Households\Models\HouseholdStatus::EVACUATED)
                    ->update([
                        'household_status_id' => \App\Domains\Households\Models\HouseholdStatus::CHECKED_OUT,
                        'updated_at'          => now()
                    ]);
                UnitAllocation::whereIn('evacuation_id', $evacIds)->delete();
            }

            $event->update(['ended_at' => now()]);

            return $event;
        });
    }

    public function assignCenters(DisasterEvent $event, array $centerIds): void
    {
        $event->historicalCenters()->syncWithoutDetaching($centerIds);

        Cache::forget('all_centers_occupancy');
    }

    public function unassignCenter(string $centerId): void
    {
        $center = EvacuationCenter::where('evacuation_center_id', $centerId)->firstOrFail();
        $event = $center->activeEvents()->first();

        if ($event && !$event->ended_at) {
            $event->historicalCenters()->detach($centerId);
        }

        Cache::forget('all_centers_occupancy');
    }
}
