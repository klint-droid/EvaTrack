@extends('exports.layout')

@section('content')
<style>
    .kpi-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 8px 0;
        margin: 0 -8px 14px -8px;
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
</style>

@php
    $summary = $analytics['summary'] ?? [];
    $demographics = $analytics['demographics'] ?? [];
    $genderList = $demographics['gender'] ?? [];
    $ageGroups = $demographics['age_groups'] ?? [];
    $vulnerableGroups = $demographics['vulnerable_groups'] ?? [];
    $centers = $analytics['center_performance'] ?? [];
    $resourceMetrics = $analytics['resource_requests'] ?? [];
    $issueMetrics = $analytics['center_issues'] ?? [];
    $totalIndividuals = (int) ($summary['total_individuals'] ?? 0);
@endphp

{{-- 1. Executive Summary KPIs --}}
<table class="kpi-table">
    <tr>
        <td class="kpi-cell">
            <div class="kpi-label">Evacuated Families</div>
            <div class="kpi-val">{{ number_format((int) ($summary['total_households'] ?? 0)) }}</div>
        </td>
        <td class="kpi-cell kpi-cell-green">
            <div class="kpi-label">Evacuated Individuals</div>
            <div class="kpi-val">{{ number_format($totalIndividuals) }}</div>
        </td>
        <td class="kpi-cell kpi-cell-indigo">
            <div class="kpi-label">Active Evacuation Centers</div>
            <div class="kpi-val">{{ number_format((int) ($summary['active_centers'] ?? 0)) }}</div>
        </td>
        <td class="kpi-cell kpi-cell-amber">
            <div class="kpi-label">Avg. Occupancy Rate</div>
            <div class="kpi-val">{{ number_format((float) ($summary['avg_occupancy_pct'] ?? 0), 1) }}%</div>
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
            <td colspan="6" class="text-center" style="padding: 14px; color: #94a3b8;">
                No evacuation center occupancy records found for the selected scope.
            </td>
        </tr>
        @endforelse
    </tbody>
</table>

{{-- 4. Resource Requests & Center Issues --}}
<div class="section-heading">Logistics &amp; Facility Condition Summary</div>
<table class="grid-table">
    <tr>
        <td class="grid-col" style="width: 50%;">
            <h4>Resource Requests Status</h4>
            <table class="mini-table">
                @forelse(($resourceMetrics['status_distribution'] ?? []) as $rs)
                <tr>
                    <td class="mini-label">{{ $rs['status_label'] ?? 'Unknown' }}</td>
                    <td class="mini-val">{{ number_format((int) ($rs['count'] ?? 0)) }}</td>
                </tr>
                @empty
                <tr><td colspan="2" style="color: #94a3b8;">No resource requests recorded for this period.</td></tr>
                @endforelse
            </table>

            @if(count($resourceMetrics['top_types'] ?? []) > 0)
            <h4 style="margin-top: 10px;">Top Requested Supplies</h4>
            <table class="mini-table">
                @foreach($resourceMetrics['top_types'] as $rt)
                <tr>
                    <td class="mini-label">{{ $rt['type'] ?? 'General' }}</td>
                    <td class="mini-val">{{ number_format((int) ($rt['count'] ?? 0)) }} reqs (Qty: {{ number_format((int) ($rt['total_quantity'] ?? 0)) }})</td>
                </tr>
                @endforeach
            </table>
            @endif
        </td>
        <td class="grid-col" style="width: 50%;">
            <h4>Center Issue Reports Status</h4>
            <table class="mini-table">
                @forelse(($issueMetrics['status_distribution'] ?? []) as $is)
                <tr>
                    <td class="mini-label">{{ $is['status_label'] ?? 'Unknown' }}</td>
                    <td class="mini-val">{{ number_format((int) ($is['count'] ?? 0)) }}</td>
                </tr>
                @empty
                <tr><td colspan="2" style="color: #94a3b8;">No center issue reports recorded for this period.</td></tr>
                @endforelse
            </table>

            @if(count($issueMetrics['severity_distribution'] ?? []) > 0)
            <h4 style="margin-top: 10px;">Issue Severity Breakdown</h4>
            <table class="mini-table">
                @foreach($issueMetrics['severity_distribution'] as $sv)
                <tr>
                    <td class="mini-label">{{ $sv['severity_label'] ?? 'Unknown' }}</td>
                    <td class="mini-val">{{ number_format((int) ($sv['count'] ?? 0)) }}</td>
                </tr>
                @endforeach
            </table>
            @endif
        </td>
    </tr>
</table>
@endsection
