<?php

namespace App\Domains\Analytics\DTOs;

/**
 * Immutable payload returned by AnalyticsExportService builders and consumed by ExportResponseRenderer.
 */
final class ExportReportPayload
{
    /**
     * @param  array<int, string>        $headers
     * @param  array<int, array<int, mixed>> $rows
     * @param  array<string, mixed>      $pdfData
     * @param  array<int, array<int, mixed>> $totalsRows
     */
    public function __construct(
        public readonly array $headers,
        public readonly array $rows,
        public readonly string $filePrefix,
        public readonly string $pdfView,
        public readonly array $pdfData,
        public readonly array $totalsRows = [],
    ) {}
}
