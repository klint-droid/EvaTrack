<?php

namespace App\Domains\Households\Controllers;

use App\Http\Controllers\API\BaseApiController;
use App\Domains\Households\Actions\ListHouseholdsAction;
use App\Domains\Households\Actions\CreateHouseholdAction;
use App\Domains\Households\Actions\UpdateHouseholdAction;
use App\Domains\Households\Actions\DeleteHouseholdAction;
use App\Domains\Households\DTOs\HouseholdDTO;
use App\Domains\Households\DTOs\HouseholdFilterDTO;
use App\Domains\Households\Requests\StoreHouseholdRequest;
use App\Domains\Households\Requests\UpdateHouseholdRequest;
use App\Domains\Households\Repositories\HouseholdRepositoryInterface;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class HouseholdController extends BaseApiController
{
    #[OA\Get(
        path: '/households',
        summary: 'List households',
        security: [['bearerAuth' => []]],
        tags: ['Households']
    )]
    #[OA\Parameter(name: 'page', in: 'query', description: 'Page number', required: false, schema: new OA\Schema(type: 'integer', default: 1))]
    #[OA\Parameter(name: 'q', in: 'query', description: 'Search query', required: false, schema: new OA\Schema(type: 'string'))]
    #[OA\Parameter(name: 'status', in: 'query', description: 'Filter by status (evacuated, not_evacuated)', required: false, schema: new OA\Schema(type: 'string'))]
    #[OA\Parameter(name: 'center_id', in: 'query', description: 'Filter by evacuation center ID', required: false, schema: new OA\Schema(type: 'integer'))]
    #[OA\Response(response: 200, description: 'Success')]
    #[OA\Response(response: 401, description: 'Unauthenticated')]
    #[OA\Response(response: 403, description: 'Forbidden')]
    public function index(Request $request, ListHouseholdsAction $action)
    {
        $filters = HouseholdFilterDTO::fromRequest($request);
        return response()->json($action->execute($filters));
    }

    /**
     * Database-wide household summary analytics (live or scoped to a specific disaster event).
     */
    public function analyticsSummary(Request $request)
    {
        $db = \Illuminate\Support\Facades\DB::connection('mysql_v2');
        $eventId = trim((string) $request->query('event_id', ''));
        $isEventScoped = $eventId !== '' && $eventId !== 'all';

        $totalHouseholds = $db->table('households')->whereNull('deleted_at')->count();
        $newHouseholds = $db->table('households')->whereNull('deleted_at')->where('household_id', 'LIKE', 'NHH-%')->count();
        $registeredHouseholds = max(0, $totalHouseholds - $newHouseholds);
        $totalMembers = $db->table('household_members')
            ->join('households', 'households.household_id', '=', 'household_members.household_id')
            ->whereNull('households.deleted_at')
            ->count();

        if ($isEventScoped) {
            // Historical / event-scoped evacuation records for this disaster event
            $evacRows = $db->table('evacuation_records as er')
                ->where('er.event_id', $eventId)
                ->select([
                    'er.household_id',
                    \Illuminate\Support\Facades\DB::raw('MAX(er.household_status_id) AS status_id'),
                    \Illuminate\Support\Facades\DB::raw('SUM(er.evacuated_count) AS evacuated_total'),
                ])
                ->groupBy('er.household_id')
                ->get();

            $memberCounts = $db->table('household_members')
                ->select('household_id', \Illuminate\Support\Facades\DB::raw('COUNT(*) AS cnt'))
                ->groupBy('household_id')
                ->pluck('cnt', 'household_id');

            $evacuatedFull = 0;
            $evacuatedPartial = 0;
            $returnedHome = 0;

            foreach ($evacRows as $row) {
                $st = (int) $row->status_id;
                $evac = (int) $row->evacuated_total;
                $memCnt = max((int) ($memberCounts[$row->household_id] ?? 0), $evac);

                if ($st === 6) {
                    $returnedHome++;
                } elseif ($evac > 0 && $memCnt > 0 && $evac >= $memCnt) {
                    $evacuatedFull++;
                } elseif ($evac > 0) {
                    $evacuatedPartial++;
                }
            }

            $evacuatedTotalCount = $evacuatedFull + $evacuatedPartial;
            $notEvacuated = max(0, $totalHouseholds - $evacuatedTotalCount - $returnedHome);

            $eventHhIds = $evacRows->pluck('household_id')->all();

            $sitioRows = empty($eventHhIds)
                ? collect()
                : $db->table('households as h')
                    ->leftJoin('addresses as a', 'a.address_id', '=', 'h.address_id')
                    ->leftJoin('sitios as s', 's.sitio_id', '=', 'a.sitio_id')
                    ->whereIn('h.household_id', $eventHhIds)
                    ->whereNull('h.deleted_at')
                    ->select([
                        \Illuminate\Support\Facades\DB::raw("COALESCE(s.sitio_name, 'Unassigned Sitio') AS label"),
                        \Illuminate\Support\Facades\DB::raw('COUNT(*) AS count'),
                    ])
                    ->groupBy('label')
                    ->orderByDesc('count')
                    ->limit(8)
                    ->get();

            $vulnRows = empty($eventHhIds)
                ? collect()
                : $db->table('member_vulnerable_groups as mvg')
                    ->join('vulnerable_groups as vg', 'vg.vulnerable_group_id', '=', 'mvg.vulnerable_group_id')
                    ->join('household_members as hm', 'hm.member_id', '=', 'mvg.member_id')
                    ->whereIn('hm.household_id', $eventHhIds)
                    ->select([
                        'vg.vulnerable_group_key as key',
                        'vg.vulnerable_group_label as label',
                        \Illuminate\Support\Facades\DB::raw('COUNT(*) AS count'),
                    ])
                    ->groupBy('vg.vulnerable_group_id', 'vg.vulnerable_group_key', 'vg.vulnerable_group_label')
                    ->orderByDesc('count')
                    ->get();

            $recentRows = $db->table('evacuation_records as er')
                ->join('households as h', 'h.household_id', '=', 'er.household_id')
                ->leftJoin('evacuation_centers as ec', 'ec.evacuation_center_id', '=', 'er.center_id')
                ->leftJoin('household_statuses as hs', 'hs.status_id', '=', 'er.household_status_id')
                ->where('er.event_id', $eventId)
                ->select([
                    'h.household_id',
                    'h.household_name',
                    'er.evacuated_count',
                    'ec.name as center_name',
                    'hs.status_label',
                    'er.household_status_id',
                    \Illuminate\Support\Facades\DB::raw('COALESCE(er.verified_at, er.updated_at, er.created_at) AS activity_at'),
                ])
                ->orderByDesc('activity_at')
                ->limit(5)
                ->get();
        } else {
            // Live active-event state
            $activeEventIds = $db->table('disaster_events')->whereNull('ended_at')->pluck('event_id')->all();

            $evacuatedFull = 0;
            $evacuatedPartial = 0;
            $returnedHome = 0;

            if (!empty($activeEventIds)) {
                $evacRows = $db->table('evacuation_records as er')
                    ->whereIn('er.event_id', $activeEventIds)
                    ->select([
                        'er.household_id',
                        \Illuminate\Support\Facades\DB::raw('MAX(CASE WHEN er.household_status_id = 2 THEN 2 ELSE er.household_status_id END) AS status_id'),
                        \Illuminate\Support\Facades\DB::raw('SUM(CASE WHEN er.household_status_id = 2 THEN er.evacuated_count ELSE 0 END) AS evacuated_total'),
                    ])
                    ->groupBy('er.household_id')
                    ->get();

                $memberCounts = $db->table('household_members')
                    ->select('household_id', \Illuminate\Support\Facades\DB::raw('COUNT(*) AS cnt'))
                    ->groupBy('household_id')
                    ->pluck('cnt', 'household_id');

                foreach ($evacRows as $row) {
                    $st = (int) $row->status_id;
                    $evac = (int) $row->evacuated_total;
                    $memCnt = max((int) ($memberCounts[$row->household_id] ?? 0), $evac);

                    if ($st === 2 && $evac > 0) {
                        if ($memCnt > 0 && $evac >= $memCnt) {
                            $evacuatedFull++;
                        } else {
                            $evacuatedPartial++;
                        }
                    } elseif ($st === 6) {
                        $returnedHome++;
                    }
                }
            }

            $evacuatedTotalCount = $evacuatedFull + $evacuatedPartial;
            $notEvacuated = max(0, $totalHouseholds - $evacuatedTotalCount - $returnedHome);

            $sitioRows = $db->table('households as h')
                ->leftJoin('addresses as a', 'a.address_id', '=', 'h.address_id')
                ->leftJoin('sitios as s', 's.sitio_id', '=', 'a.sitio_id')
                ->whereNull('h.deleted_at')
                ->select([
                    \Illuminate\Support\Facades\DB::raw("COALESCE(s.sitio_name, 'Unassigned Sitio') AS label"),
                    \Illuminate\Support\Facades\DB::raw('COUNT(*) AS count'),
                ])
                ->groupBy('label')
                ->orderByDesc('count')
                ->limit(8)
                ->get();

            $vulnRows = $db->table('member_vulnerable_groups as mvg')
                ->join('vulnerable_groups as vg', 'vg.vulnerable_group_id', '=', 'mvg.vulnerable_group_id')
                ->join('household_members as hm', 'hm.member_id', '=', 'mvg.member_id')
                ->join('households as h', 'h.household_id', '=', 'hm.household_id')
                ->whereNull('h.deleted_at')
                ->select([
                    'vg.vulnerable_group_key as key',
                    'vg.vulnerable_group_label as label',
                    \Illuminate\Support\Facades\DB::raw('COUNT(*) AS count'),
                ])
                ->groupBy('vg.vulnerable_group_id', 'vg.vulnerable_group_key', 'vg.vulnerable_group_label')
                ->orderByDesc('count')
                ->get();

            $recentRows = $db->table('households as h')
                ->leftJoin('addresses as a', 'a.address_id', '=', 'h.address_id')
                ->leftJoin('sitios as s', 's.sitio_id', '=', 'a.sitio_id')
                ->whereNull('h.deleted_at')
                ->select([
                    'h.household_id',
                    'h.household_name',
                    's.sitio_name as center_name',
                    \Illuminate\Support\Facades\DB::raw('(SELECT COUNT(*) FROM household_members hm WHERE hm.household_id = h.household_id) AS evacuated_count'),
                    \Illuminate\Support\Facades\DB::raw("CASE WHEN h.household_id LIKE 'NHH-%' THEN 'Walk-In' ELSE 'Registered' END AS status_label"),
                    \Illuminate\Support\Facades\DB::raw('0 AS household_status_id'),
                    \Illuminate\Support\Facades\DB::raw('COALESCE(h.updated_at, h.created_at) AS activity_at'),
                ])
                ->orderByDesc('activity_at')
                ->limit(5)
                ->get();
        }

        return response()->json([
            'data' => [
                'is_event_scoped'       => $isEventScoped,
                'total_households'      => $totalHouseholds,
                'registered_households' => $registeredHouseholds,
                'new_households'        => $newHouseholds,
                'total_members'         => $totalMembers,
                'evacuated_households'  => $evacuatedTotalCount,
                'evacuated_full'        => $evacuatedFull,
                'evacuated_partial'     => $evacuatedPartial,
                'returned_home'         => $returnedHome,
                'not_evacuated'         => $notEvacuated,
                'sitio_breakdown'       => $sitioRows->map(fn ($r) => [
                    'label' => $r->label,
                    'count' => (int) $r->count,
                ])->values(),
                'vulnerability_breakdown' => $vulnRows->map(fn ($r) => [
                    'key'   => $r->key,
                    'label' => $r->label,
                    'count' => (int) $r->count,
                ])->values(),
                'recent_activity' => $recentRows->map(fn ($r) => [
                    'household_id'        => $r->household_id,
                    'household_name'      => $r->household_name,
                    'count'               => (int) ($r->evacuated_count ?? 0),
                    'location_label'      => $r->center_name,
                    'status_label'        => (int) ($r->household_status_id ?? 0) === 2
                        ? 'Evacuated'
                        : ((int) ($r->household_status_id ?? 0) === 6
                            ? 'Returned Home'
                            : ($r->status_label ?: 'Recorded')),
                    'household_status_id' => (int) ($r->household_status_id ?? 0),
                    'activity_at'         => $r->activity_at,
                ])->values(),
            ],
        ]);
    }

    /**
     * Per-event household evacuation log for the Event Log tab.
     */
    public function eventLogs()
    {
        $db = \Illuminate\Support\Facades\DB::connection('mysql_v2');

        $rows = $db->table('evacuation_records as er')
            ->join('households as h', 'h.household_id', '=', 'er.household_id')
            ->leftJoin('evacuation_centers as ec', 'ec.evacuation_center_id', '=', 'er.center_id')
            ->leftJoin('unit_allocations as ua', 'ua.evacuation_id', '=', 'er.evacuation_id')
            ->leftJoin('accommodation_units as au', 'au.unit_id', '=', 'ua.unit_id')
            ->leftJoin('household_statuses as hs', 'hs.status_id', '=', 'er.household_status_id')
            ->leftJoin('disaster_events as de', 'de.event_id', '=', 'er.event_id')
            ->select([
                'er.evacuation_id',
                'er.event_id',
                'er.household_id',
                'h.household_name',
                'h.contact_number',
                'er.center_id',
                'ec.name as center_name',
                'au.name as unit_name',
                'er.evacuated_count',
                'er.household_status_id',
                'hs.status_key',
                'hs.status_label',
                'de.name as event_name',
                \Illuminate\Support\Facades\DB::raw('COALESCE(er.verified_at, er.updated_at, er.created_at) AS verified_at'),
                'er.created_at',
            ])
            ->orderByDesc('verified_at')
            ->limit(500)
            ->get()
            ->map(fn ($r) => [
                'evacuation_id'       => $r->evacuation_id,
                'event_id'            => $r->event_id,
                'event_name'          => $r->event_name,
                'household_id'        => $r->household_id,
                'household_name'      => $r->household_name,
                'contact_number'      => $r->contact_number,
                'center_id'           => $r->center_id,
                'center_name'         => $r->center_name ?: '—',
                'unit_name'           => $r->unit_name,
                'evacuated_count'     => (int) ($r->evacuated_count ?? 0),
                'household_status_id' => (int) ($r->household_status_id ?? 0),
                'status_key'          => (int) $r->household_status_id === 6
                    ? 'checked_out'
                    : ((int) $r->household_status_id === 2 ? 'evacuated' : ($r->status_key ?: 'evacuated')),
                'status_label'        => (int) $r->household_status_id === 6
                    ? 'Checked Out'
                    : ((int) $r->household_status_id === 2 ? 'Evacuated' : ($r->status_label ?: 'Evacuated')),
                'verified_at'         => $r->verified_at,
                'created_at'          => $r->verified_at ?? $r->created_at,
            ])
            ->values();

        return response()->json(['data' => $rows]);
    }

    #[OA\Get(
        path: '/households/search',
        summary: 'Search households',
        security: [['bearerAuth' => []]],
        tags: ['Households']
    )]
    #[OA\Parameter(name: 'q', in: 'query', description: 'Search query', required: true, schema: new OA\Schema(type: 'string'))]
    #[OA\Response(response: 200, description: 'Success')]
    public function search(Request $request, \App\Domains\Households\Actions\SearchHouseholdsAction $action)
    {
        $query = $request->query('q', '');
        $type = $request->query('type', 'household');
        if (empty($query)) {
            return response()->json(['data' => []]);
        }
        return response()->json(['data' => $action->execute($query, $type)]);
    }

    #[OA\Get(
        path: '/households/{id}',
        summary: 'Get household details',
        security: [['bearerAuth' => []]],
        tags: ['Households']
    )]
    #[OA\Parameter(name: 'id', in: 'path', description: 'Household ID', required: true, schema: new OA\Schema(type: 'string'))]
    #[OA\Response(response: 200, description: 'Success')]
    #[OA\Response(response: 401, description: 'Unauthenticated')]
    #[OA\Response(response: 404, description: 'Household not found')]
    public function show(
        string $id, 
        HouseholdRepositoryInterface $repository, 
        \App\Domains\Households\Services\ExternalHouseholdService $externalService
    ) {
        try {
            return response()->json(['data' => $repository->findWithRelations($id)]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            $synced = $externalService->syncSingleHousehold($id);
            if ($synced) {
                return response()->json(['data' => $repository->findWithRelations($id)]);
            }
            throw $e;
        }
    }

    #[OA\Post(
        path: '/households/sync',
        summary: 'Synchronize households from external partner system',
        security: [['bearerAuth' => []]],
        tags: ['Households']
    )]
    public function sync(Request $request, \App\Domains\Households\Services\ExternalHouseholdService $externalService)
    {
        $result = $externalService->syncHouseholds(force: true);
        return response()->json($result);
    }

    #[OA\Post(
        path: '/households',
        summary: 'Create household',
        security: [['bearerAuth' => []]],
        tags: ['Households']
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['household_name'],
            properties: [
                new OA\Property(property: 'household_name', type: 'string'),
                new OA\Property(property: 'contact_number', type: 'string', nullable: true),
                new OA\Property(property: 'address_id', type: 'integer', nullable: true),
            ]
        )
    )]
    #[OA\Response(response: 201, description: 'Created successfully')]
    #[OA\Response(response: 401, description: 'Unauthenticated')]
    #[OA\Response(response: 403, description: 'Forbidden')]
    public function store(StoreHouseholdRequest $request, CreateHouseholdAction $action)
    {
        $this->authorizeRole('super_admin', 'evac_admin', 'evac_personnel');
        
        $dto = HouseholdDTO::fromRequest($request);
        $household = $action->execute($dto);

        return response()->json([
            'message' => 'Household created successfully',
            'data'    => $household,
        ], 201);
    }

    #[OA\Patch(
        path: '/households/{id}',
        summary: 'Update household and address',
        security: [['bearerAuth' => []]],
        tags: ['Households']
    )]
    #[OA\Parameter(name: 'id', in: 'path', description: 'Household ID', required: true, schema: new OA\Schema(type: 'string'))]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: 'household_name', type: 'string'),
                new OA\Property(property: 'contact_number', type: 'string', nullable: true),
                new OA\Property(property: 'barangay', type: 'string', nullable: true),
                new OA\Property(property: 'street', type: 'string', nullable: true),
                new OA\Property(property: 'purok', type: 'string', nullable: true),
                new OA\Property(property: 'city', type: 'string', nullable: true),
                new OA\Property(property: 'province', type: 'string', nullable: true),
                new OA\Property(property: 'full_address', type: 'string', nullable: true),
            ]
        )
    )]
    #[OA\Response(response: 200, description: 'Updated successfully')]
    #[OA\Response(response: 401, description: 'Unauthenticated')]
    #[OA\Response(response: 403, description: 'Forbidden')]
    #[OA\Response(response: 404, description: 'Household not found')]
    public function update(UpdateHouseholdRequest $request, string $id, UpdateHouseholdAction $action)
    {
        $this->authorizeRole('super_admin', 'evac_admin', 'evac_personnel');

        $dto = HouseholdDTO::fromRequest($request);
        $household = $action->execute($id, $dto);

        return response()->json([
            'message' => 'Household updated successfully',
            'data'    => $household,
        ]);
    }

    #[OA\Delete(
        path: '/households/{id}',
        summary: 'Delete household',
        security: [['bearerAuth' => []]],
        tags: ['Households']
    )]
    #[OA\Parameter(name: 'id', in: 'path', description: 'Household ID', required: true, schema: new OA\Schema(type: 'string'))]
    #[OA\Response(response: 200, description: 'Deleted successfully')]
    #[OA\Response(response: 401, description: 'Unauthenticated')]
    #[OA\Response(response: 403, description: 'Forbidden')]
    #[OA\Response(response: 404, description: 'Household not found')]
    public function destroy(string $id, DeleteHouseholdAction $action)
    {
        $this->authorizeRole('super_admin', 'evac_admin');

        $action->execute($id);

        return response()->json([
            'message' => 'Household and all members deleted successfully'
        ]);
    }
}