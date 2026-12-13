<?php

namespace App\Http\Controllers\API\External;

use App\Domains\Analytics\Services\AnalyticsExportService;
use App\Domains\Analytics\Support\AnalyticsDateRange;
use App\Domains\Analytics\Support\ExportResponseRenderer;
use App\Domains\EvacuationEvents\Models\DisasterEvent;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExternalReportController extends Controller
{
    public function __construct(
        private AnalyticsExportService $exportService,
        private ExportResponseRenderer $renderer,
    ) {}

    /**
     * GET /api/v1/external/reports/options
     * Returns dynamic disaster events, evacuation centers, sitios, and available finding sections.
     */
    public function options(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data'   => $this->exportService->getReportOptions(),
        ]);
    }

    /**
     * GET  /api/v1/external/reports
     * POST /api/v1/external/reports/generate
     *
     * Supports two delivery modes:
     * - format=json (default): Returns raw structured analytics JSON directly in the HTTP response body.
     * - format=pdf: Renders the official EvaTrack PDF report with live data, persists it to REPORT_DISK,
     *               and returns JSON containing an expiring signed `download_url` (inline preview/download)
     *               and `attachment_url` (forced file download).
     */
    public function generate(Request $request): Response
    {
        $validated = $request->validate([
            'report_type'       => 'nullable|string|in:demographics,dromic,utilization,vulnerable,resources,issues,daily-intake,general,all',
            'format'            => 'nullable|string|in:json,pdf,csv',
            'event_id'          => 'nullable|string',
            'center_id'         => 'nullable|string',
            'sitio_id'          => 'nullable|string',
            'sections'          => 'nullable',
            'partner_reference' => 'nullable|string|max:100',
            'range'             => 'nullable|string|in:24h,3d,7d,all',
            'start_date'        => 'nullable|date',
            'end_date'          => 'nullable|date|after_or_equal:start_date',
        ]);

        $reportType    = strtolower($validated['report_type'] ?? 'general');
        $format        = strtolower($validated['format'] ?? 'json');
        $eventId       = $validated['event_id'] ?? 'all';
        $centerId      = ($validated['center_id'] ?? 'all') !== 'all' ? $validated['center_id'] : null;
        $range         = $validated['range'] ?? null;
        $selectedEvent = $eventId !== 'all' ? DisasterEvent::find($eventId) : null;
        [$startDate, $endDate] = AnalyticsDateRange::resolve(
            $range,
            $validated['start_date'] ?? null,
            $validated['end_date'] ?? null,
            $selectedEvent
        );

        if ($format === 'pdf') {
            return $this->generatePdfLink($request, $reportType, $eventId, $centerId, $startDate, $endDate);
        }

        if ($format === 'csv') {
            return $this->generateCsvLink($request, $reportType);
        }

        if (in_array($reportType, ['general', 'all'], true)) {
            $generalReport = $this->exportService->buildExternalGeneralReport(
                $request,
                $eventId,
                $centerId,
                $startDate,
                $endDate
            );

            return response()->json([
                'status'      => 'success',
                'report_type' => 'general',
                'format'      => 'json',
                'meta'        => [
                    'event_id'     => $eventId,
                    'center_id'    => $centerId ?? 'all',
                    'range'        => AnalyticsDateRange::label($range, $selectedEvent),
                    'start_date'   => $startDate ?? 'N/A',
                    'end_date'     => $endDate ?? 'N/A',
                    'generated_at' => now()->toIso8601String(),
                    'generated_by' => 'External System API',
                ],
                'data' => $generalReport,
            ], 200);
        }

        $payload = $this->exportService->buildReport($reportType, $request);

        return $this->renderer->toJsonResponse($payload);
    }

    /**
     * Generates the official EvaTrack PDF binary, saves it to the active report disk,
     * and returns a 30-minute expiring signed URL for preview and download.
     */
    private function generatePdfLink(
        Request $request,
        string $reportType,
        string $eventId,
        ?string $centerId,
        ?string $startDate,
        ?string $endDate
    ): JsonResponse {
        if (in_array($reportType, ['general', 'all'], true)) {
            $generalReport = $this->exportService->buildExternalGeneralReport(
                $request,
                $eventId,
                $centerId,
                $startDate,
                $endDate
            );

            $pdfBinary = $this->renderer->renderViewToPdfBinary('exports.general', [
                'title'            => 'BDRRMC Evacuation Operations Report',
                'meta'             => $this->exportService->getFilterMeta($request),
                'analytics'        => $generalReport,
                'selectedSections' => $generalReport['selected_sections'] ?? null,
                'partnerReference' => $generalReport['partner_reference'] ?? null,
            ]);
        } else {
            $payload   = $this->exportService->buildReport($reportType, $request);
            $pdfBinary = $this->renderer->toPdfBinary($payload);
        }

        $safePrefix  = $reportType === 'all' ? 'general' : $reportType;
        $timestamp   = now()->format('Ymd_His');
        $randomHash  = Str::random(8);
        $fileName    = "evatrack_{$safePrefix}_{$timestamp}_{$randomHash}.pdf";
        $storagePath = "reports/{$fileName}";

        $disk = env('REPORT_DISK', 'local');
        Storage::disk($disk)->put($storagePath, $pdfBinary);

        $expiresAt = now()->addMinutes(30);

        if ($disk === 's3') {
            $downloadUrl = Storage::disk('s3')->temporaryUrl($storagePath, $expiresAt, [
                'ResponseContentType'        => 'application/pdf',
                'ResponseContentDisposition' => "inline; filename=\"{$fileName}\"",
            ]);
            $attachmentUrl = Storage::disk('s3')->temporaryUrl($storagePath, $expiresAt, [
                'ResponseContentType'        => 'application/pdf',
                'ResponseContentDisposition' => "attachment; filename=\"{$fileName}\"",
            ]);
        } else {
            $downloadUrl = URL::temporarySignedRoute(
                'external.reports.download',
                $expiresAt,
                ['filename' => $fileName]
            );
            $attachmentUrl = URL::temporarySignedRoute(
                'external.reports.download',
                $expiresAt,
                ['filename' => $fileName, 'download' => 1]
            );
        }

        return response()->json([
            'status'             => 'success',
            'message'            => 'Report generated successfully.',
            'report_type'        => $safePrefix,
            'format'             => 'pdf',
            'file_name'          => $fileName,
            'download_url'       => $downloadUrl,
            'attachment_url'     => $attachmentUrl,
            'expires_at'         => $expiresAt->toIso8601String(),
            'expires_in_minutes' => 30,
        ], 200);
    }

    /**
     * Generates a CSV report file, saves it to the active report disk,
     * and returns a 30-minute expiring signed URL for download.
     */
    private function generateCsvLink(Request $request, string $reportType): JsonResponse
    {
        $payload = in_array($reportType, ['general', 'all'], true)
            ? $this->exportService->buildSituationReportPayload($request)
            : $this->exportService->buildReport($reportType, $request);

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, "\xEF\xBB\xBF");
        if (!empty($payload->headers)) {
            fputcsv($stream, $payload->headers);
        }
        foreach ($payload->rows as $row) {
            fputcsv($stream, array_map(
                fn ($val) => is_bool($val) ? ($val ? 'Yes' : 'No') : ($val ?? ''),
                $row
            ));
        }
        if (!empty($payload->totalsRows)) {
            fputcsv($stream, []);
            foreach ($payload->totalsRows as $totalRow) {
                fputcsv($stream, array_map(
                    fn ($val) => is_bool($val) ? ($val ? 'Yes' : 'No') : ($val ?? ''),
                    $totalRow
                ));
            }
        }
        rewind($stream);
        $csvContent = stream_get_contents($stream);
        fclose($stream);

        $safePrefix  = $reportType === 'all' ? 'general' : $reportType;
        $timestamp   = now()->format('Ymd_His');
        $randomHash  = Str::random(8);
        $fileName    = "evatrack_{$safePrefix}_{$timestamp}_{$randomHash}.csv";
        $storagePath = "reports/{$fileName}";

        $disk = env('REPORT_DISK', 'local');
        Storage::disk($disk)->put($storagePath, $csvContent);

        $expiresAt = now()->addMinutes(30);
        if ($disk === 's3') {
            $downloadUrl = Storage::disk('s3')->temporaryUrl($storagePath, $expiresAt, [
                'ResponseContentType'        => 'text/csv; charset=UTF-8',
                'ResponseContentDisposition' => "attachment; filename=\"{$fileName}\"",
            ]);
            $attachmentUrl = $downloadUrl;
        } else {
            $downloadUrl = URL::temporarySignedRoute(
                'external.reports.download',
                $expiresAt,
                ['filename' => $fileName, 'download' => 1]
            );
            $attachmentUrl = $downloadUrl;
        }

        return response()->json([
            'status'             => 'success',
            'message'            => 'Report generated successfully.',
            'report_type'        => $safePrefix,
            'format'             => 'csv',
            'file_name'          => $fileName,
            'download_url'       => $downloadUrl,
            'attachment_url'     => $attachmentUrl,
            'expires_at'         => $expiresAt->toIso8601String(),
            'expires_in_minutes' => 30,
        ], 200);
    }

    /**
     * GET /api/v1/external/reports/download/{filename}
     * Serves the generated PDF or CSV from local storage using a Laravel signed URL.
     */
    public function download(Request $request, string $filename): StreamedResponse
    {
        $safeName = basename($filename);
        $disk     = env('REPORT_DISK', 'local');
        $filePath = "reports/{$safeName}";

        if (!Storage::disk($disk)->exists($filePath)) {
            abort(404, 'The requested report file does not exist or has expired.');
        }

        $isCsv       = str_ends_with(strtolower($safeName), '.csv');
        $contentType = $isCsv ? 'text/csv; charset=UTF-8' : 'application/pdf';
        $disposition = ($isCsv || $request->boolean('download')) ? 'attachment' : 'inline';

        return Storage::disk($disk)->response($filePath, $safeName, [
            'Content-Type'        => $contentType,
            'Content-Disposition' => "{$disposition}; filename=\"{$safeName}\"",
            'Cache-Control'       => 'private, max-age=1800',
        ]);
    }
}
