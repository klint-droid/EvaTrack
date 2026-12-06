@extends('exports.layout')

@section('content')
<style>
    .kpi-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 8px 0;
        margin: 0 -8px 12px -8px;
    }
    .kpi-cell {
        width: 25%;
        background-color: #f8fafc;
        border: 1px solid #cbd5e1;
        border-left: 4px solid #2563eb;
        border-radius: 4px;
        padding: 8px 10px;
        vertical-align: top;
    }
    .kpi-cell-green { border-left-color: #10b981; background-color: #f0fdf4; border-color: #bbf7d0; }
    .kpi-cell-amber { border-left-color: #f59e0b; background-color: #fffbeb; border-color: #fde68a; }
    .kpi-cell-indigo { border-left-color: #4f46e5; background-color: #eef2ff; border-color: #c7d2fe; }
    .kpi-label {
        font-size: 8px;
        font-weight: bold;
        text-transform: uppercase;
        color: #475569;
        letter-spacing: 0.4px;
    }
    .kpi-val {
        font-size: 18px;
        font-weight: bold;
        color: #0f172a;
        margin-top: 2px;
    }
    .kpi-sub {
        font-size: 8px;
        color: #64748b;
        margin-top: 2px;
    }
    .section-heading {
        font-size: 9.5px;
        font-weight: bold;
        text-transform: uppercase;
        letter-spacing: 0.6px;
        color: #1e293b;
        border-bottom: 1.5px solid #cbd5e1;
        padding-bottom: 3px;
        margin: 14px 0 8px 0;
    }
    .grid-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 10px 0;
        margin: 0 -10px;
    }
    .grid-col {
        vertical-align: top;
        background-color: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 4px;
        padding: 8px 10px;
    }
    .grid-col h4 {
        margin: 0 0 6px 0;
        font-size: 9px;
        text-transform: uppercase;
        color: #475569;
        border-bottom: 1px solid #cbd5e1;
        padding-bottom: 3px;
    }
    .mini-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 9px;
    }
    .mini-table td {
        padding: 3px 2px;
        border-bottom: 1px dashed #e2e8f0;
    }
    .mini-table tr:last-child td {
        border-bottom: none;
    }
    .mini-label {
        color: #475569;
    }
    .mini-val {
        text-align: right;
        font-weight: bold;
        color: #0f172a;
    }
    .badge-info {
        background-color: #dbeafe;
        color: #1d4ed8;
    }
    .badge-neutral {
        background-color: #e2e8f0;
        color: #334155;
    }
    .desc-cell {
        max-width: 220px;
        word-wrap: break-word;
    }
</style>

@php
    $summary              = $analytics['summary'] ?? [];
    $demographics         = $analytics['demographics'] ?? [];
    $genderList           = $demographics['gender'] ?? [];
    $ageGroups            = $demographics['age_groups'] ?? [];
    $vulnerableGroups     = $demographics['vulnerable_groups'] ?? [];
    $centers              = $analytics['center_performance'] ?? [];
    $evacuationOperations = $analytics['evacuation_operations'] ?? [];
    $resourceRequests     = $analytics['resource_requests'] ?? [];
    $centerIssues         = $analytics['center_issues'] ?? [];
    $totalIndividuals     = (int) ($summary['total_individuals'] ?? 0);
@endphp

{{-- 1. Executive Summary KPIs --}}
<table class="kpi-table">
    <tr>
        <td class="kpi-cell">
            <div class="kpi-label">Evacuated Families</div>
            <div class="kpi-val">{{ number_format((int) ($summary['total_households'] ?? 0)) }}</div>
            <div class="kpi-sub">{{ number_format(count($evacuationOperations)) }} total operation records</div>
        </td>
        <td class="kpi-cell kpi-cell-green">
            <div class="kpi-label">Evacuated Individuals</div>
            <div class="kpi-val">{{ number_format($totalIndividuals) }}</div>
            <div class="kpi-sub">{{ number_format((int) ($summary['active_centers'] ?? 0)) }} active centers ({{ number_format((float) ($summary['avg_occupancy_pct'] ?? 0), 1) }}% avg. occ.)</div>
        </td>
        <td class="kpi-cell kpi-cell-indigo">
            <div class="kpi-label">Resource Requests</div>
            <div class="kpi-val">{{ number_format(count($resourceRequests)) }}</div>
            <div class="kpi-sub">Logistics &amp; relief supply requests</div>
        </td>
        <td class="kpi-cell kpi-cell-amber">
            <div class="kpi-label">Center Issue Reports</div>
            <div class="kpi-val">{{ number_format(count($centerIssues)) }}</div>
            <div class="kpi-sub">Facility, health &amp; safety reports</div>
        </td>
    </tr>
</table>

{{-- 2. Demographic & Vulnerability Overview --}}
<div class="section-heading">Demographic &amp; Vulnerable Sector Overview</div>
<table class="grid-table">
    <tr>
        <td class="grid-col" style="width: 33%;">
            <h4>Gender Breakdown</h4>
            <table class="mini-table">
                @forelse($genderList as $g)
                <tr>
                    <td class="mini-label">{{ $g['gender'] ?? 'Unknown' }}</td>
                    <td class="mini-val">
                        {{ number_format((int) ($g['count'] ?? 0)) }}
                        @if($totalIndividuals > 0)
                            <span style="font-weight: normal; color: #64748b;">({{ round((($g['count'] ?? 0) / $totalIndividuals) * 100, 1) }}%)</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="2" style="color: #94a3b8;">No gender data recorded.</td></tr>
                @endforelse
            </table>
        </td>
        <td class="grid-col" style="width: 33%;">
            <h4>Age Distribution</h4>
            <table class="mini-table">
                @forelse($ageGroups as $ag)
                <tr>
                    <td class="mini-label">{{ $ag['group'] ?? 'Unknown' }}</td>
                    <td class="mini-val">
                        {{ number_format((int) ($ag['count'] ?? 0)) }}
                        @if($totalIndividuals > 0)
                            <span style="font-weight: normal; color: #64748b;">({{ round((($ag['count'] ?? 0) / $totalIndividuals) * 100, 1) }}%)</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="2" style="color: #94a3b8;">No age distribution data recorded.</td></tr>
                @endforelse
            </table>
        </td>
        <td class="grid-col" style="width: 34%;">
            <h4>Vulnerable Sectors</h4>
            <table class="mini-table">
                @forelse($vulnerableGroups as $vg)
                <tr>
                    <td class="mini-label">{{ $vg['label'] ?? $vg['key'] ?? 'Unknown' }}</td>
                    <td class="mini-val" style="color: #b91c1c;">{{ number_format((int) ($vg['count'] ?? 0)) }}</td>
                </tr>
                @empty
                <tr><td colspan="2" style="color: #94a3b8;">No vulnerable group tags recorded.</td></tr>
                @endforelse
            </table>
        </td>
    </tr>
</table>

{{-- 3. Evacuation Center Utilization --}}
<div class="section-heading">Evacuation Center Utilization &amp; Capacity</div>
<table class="data-table" style="margin-top: 4px;">
    <thead>
        <tr>
            <th>Evacuation Center</th>
            <th class="text-right">Total Capacity</th>
            <th class="text-right">Current Occupants</th>
            <th class="text-right">Evacuated Families</th>
            <th class="text-right">Utilization Rate</th>
            <th>Operational Status</th>
        </tr>
    </thead>
    <tbody>
        @forelse($centers as $center)
        @php
            $status = strtolower((string) ($center['status'] ?? 'normal'));
        @endphp
        <tr>
            <td class="font-bold">{{ $center['name'] ?? 'Unnamed Center' }}</td>
            <td class="text-right">{{ number_format((int) ($center['capacity'] ?? 0)) }}</td>
            <td class="text-right font-bold">{{ number_format((int) ($center['occupancy'] ?? 0)) }}</td>
            <td class="text-right">{{ number_format((int) ($center['households'] ?? 0)) }}</td>
            <td class="text-right font-bold">{{ number_format((float) ($center['utilization_pct'] ?? 0), 1) }}%</td>
            <td>
                @if($status === 'critical')
                    <span class="badge badge-critical">CRITICAL</span>
                @elseif($status === 'warning')
                    <span class="badge badge-warning">NEAR CAPACITY</span>
                @else
                    <span class="badge badge-optimal">OPTIMAL</span>
                @endif
            </td>
        </tr>
        @empty
        <tr>
            <td colspan="6" class="text-center" style="padding: 12px; color: #94a3b8;">
                No evacuation center occupancy records found for the selected scope.
            </td>
        </tr>
        @endforelse
    </tbody>
</table>

{{-- 4. Household Evacuation Operation Records --}}
<div class="section-heading">Household Evacuation Operations ({{ count($evacuationOperations) }} Records)</div>
<table class="data-table" style="margin-top: 4px;">
    <thead>
        <tr>
            <th style="width: 4%;">#</th>
            <th>Disaster Event</th>
            <th>Household ID</th>
            <th>Household / Family Name</th>
            <th>Evacuation Center</th>
            <th>Unit / Room</th>
            <th class="text-right">Headcount</th>
            <th>Status</th>
            <th>Verified By</th>
            <th>Date Admitted</th>
        </tr>
    </thead>
    <tbody>
        @forelse($evacuationOperations as $idx => $op)
        @php
            $opStatus = strtolower((string) ($op['status'] ?? ''));
        @endphp
        <tr>
            <td>{{ $idx + 1 }}</td>
            <td>{{ $op['event'] ?? '—' }}</td>
            <td class="font-bold">{{ $op['household_id'] ?? '—' }}</td>
            <td class="font-bold">{{ $op['household_name'] ?? '—' }}</td>
            <td>{{ $op['evacuation_center'] ?? '—' }}</td>
            <td>{{ $op['unit_room'] ?? 'Unassigned' }}</td>
            <td class="text-right font-bold">{{ number_format((int) ($op['evacuated_count'] ?? 0)) }}</td>
            <td>
                @if($opStatus === 'evacuated')
                    <span class="badge badge-info">EVACUATED</span>
                @elseif($opStatus === 'returned')
                    <span class="badge badge-optimal">RETURNED</span>
                @else
                    <span class="badge badge-neutral">{{ strtoupper((string) ($op['status'] ?? 'RECORDED')) }}</span>
                @endif
            </td>
            <td>{{ ($op['verified_by'] ?? '') !== '' ? $op['verified_by'] : '—' }}</td>
            <td>{{ ($op['date_admitted'] ?? '') !== '' ? $op['date_admitted'] : '—' }}</td>
        </tr>
        @empty
        <tr>
            <td colspan="10" class="text-center" style="padding: 12px; color: #94a3b8;">
                No household evacuation operation records found for the selected scope.
            </td>
        </tr>
        @endforelse
    </tbody>
</table>

{{-- 5. Resource Requests Records --}}
<div class="section-heading">Resource Requests ({{ count($resourceRequests) }} Records)</div>
<table class="data-table" style="margin-top: 4px;">
    <thead>
        <tr>
            <th>Request ID</th>
            <th>Evacuation Center</th>
            <th>Resource Type</th>
            <th class="text-right">Qty</th>
            <th>Description</th>
            <th>Status</th>
            <th>Requested By</th>
            <th>Handled By</th>
            <th>Date Requested</th>
        </tr>
    </thead>
    <tbody>
        @forelse($resourceRequests as $req)
        @php
            $reqStatus = strtolower((string) ($req['status'] ?? 'pending'));
        @endphp
        <tr>
            <td class="font-bold">{{ $req['request_id'] ?? '—' }}</td>
            <td>{{ $req['evacuation_center'] ?? '—' }}</td>
            <td class="font-bold">{{ $req['resource_type'] ?? '—' }}</td>
            <td class="text-right font-bold">{{ number_format((int) ($req['quantity'] ?? 0)) }}</td>
            <td class="desc-cell">{{ ($req['description'] ?? '') !== '' ? $req['description'] : '—' }}</td>
            <td>
                @if(str_contains($reqStatus, 'fulfilled') || str_contains($reqStatus, 'delivered') || str_contains($reqStatus, 'approved'))
                    <span class="badge badge-optimal">{{ strtoupper((string) ($req['status'] ?? '')) }}</span>
                @elseif(str_contains($reqStatus, 'pending'))
                    <span class="badge badge-warning">{{ strtoupper((string) ($req['status'] ?? '')) }}</span>
                @elseif(str_contains($reqStatus, 'reject') || str_contains($reqStatus, 'cancel'))
                    <span class="badge badge-critical">{{ strtoupper((string) ($req['status'] ?? '')) }}</span>
                @else
                    <span class="badge badge-neutral">{{ strtoupper((string) ($req['status'] ?? 'PENDING')) }}</span>
                @endif
            </td>
            <td>{{ ($req['requested_by'] ?? '') !== '' ? $req['requested_by'] : '—' }}</td>
            <td>{{ ($req['handled_by'] ?? '') !== '' ? $req['handled_by'] : '—' }}</td>
            <td>{{ ($req['date_requested'] ?? '') !== '' ? $req['date_requested'] : '—' }}</td>
        </tr>
        @empty
        <tr>
            <td colspan="9" class="text-center" style="padding: 12px; color: #94a3b8;">
                No resource request records found for the selected scope.
            </td>
        </tr>
        @endforelse
    </tbody>
</table>

{{-- 6. Center Issue Reports Records --}}
<div class="section-heading">Center Issue Reports ({{ count($centerIssues) }} Records)</div>
<table class="data-table" style="margin-top: 4px;">
    <thead>
        <tr>
            <th>Report ID</th>
            <th>Evacuation Center</th>
            <th>Category</th>
            <th>Title &amp; Description</th>
            <th>Severity</th>
            <th>Status</th>
            <th>Reported By</th>
            <th>Handled By</th>
            <th>Date Reported</th>
        </tr>
    </thead>
    <tbody>
        @forelse($centerIssues as $issue)
        @php
            $issueStatus = strtolower((string) ($issue['status'] ?? ''));
            $issueSev    = strtolower((string) ($issue['severity'] ?? ''));
        @endphp
        <tr>
            <td class="font-bold">{{ $issue['report_id'] ?? '—' }}</td>
            <td>{{ $issue['evacuation_center'] ?? '—' }}</td>
            <td>{{ ($issue['category'] ?? '') !== '' ? $issue['category'] : '—' }}</td>
            <td class="desc-cell">
                <div class="font-bold">{{ $issue['title'] ?? '—' }}</div>
                @if(!empty($issue['description']))
                    <div style="color: #64748b; font-size: 8px; margin-top: 2px;">{{ $issue['description'] }}</div>
                @endif
            </td>
            <td>
                @if(in_array($issueSev, ['critical', 'high'], true))
                    <span class="badge badge-critical">{{ strtoupper((string) ($issue['severity'] ?? '')) }}</span>
                @elseif($issueSev === 'medium')
                    <span class="badge badge-warning">{{ strtoupper((string) ($issue['severity'] ?? '')) }}</span>
                @else
                    <span class="badge badge-neutral">{{ strtoupper((string) ($issue['severity'] ?? 'UNSPECIFIED')) }}</span>
                @endif
            </td>
            <td>
                @if(in_array($issueStatus, ['resolved', 'closed'], true))
                    <span class="badge badge-optimal">{{ strtoupper((string) ($issue['status'] ?? '')) }}</span>
                @elseif(str_contains($issueStatus, 'progress'))
                    <span class="badge badge-info">{{ strtoupper((string) ($issue['status'] ?? '')) }}</span>
                @else
                    <span class="badge badge-warning">{{ strtoupper((string) ($issue['status'] ?? 'OPEN')) }}</span>
                @endif
            </td>
            <td>{{ ($issue['reported_by'] ?? '') !== '' ? $issue['reported_by'] : '—' }}</td>
            <td>{{ ($issue['handled_by'] ?? '') !== '' ? $issue['handled_by'] : '—' }}</td>
            <td>{{ ($issue['date_reported'] ?? '') !== '' ? $issue['date_reported'] : '—' }}</td>
        </tr>
        @empty
        <tr>
            <td colspan="9" class="text-center" style="padding: 12px; color: #94a3b8;">
                No center issue report records found for the selected scope.
            </td>
        </tr>
        @endforelse
    </tbody>
</table>
@endsection
