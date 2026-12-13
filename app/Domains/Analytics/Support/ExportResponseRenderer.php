<?php

namespace App\Domains\Analytics\Support;

use App\Domains\Analytics\DTOs\ExportReportPayload;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Renders structured ExportReportPayload instances as CSV downloads, DomPDF documents, or JSON.
 */
class ExportResponseRenderer
{
    public function respond(Request $request, ExportReportPayload $payload): Response
    {
        $format = strtolower((string) $request->input('format', 'csv'));

        if ($format === 'pdf') {
            return $this->toPdfDownload($payload);
        }

        if ($format === 'json') {
            return $this->toJsonResponse($payload);
        }

        return $this->toCsvDownload($payload);
    }

    public function toCsvDownload(ExportReportPayload $payload): StreamedResponse
    {
        $fileName = $payload->filePrefix . '_' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($payload) {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM for clean Excel compatibility
            fwrite($handle, "\xEF\xBB\xBF");

            if (!empty($payload->headers)) {
                fputcsv($handle, $payload->headers);
            }

            foreach ($payload->rows as $row) {
                fputcsv($handle, array_map(
                    fn ($val) => is_bool($val) ? ($val ? 'Yes' : 'No') : ($val ?? ''),
                    $row
                ));
            }

            if (!empty($payload->totalsRows)) {
                fputcsv($handle, []);
                foreach ($payload->totalsRows as $totalRow) {
                    fputcsv($handle, array_map(
                        fn ($val) => is_bool($val) ? ($val ? 'Yes' : 'No') : ($val ?? ''),
                        $totalRow
                    ));
                }
            }

            fclose($handle);
        }, $fileName, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function toPdfDownload(ExportReportPayload $payload): Response
    {
        $pdfData = $this->normalizePdfMeta($payload->pdfData);

        $pdf = Pdf::loadView($payload->pdfView, $pdfData)
            ->setPaper('a4', 'landscape')
            ->setOption('isRemoteEnabled', true);

        $fileName = $payload->filePrefix . '_' . now()->format('Y-m-d') . '.pdf';

        return $pdf->download($fileName);
    }

    public function toPdfBinary(ExportReportPayload $payload): string
    {
        return $this->renderViewToPdfBinary($payload->pdfView, $payload->pdfData);
    }

    public function renderViewToPdfBinary(string $view, array $pdfData): string
    {
        $normalizedData = $this->normalizePdfMeta($pdfData);

        return Pdf::loadView($view, $normalizedData)
            ->setPaper('a4', 'landscape')
            ->setOption('isRemoteEnabled', true)
            ->output();
    }

    public function toJsonResponse(ExportReportPayload $payload): JsonResponse
    {
        $normalizedKeys = array_map(function (string $header) {
            $clean = trim(preg_replace('/[^A-Za-z0-9]+/', ' ', $header));

            return Str::snake(strtolower($clean));
        }, $payload->headers);

        $structuredRows = [];
        foreach ($payload->rows as $row) {
            // Skip visual-only section separator rows (where all but first column are empty)
            $nonEmpty = array_filter($row, fn ($v) => $v !== '' && $v !== null);
            if (count($nonEmpty) === 0) {
                continue;
            }
            if (count($nonEmpty) === 1 && count($payload->headers) > 2 && ($row[1] ?? '') === '' && ($row[2] ?? '') === '') {
                continue;
            }

            $item = [];
            foreach ($normalizedKeys as $idx => $key) {
                if ($key === '') {
                    continue;
                }
                $item[$key] = $row[$idx] ?? null;
            }
            $structuredRows[] = $item;
        }

        $summary = $payload->pdfData['summaryStats'] ?? [];
        if (empty($summary) && !empty($payload->totalsRows)) {
            foreach ($payload->totalsRows as $tr) {
                if (count($tr) >= 2 && ($tr[0] ?? '') !== '') {
                    $k = Str::snake(strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', ' ', (string) $tr[0]))));
                    if ($k !== '') {
                        $summary[$k] = $tr[1];
                    }
                }
            }
        }

        $meta                 = $payload->pdfData['meta'] ?? [];
        $meta['title']        = $payload->pdfData['title'] ?? $payload->filePrefix;
        $meta['record_count'] = count($structuredRows);

        return response()->json([
            'status'      => 'success',
            'report_type' => strtolower($payload->filePrefix),
            'format'      => 'json',
            'meta'        => $meta,
            'summary'     => $summary,
            'data'        => $structuredRows,
        ]);
    }

    private function normalizePdfMeta(array $pdfData): array
    {
        $pdfMeta = $pdfData['meta'] ?? [];
        if (!empty($pdfMeta['generated_at'])) {
            try {
                $pdfMeta['generated_at'] = Carbon::parse($pdfMeta['generated_at'])->format('Y-m-d H:i:s');
            } catch (\Throwable) {
                // Keep original timestamp string if parsing fails
            }
        }
        $pdfData['meta'] = $pdfMeta;

        return $pdfData;
    }
}
