<?php

namespace App\Http\Controllers\API\External;

use App\Domains\Analytics\Controllers\AnalyticsExportController;
use App\Domains\Analytics\Services\LiveAnalyticsService;
use App\Domains\Analytics\Support\AnalyticsDateRange;
use App\Domains\EvacuationEvents\Models\DisasterEvent;
use App\Http\Controllers\Controller;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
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
        private LiveAnalyticsService $analyticsService,
        private AnalyticsExportController $exportController
    ) {}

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
        $request->attributes->set('is_external_api', true);

        $validated = $request->validate([
            'report_type' => 'nullable|string|in:demographics,dromic,utilization,vulnerable,resources,issues,daily-intake,general,all',
            'format'      => 'nullable|string|in:json,pdf',
            'event_id'    => 'nullable|string',
            'center_id'   => 'nullable|string',
            'range'       => 'nullable|string|in:24h,3d,7d,all',
            'start_date'  => 'nullable|date',
            'end_date'    => 'nullable|date|after_or_equal:start_date',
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

        // Ensure downstream AnalyticsExportController returns structured JSON
        $request->merge(['format' => 'json']);

        return match ($reportType) {
            'dromic'       => $this->exportController->dromicMasterList($request),
            'demographics' => $this->exportController->demographicSummary($request),
            'utilization'  => $this->exportController->centerUtilization($request),
            'vulnerable'   => $this->exportController->vulnerableGroups($request),
            'resources'    => $this->exportController->resourceRequests($request),
            'issues'       => $this->exportController->centerIssues($request),
            'daily-intake' => $this->exportController->dailyIntake($request),
            default        => response()->json([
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
                'data' => $this->analyticsService->getDashboardAnalytics(
                    $eventId,
                    $centerId,
                    $startDate,
                    $endDate
                ),
            ], 200),
        };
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
        $request->merge(['format' => 'pdf']);

        if (in_array($reportType, ['general', 'all'], true)) {
            $analytics = $this->analyticsService->getDashboardAnalytics(
                $eventId,
                $centerId,
                $startDate,
                $endDate
            );

            $meta = $this->exportController->getFilterMeta($request);
            if (!empty($meta['generated_at'])) {
                try {
                    $meta['generated_at'] = Carbon::parse($meta['generated_at'])->format('Y-m-d H:i:s');
                } catch (\Throwable) {
                    // Keep original string
                }
            }

            $pdfBinary = Pdf::loadView('exports.general', [
                'title'     => 'General Evacuation & Analytics Summary Report',
                'meta'      => $meta,
                'analytics' => $analytics,
            ])
                ->setPaper('a4', 'landscape')
                ->setOption('isRemoteEnabled', true)
                ->output();
        } else {
            $pdfResponse = match ($reportType) {
                'dromic'       => $this->exportController->dromicMasterList($request),
                'demographics' => $this->exportController->demographicSummary($request),
                'utilization'  => $this->exportController->centerUtilization($request),
                'vulnerable'   => $this->exportController->vulnerableGroups($request),
                'resources'    => $this->exportController->resourceRequests($request),
                'issues'       => $this->exportController->centerIssues($request),
                'daily-intake' => $this->exportController->dailyIntake($request),
            };

            $pdfBinary = $pdfResponse->getContent();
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
     * GET /api/v1/external/reports/download/{filename}
     * Serves the generated PDF from local storage using a Laravel signed URL.
     * Defaults to `inline` so external systems can preview in an iframe/new tab
     * and download via browser controls; pass `?download=1` (signed via `attachment_url`)
     * to force an attachment download.
     */
    public function download(Request $request, string $filename): StreamedResponse
    {
        $safeName = basename($filename);
        $disk     = env('REPORT_DISK', 'local');
        $filePath = "reports/{$safeName}";

        if (!Storage::disk($disk)->exists($filePath)) {
            abort(404, 'The requested report file does not exist or has expired.');
        }

        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return Storage::disk($disk)->response($filePath, $safeName, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$safeName}\"",
            'Cache-Control'       => 'private, max-age=1800',
        ]);
    }
}
