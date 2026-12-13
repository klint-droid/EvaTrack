<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $title ?? 'BDRRMC Evacuation Operations Report' }}</title>
    <style>
        @page {
            margin: 40px 36px 52px 36px;
        }
        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            font-size: 10.5px;
            color: #111827;
            margin: 0;
            padding: 0;
            line-height: 1.45;
        }
        .header {
            margin-bottom: 16px;
            padding-bottom: 8px;
        }
        .letterhead {
            text-align: center;
            color: #111827;
            font-size: 11px;
            line-height: 1.55;
            margin-bottom: 12px;
        }
        .report-title {
            text-align: center;
            font-size: 16.5px;
            font-weight: bold;
            color: #000000;
            line-height: 1.35;
            margin: 10px 0 12px 0;
        }
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
            font-size: 9.5px;
        }
        .meta-table td {
            padding: 4px 7px;
            border: 1px solid #9ca3af;
            vertical-align: top;
        }
        .meta-label {
            font-weight: bold;
            background-color: #efefef;
            color: #111827;
            width: 15%;
        }
        .meta-value {
            color: #111827;
            width: 35%;
        }
        .bdrrmc-section {
            margin-top: 16px;
            margin-bottom: 6px;
        }
        .bdrrmc-section-title {
            font-size: 12.5px;
            font-weight: bold;
            color: #111827;
            border-bottom: 1.5px solid #111827;
            padding-bottom: 3px;
            margin: 0 0 8px 0;
            page-break-after: avoid;
        }
        .bdrrmc-sub-title {
            font-size: 10px;
            font-weight: bold;
            color: #111827;
            margin: 10px 0 4px 0;
            page-break-after: avoid;
        }
        table.data-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
            margin-bottom: 8px;
            font-size: 9.5px;
        }
        table.data-table thead {
            display: table-header-group;
        }
        table.data-table tr {
            page-break-inside: avoid;
        }
        table.data-table th {
            background-color: #efefef;
            color: #111827;
            font-weight: bold;
            text-align: left;
            padding: 6px 8px;
            border: 1px solid #9ca3af;
            font-size: 9px;
        }
        table.data-table td {
            padding: 5.5px 8px;
            border: 1px solid #9ca3af;
            color: #1f2937;
            vertical-align: top;
            word-wrap: break-word;
        }
        .not-recorded {
            color: #4b5563;
        }
        .footer {
            position: fixed;
            bottom: -34px;
            left: 0;
            right: 0;
            height: 28px;
            font-size: 8.5px;
            color: #374151;
            border-top: 1px solid #9ca3af;
            padding-top: 5px;
        }
        .page-number:before {
            content: counter(page);
        }
        .page-count:before {
            content: counter(pages);
        }
        .text-center {
            text-align: center;
        }
        .text-right {
            text-align: right;
        }
        .font-bold {
            font-weight: bold;
        }
        .badge {
            padding: 1.5px 5px;
            border: 1px solid #9ca3af;
            border-radius: 2px;
            font-size: 8.5px;
            font-weight: bold;
            background-color: #f3f4f6;
            color: #111827;
        }
        .badge-optimal, .badge-warning, .badge-critical {
            background-color: #f3f4f6;
            color: #111827;
        }
        .page-break {
            page-break-after: always;
        }
    </style>
</head>
<body>
    @php
        $generatedCarbon = !empty($meta['generated_at'])
            ? \Carbon\Carbon::parse($meta['generated_at'])
            : now();
        $asOfLabel = $generatedCarbon->format('j F Y, g:i A');
        $reportNo  = !empty($meta['partner_reference'])
            ? $meta['partner_reference']
            : 'EVACREP-' . $generatedCarbon->format('Ymd') . '-' . str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT);
        $eventLabel = trim((string) ($meta['event'] ?? 'All Disaster Events'));
        $isSpecificEvent = $eventLabel !== '' && !in_array(strtolower($eventLabel), ['all events', 'all disaster events', 'all'], true);
    @endphp

    <div class="header">
        <div class="letterhead">
            <div>Republic of the Philippines</div>
            <div>Province of Cebu</div>
            <div>City of Cebu</div>
            <div>Barangay Mambaling</div>
            <div>Barangay Disaster Risk Reduction and Management Committee (BDRRMC) &ndash; Command Center</div>
        </div>

        <div class="report-title">
            @if($isSpecificEvent)
                BDRRMC Evacuation Report No. {{ $reportNo }} on the<br>
                {{ $eventLabel }} as of {{ $asOfLabel }}
            @else
                BDRRMC Evacuation Report No. {{ $reportNo }}<br>
                {{ $title ?? 'Evacuation Operations Report' }} as of {{ $asOfLabel }}
            @endif
        </div>

        <table class="meta-table">
            <tr>
                <td class="meta-label">Disaster Event</td>
                <td class="meta-value">{{ $meta['event'] ?? 'All Disaster Events' }}</td>
                <td class="meta-label">Reporting Window</td>
                <td class="meta-value">
                    @if(!empty($meta['range']))
                        {{ $meta['range'] }}
                        @if(($meta['start_date'] ?? 'N/A') !== 'N/A' && ($meta['end_date'] ?? 'N/A') !== 'N/A')
                            ({{ \Carbon\Carbon::parse($meta['start_date'])->format('M j, Y H:i') }}
                            to
                            {{ $meta['end_date'] === 'Ongoing' ? 'Ongoing' : \Carbon\Carbon::parse($meta['end_date'])->format('M j, Y H:i') }})
                        @endif
                    @elseif(($meta['start_date'] ?? 'N/A') !== 'N/A' || ($meta['end_date'] ?? 'N/A') !== 'N/A')
                        {{ $meta['start_date'] ?? 'N/A' }} to {{ $meta['end_date'] ?? 'N/A' }}
                    @else
                        All Dates
                    @endif
                </td>
            </tr>
            <tr>
                <td class="meta-label">Location Scope</td>
                <td class="meta-value">{{ $meta['center'] ?? 'All Centers' }}</td>
                <td class="meta-label">Generated By</td>
                <td class="meta-value">{{ $meta['generated_by'] ?? 'EvaTrack System' }}</td>
            </tr>
        </table>
    </div>

    @yield('content')

    <div class="footer">
        <table style="width: 100%; border-collapse: collapse;">
            <tr>
                <td style="text-align: left;">Contains personal data. Handle under RA 10173 (Data Privacy Act).</td>
                <td style="text-align: right; font-weight: bold;">Page <span class="page-number"></span> of <span class="page-count"></span></td>
            </tr>
        </table>
    </div>
</body>
</html>
