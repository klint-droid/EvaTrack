@extends('exports.layout')

@section('content')
@php
    $allSections = ['overview', 'centers', 'demographics', 'dromic', 'resources', 'issues', 'broadcasts'];
    $activeSections = is_array($selectedSections ?? null) && !empty($selectedSections)
        ? $selectedSections
        : ($analytics['selected_sections'] ?? $allSections);

    $romanNumerals = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII'];
    $secIndex = 0;
    $nextRoman = function () use (&$secIndex, $romanNumerals): string {
        $num = $romanNumerals[$secIndex] ?? (string) ($secIndex + 1);
        $secIndex++;
        return $num;
    };

    $eventDetails          = $analytics['event_details'] ?? [];
    $summary               = $analytics['summary'] ?? [];
    $admissionMethods      = $analytics['admission_methods'] ?? [];
    $centers               = $analytics['center_performance'] ?? [];
    $accommodationUnits    = $analytics['accommodation_units'] ?? [];
    $demographics          = $analytics['demographics'] ?? [];
    $genderList            = $demographics['gender'] ?? [];
    $ageGroups             = $demographics['age_groups'] ?? [];
    $vulnerableGroups      = $demographics['vulnerable_groups'] ?? [];
    $vulnerableIndividuals = $analytics['vulnerable_individuals'] ?? [];
    $evacuationOperations  = $analytics['evacuation_operations'] ?? [];
    $resourceRequests      = $analytics['resource_requests'] ?? [];
    $centerIssues          = $analytics['center_issues'] ?? [];
    $broadcasts            = $analytics['broadcasts'] ?? [];
    $totalIndividuals      = (int) ($summary['total_individuals'] ?? 0);
@endphp

{{-- SECTION I: EVACUATION OPERATIONS OVERVIEW --}}
@if(in_array('overview', $activeSections, true))
<div class="bdrrmc-section">
    <div class="bdrrmc-section-title">{{ $nextRoman() }}. Evacuation Operations Overview</div>

    <div class="bdrrmc-sub-title">Event &amp; evacuation summary</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 34%;">Metric</th>
                <th style="width: 66%;">Recorded Value</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Disaster Event</td>
                <td>{{ $eventDetails['name'] ?? ($meta['event'] ?? 'Not recorded') }}</td>
            </tr>
            <tr>
                <td>Disaster Type / Severity</td>
                <td>{{ $eventDetails['type'] ?? 'Not recorded' }} &mdash; {{ $eventDetails['severity'] ?? 'Not recorded' }}</td>
            </tr>
            <tr>
                <td>Event Status &amp; Timeline</td>
                <td>{{ $eventDetails['status'] ?? 'Not recorded' }} ({{ $eventDetails['started_at'] ?? 'Not recorded' }} to {{ $eventDetails['ended_at'] ?? 'Ongoing' }})</td>
            </tr>
            <tr>
                <td>Active Evacuation Centers</td>
                <td>{{ number_format((int) ($summary['active_centers'] ?? count($centers))) }} center(s) (Average Occupancy: {{ number_format((float) ($summary['avg_occupancy_pct'] ?? 0), 1) }}%)</td>
            </tr>
            <tr>
                <td>Evacuated Families (Households)</td>
                <td>{{ number_format((int) ($summary['total_households'] ?? 0)) }} household(s) ({{ number_format((int) ($summary['checked_out_households'] ?? 0)) }} checked out / returned)</td>
            </tr>
            <tr>
                <td>Evacuated Population (Individuals)</td>
                <td>{{ number_format($totalIndividuals) }} person(s)</td>
            </tr>
            <tr>
                <td>Recorded Resource Requests / Center Issues</td>
                <td>{{ number_format(count($resourceRequests)) }} request(s) / {{ number_format(count($centerIssues)) }} issue report(s)</td>
            </tr>
        </tbody>
    </table>

    <div class="bdrrmc-sub-title">Admission method breakdown</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 44%;">Verification / Intake Method</th>
                <th style="width: 28%;">Households</th>
                <th style="width: 28%;">Individuals (persons)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($admissionMethods as $am)
            <tr>
                <td>{{ $am['method'] ?? 'Not recorded' }}</td>
                <td>{{ number_format((int) ($am['households'] ?? 0)) }}</td>
                <td>{{ number_format((int) ($am['individuals'] ?? 0)) }}</td>
            </tr>
            @empty
            <tr class="not-recorded">
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>
@endif

{{-- SECTION II: STATUS OF EVACUATION CENTERS & UNITS --}}
@if(in_array('centers', $activeSections, true))
<div class="bdrrmc-section">
    <div class="bdrrmc-section-title">{{ $nextRoman() }}. Status of Evacuation Centers &amp; Units</div>

    <div class="bdrrmc-sub-title">Evacuation centers</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 30%;">Center</th>
                <th style="width: 12%;">Status</th>
                <th style="width: 14%;">Capacity (persons)</th>
                <th style="width: 14%;">Occupancy (persons)</th>
                <th style="width: 14%;">Vacancy (persons)</th>
                <th style="width: 16%;">Utilization (%)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($centers as $c)
            @php
                $cap = (int) ($c['capacity'] ?? 0);
                $occ = (int) ($c['current_occupancy'] ?? 0);
                $vac = max(0, $cap - $occ);
                $pct = isset($c['occupancy_pct']) ? (float) $c['occupancy_pct'] : ($cap > 0 ? round(($occ / $cap) * 100, 1) : 0);
            @endphp
            <tr>
                <td>{{ $c['name'] ?? 'Not recorded' }}</td>
                <td>{{ strtolower((string) ($c['status'] ?? 'active')) }}</td>
                <td>{{ number_format($cap) }}</td>
                <td>{{ number_format($occ) }}</td>
                <td>{{ number_format($vac) }}</td>
                <td>{{ number_format($pct, 1) }}%</td>
            </tr>
            @empty
            <tr class="not-recorded">
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
            </tr>
            @endforelse
        </tbody>
    </table>

    <div class="bdrrmc-sub-title">Accommodation units &amp; room allocation</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 28%;">Evacuation Center</th>
                <th style="width: 20%;">Unit / Room</th>
                <th style="width: 16%;">Type</th>
                <th style="width: 12%;">Capacity</th>
                <th style="width: 12%;">Occupied</th>
                <th style="width: 12%;">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($accommodationUnits as $u)
            <tr>
                <td>{{ $u['evacuation_center'] ?? 'Not recorded' }}</td>
                <td>{{ $u['unit_name'] ?? 'Not recorded' }}</td>
                <td>{{ $u['unit_type'] ?? 'Unit' }}</td>
                <td>{{ number_format((int) ($u['capacity'] ?? 0)) }}</td>
                <td>{{ number_format((int) ($u['occupied'] ?? 0)) }}</td>
                <td>{{ strtolower((string) ($u['status'] ?? 'active')) }}</td>
            </tr>
            @empty
            <tr class="not-recorded">
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>
@endif

{{-- SECTION III: EVACUEE DEMOGRAPHICS & VULNERABLE GROUPS --}}
@if(in_array('demographics', $activeSections, true))
<div class="bdrrmc-section">
    <div class="bdrrmc-section-title">{{ $nextRoman() }}. Evacuee Demographics &amp; Vulnerable Groups</div>

    <div class="bdrrmc-sub-title">Sex &amp; age group distribution</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 25%;">Classification</th>
                <th style="width: 41%;">Category</th>
                <th style="width: 17%;">Recorded Count</th>
                <th style="width: 17%;">Share (%)</th>
            </tr>
        </thead>
        <tbody>
            @php $hasDemoRows = !empty($genderList) || !empty($ageGroups); @endphp
            @if($hasDemoRows)
                @foreach($genderList as $g)
                @php $gc = (int) ($g['count'] ?? 0); @endphp
                <tr>
                    <td>Sex</td>
                    <td>{{ $g['gender'] ?? 'Unknown' }}</td>
                    <td>{{ number_format($gc) }}</td>
                    <td>{{ $totalIndividuals > 0 ? number_format(($gc / $totalIndividuals) * 100, 1) . '%' : '0.0%' }}</td>
                </tr>
                @endforeach
                @foreach($ageGroups as $a)
                @php $ac = (int) ($a['count'] ?? 0); @endphp
                <tr>
                    <td>Age Bracket</td>
                    <td>{{ $a['label'] ?? 'Unknown' }}</td>
                    <td>{{ number_format($ac) }}</td>
                    <td>{{ $totalIndividuals > 0 ? number_format(($ac / $totalIndividuals) * 100, 1) . '%' : '0.0%' }}</td>
                </tr>
                @endforeach
            @else
                <tr class="not-recorded">
                    <td>Not recorded</td>
                    <td>Not recorded</td>
                    <td>Not recorded</td>
                    <td>Not recorded</td>
                </tr>
            @endif
        </tbody>
    </table>

    <div class="bdrrmc-sub-title">Vulnerable sector summary</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 56%;">Vulnerable Sector</th>
                <th style="width: 22%;">Recorded Individuals</th>
                <th style="width: 22%;">Share of Evacuees (%)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($vulnerableGroups as $vg)
            @php $vc = (int) ($vg['count'] ?? 0); @endphp
            <tr>
                <td>{{ $vg['label'] ?? 'Not recorded' }}</td>
                <td>{{ number_format($vc) }}</td>
                <td>{{ $totalIndividuals > 0 ? number_format(($vc / $totalIndividuals) * 100, 1) . '%' : '0.0%' }}</td>
            </tr>
            @empty
            <tr class="not-recorded">
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
            </tr>
            @endforelse
        </tbody>
    </table>

    <div class="bdrrmc-sub-title">Recorded vulnerable individuals care list</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 15%;">Household Ref</th>
                <th style="width: 23%;">Evacuee Name</th>
                <th style="width: 10%;">Age / Sex</th>
                <th style="width: 22%;">Vulnerability Sector</th>
                <th style="width: 20%;">Evacuation Center</th>
                <th style="width: 10%;">Unit</th>
            </tr>
        </thead>
        <tbody>
            @forelse($vulnerableIndividuals as $vi)
            <tr>
                <td>{{ $vi['household_id'] ?? 'Not recorded' }}</td>
                <td>{{ $vi['member_name'] ?: 'Not recorded' }}</td>
                <td>{{ $vi['age'] ?? '—' }} / {{ $vi['gender'] ?? '—' }}</td>
                <td>{{ $vi['vulnerability'] ?? 'Not recorded' }}</td>
                <td>{{ $vi['evacuation_center'] ?? 'Not recorded' }}</td>
                <td>{{ $vi['unit_room'] ?? 'Unassigned' }}</td>
            </tr>
            @empty
            <tr class="not-recorded">
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>
@endif

{{-- SECTION IV: DROMIC EVACUATED HOUSEHOLDS MASTER LIST --}}
@if(in_array('dromic', $activeSections, true))
<div class="bdrrmc-section">
    <div class="bdrrmc-section-title">{{ $nextRoman() }}. DROMIC Evacuated Households Master List</div>

    <div class="bdrrmc-sub-title">Recorded evacuated households</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 13%;">Family Reference</th>
                <th style="width: 16%;">Household Name</th>
                <th style="width: 12%;">Sitio</th>
                <th style="width: 10%;">Purok</th>
                <th style="width: 8%;">Members</th>
                <th style="width: 18%;">Evacuation Center</th>
                <th style="width: 9%;">Unit</th>
                <th style="width: 7%;">Status</th>
                <th style="width: 7%;">Admitted</th>
            </tr>
        </thead>
        <tbody>
            @forelse($evacuationOperations as $op)
            <tr>
                <td>{{ $op['household_id'] ?? 'Not recorded' }}</td>
                <td>{{ $op['household_name'] ?? 'Not recorded' }}</td>
                <td>{{ $op['sitio'] ?: 'Not recorded' }}</td>
                <td>{{ $op['purok'] ?: 'Not recorded' }}</td>
                <td>{{ number_format((int) ($op['evacuated_count'] ?? 0)) }}</td>
                <td>{{ $op['evacuation_center'] ?? 'Not recorded' }}</td>
                <td>{{ $op['unit_room'] ?? 'Unassigned' }}</td>
                <td>{{ $op['status'] ?? 'Recorded' }}</td>
                <td>{{ $op['date_admitted'] ?: '—' }}</td>
            </tr>
            @empty
            <tr class="not-recorded">
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>
@endif

{{-- SECTION V: CENTER RESOURCE REQUESTS STATUS --}}
@if(in_array('resources', $activeSections, true))
<div class="bdrrmc-section">
    <div class="bdrrmc-section-title">{{ $nextRoman() }}. Center Resource Requests Status</div>

    @php
        $reqStatusCounts = [];
        foreach ($resourceRequests as $r) {
            $st = $r['status'] ?: 'Pending';
            $reqStatusCounts[$st] = ($reqStatusCounts[$st] ?? 0) + 1;
        }
    @endphp
    <div class="bdrrmc-sub-title">Resource request status summary</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 60%;">Request Status</th>
                <th style="width: 40%;">Recorded Requests</th>
            </tr>
        </thead>
        <tbody>
            @forelse($reqStatusCounts as $statusLabel => $cnt)
            <tr>
                <td>{{ $statusLabel }}</td>
                <td>{{ number_format($cnt) }}</td>
            </tr>
            @empty
            <tr class="not-recorded">
                <td>Not recorded</td>
                <td>Not recorded</td>
            </tr>
            @endforelse
        </tbody>
    </table>

    <div class="bdrrmc-sub-title">Recorded resource requests</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 14%;">Request Ref</th>
                <th style="width: 24%;">Evacuation Center</th>
                <th style="width: 22%;">Item / Resource</th>
                <th style="width: 12%;">Quantity</th>
                <th style="width: 12%;">Status</th>
                <th style="width: 16%;">Date Requested</th>
            </tr>
        </thead>
        <tbody>
            @forelse($resourceRequests as $req)
            <tr>
                <td>{{ $req['request_id'] ?? 'Not recorded' }}</td>
                <td>{{ $req['evacuation_center'] ?: 'Not recorded' }}</td>
                <td>{{ $req['resource_type'] ?: 'Not recorded' }}</td>
                <td>{{ number_format((int) ($req['quantity'] ?? 0)) }} {{ $req['unit'] ?? 'units' }}</td>
                <td>{{ $req['status'] ?: 'Pending' }}</td>
                <td>{{ $req['date_requested'] ?: '—' }}</td>
            </tr>
            @empty
            <tr class="not-recorded">
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>
@endif

{{-- SECTION VI: CENTER ISSUE REPORTS --}}
@if(in_array('issues', $activeSections, true))
<div class="bdrrmc-section">
    <div class="bdrrmc-section-title">{{ $nextRoman() }}. Center Issue Reports</div>

    @php
        $issueStatusCounts = [];
        foreach ($centerIssues as $ci) {
            $st = $ci['status'] ?: 'Open';
            $issueStatusCounts[$st] = ($issueStatusCounts[$st] ?? 0) + 1;
        }
    @endphp
    <div class="bdrrmc-sub-title">Issue report status summary</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 60%;">Issue Status</th>
                <th style="width: 40%;">Recorded Issues</th>
            </tr>
        </thead>
        <tbody>
            @forelse($issueStatusCounts as $statusLabel => $cnt)
            <tr>
                <td>{{ $statusLabel }}</td>
                <td>{{ number_format($cnt) }}</td>
            </tr>
            @empty
            <tr class="not-recorded">
                <td>Not recorded</td>
                <td>Not recorded</td>
            </tr>
            @endforelse
        </tbody>
    </table>

    <div class="bdrrmc-sub-title">Recorded center issue reports</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 14%;">Report Ref</th>
                <th style="width: 22%;">Evacuation Center</th>
                <th style="width: 14%;">Category</th>
                <th style="width: 24%;">Issue Title</th>
                <th style="width: 11%;">Status</th>
                <th style="width: 15%;">Date Reported</th>
            </tr>
        </thead>
        <tbody>
            @forelse($centerIssues as $issue)
            <tr>
                <td>{{ $issue['report_id'] ?? 'Not recorded' }}</td>
                <td>{{ $issue['evacuation_center'] ?: 'Not recorded' }}</td>
                <td>{{ $issue['category'] ?: 'General' }}</td>
                <td>{{ $issue['title'] ?: 'Not recorded' }}</td>
                <td>{{ $issue['status'] ?: 'Open' }}</td>
                <td>{{ $issue['date_reported'] ?: '—' }}</td>
            </tr>
            @empty
            <tr class="not-recorded">
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>
@endif

{{-- SECTION VII: EMERGENCY ALERT BROADCASTS --}}
@if(in_array('broadcasts', $activeSections, true))
<div class="bdrrmc-section">
    <div class="bdrrmc-section-title">{{ $nextRoman() }}. Emergency Alert Broadcasts</div>

    <div class="bdrrmc-sub-title">Recorded SMS &amp; push broadcast campaigns</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 24%;">Broadcast Title</th>
                <th style="width: 12%;">Channel</th>
                <th style="width: 24%;">Target Scope</th>
                <th style="width: 14%;">Delivered / Recipients</th>
                <th style="width: 11%;">Status</th>
                <th style="width: 15%;">Sent At</th>
            </tr>
        </thead>
        <tbody>
            @forelse($broadcasts as $b)
            <tr>
                <td>{{ $b['title'] ?? 'Not recorded' }}</td>
                <td>{{ $b['channel'] ?? 'SMS/PUSH' }}</td>
                <td>{{ $b['target_scope'] ?? 'All Households' }}</td>
                <td>{{ number_format((int) ($b['delivered_count'] ?? 0)) }} / {{ number_format((int) ($b['recipients_count'] ?? 0)) }}</td>
                <td>{{ $b['status'] ?? 'Sent' }}</td>
                <td>{{ $b['sent_at'] ?: '—' }}</td>
            </tr>
            @empty
            <tr class="not-recorded">
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
                <td>Not recorded</td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>
@endif
@endsection
