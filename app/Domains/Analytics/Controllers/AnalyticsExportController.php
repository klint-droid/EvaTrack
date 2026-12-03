<?php

namespace App\Domains\Analytics\Controllers;

use App\Domains\Analytics\Services\AnalyticsExportService;
use App\Domains\Analytics\Support\ExportResponseRenderer;
use App\Http\Controllers\API\BaseApiController;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;

/**
 * Thin HTTP controller for internal analytics report exports (JSON / PDF).
 * Strictly inherits BaseApiController role authorization without overrides (LSP-compliant).
 */
class AnalyticsExportController extends BaseApiController
{
    public function __construct(
        protected AnalyticsExportService $exportService,
        protected ExportResponseRenderer $renderer,
    ) {}

    // ─── 1. DROMIC MASTER LIST ───

    #[OA\Get(
        path: '/analytics/export/dromic',
        summary: 'Export DROMIC Master List',
        security: [['bearerAuth' => []]],
        tags: ['Analytics']
    )]
    #[OA\Parameter(name: 'event_id', in: 'query', description: 'Filter by event ID', required: false, schema: new OA\Schema(type: 'string'))]
    #[OA\Parameter(name: 'center_id', in: 'query', description: 'Filter by center ID', required: false, schema: new OA\Schema(type: 'string'))]
    #[OA\Parameter(name: 'start_date', in: 'query', description: 'Start date filter', required: false, schema: new OA\Schema(type: 'string', format: 'date'))]
    #[OA\Parameter(name: 'end_date', in: 'query', description: 'End date filter', required: false, schema: new OA\Schema(type: 'string', format: 'date'))]
    #[OA\Parameter(name: 'format', in: 'query', description: 'Export format (json, pdf)', required: false, schema: new OA\Schema(type: 'string', enum: ['json', 'pdf'], default: 'json'))]
    #[OA\Response(response: 200, description: 'Success')]
    #[OA\Response(response: 401, description: 'Unauthenticated')]
    public function dromicMasterList(Request $request): Response
    {
        $this->authorizeRole('super_admin', 'evac_admin', 'evac_personnel');

        return $this->renderer->respond($request, $this->exportService->buildDromicMasterList($request));
    }

    // ─── 2. DEMOGRAPHIC SUMMARY ───

    #[OA\Get(
        path: '/analytics/export/demographics',
        summary: 'Export Demographic Summary',
        security: [['bearerAuth' => []]],
        tags: ['Analytics']
    )]
    #[OA\Parameter(name: 'event_id', in: 'query', description: 'Filter by event ID', required: false, schema: new OA\Schema(type: 'string'))]
    #[OA\Parameter(name: 'center_id', in: 'query', description: 'Filter by center ID', required: false, schema: new OA\Schema(type: 'string'))]
    #[OA\Parameter(name: 'start_date', in: 'query', description: 'Start date filter', required: false, schema: new OA\Schema(type: 'string', format: 'date'))]
    #[OA\Parameter(name: 'end_date', in: 'query', description: 'End date filter', required: false, schema: new OA\Schema(type: 'string', format: 'date'))]
    #[OA\Parameter(name: 'format', in: 'query', description: 'Export format (json, pdf)', required: false, schema: new OA\Schema(type: 'string', enum: ['json', 'pdf'], default: 'json'))]
    #[OA\Response(response: 200, description: 'Success')]
    #[OA\Response(response: 401, description: 'Unauthenticated')]
    public function demographicSummary(Request $request): Response
    {
        $this->authorizeRole('super_admin', 'evac_admin', 'evac_personnel');

        return $this->renderer->respond($request, $this->exportService->buildDemographicSummary($request));
    }

    // ─── 3. CENTER UTILIZATION ───

    #[OA\Get(
        path: '/analytics/export/utilization',
        summary: 'Export Center Utilization Summary',
        security: [['bearerAuth' => []]],
        tags: ['Analytics']
    )]
    #[OA\Parameter(name: 'event_id', in: 'query', description: 'Filter by event ID', required: false, schema: new OA\Schema(type: 'string'))]
    #[OA\Parameter(name: 'center_id', in: 'query', description: 'Filter by center ID', required: false, schema: new OA\Schema(type: 'string'))]
    #[OA\Parameter(name: 'start_date', in: 'query', description: 'Start date filter', required: false, schema: new OA\Schema(type: 'string', format: 'date'))]
    #[OA\Parameter(name: 'end_date', in: 'query', description: 'End date filter', required: false, schema: new OA\Schema(type: 'string', format: 'date'))]
    #[OA\Parameter(name: 'format', in: 'query', description: 'Export format (json, pdf)', required: false, schema: new OA\Schema(type: 'string', enum: ['json', 'pdf'], default: 'json'))]
    #[OA\Response(response: 200, description: 'Success')]
    #[OA\Response(response: 401, description: 'Unauthenticated')]
    public function centerUtilization(Request $request): Response
    {
        $this->authorizeRole('super_admin', 'evac_admin', 'evac_personnel');

        return $this->renderer->respond($request, $this->exportService->buildCenterUtilization($request));
    }

    // ─── 4. VULNERABLE GROUPS CARE LIST ───

    #[OA\Get(
        path: '/analytics/export/vulnerable',
        summary: 'Export Vulnerable Groups Care List',
        security: [['bearerAuth' => []]],
        tags: ['Analytics']
    )]
    #[OA\Parameter(name: 'event_id', in: 'query', description: 'Filter by event ID', required: false, schema: new OA\Schema(type: 'string'))]
    #[OA\Parameter(name: 'center_id', in: 'query', description: 'Filter by center ID', required: false, schema: new OA\Schema(type: 'string'))]
    #[OA\Parameter(name: 'start_date', in: 'query', description: 'Start date filter', required: false, schema: new OA\Schema(type: 'string', format: 'date'))]
    #[OA\Parameter(name: 'end_date', in: 'query', description: 'End date filter', required: false, schema: new OA\Schema(type: 'string', format: 'date'))]
    #[OA\Parameter(name: 'format', in: 'query', description: 'Export format (json, pdf)', required: false, schema: new OA\Schema(type: 'string', enum: ['json', 'pdf'], default: 'json'))]
    #[OA\Response(response: 200, description: 'Success')]
    #[OA\Response(response: 401, description: 'Unauthenticated')]
    public function vulnerableGroups(Request $request): Response
    {
        $this->authorizeRole('super_admin', 'evac_admin', 'evac_personnel');

        return $this->renderer->respond($request, $this->exportService->buildVulnerableGroups($request));
    }

    // ─── 5. RESOURCE REQUESTS ───

    #[OA\Get(
        path: '/analytics/export/resources',
        summary: 'Export Resource Requests Summary',
        security: [['bearerAuth' => []]],
        tags: ['Analytics']
    )]
    #[OA\Parameter(name: 'center_id', in: 'query', description: 'Filter by center ID', required: false, schema: new OA\Schema(type: 'string'))]
    #[OA\Parameter(name: 'start_date', in: 'query', description: 'Start date filter', required: false, schema: new OA\Schema(type: 'string', format: 'date'))]
    #[OA\Parameter(name: 'end_date', in: 'query', description: 'End date filter', required: false, schema: new OA\Schema(type: 'string', format: 'date'))]
    #[OA\Parameter(name: 'format', in: 'query', description: 'Export format (json, pdf)', required: false, schema: new OA\Schema(type: 'string', enum: ['json', 'pdf'], default: 'json'))]
    #[OA\Response(response: 200, description: 'Success')]
    #[OA\Response(response: 401, description: 'Unauthenticated')]
    public function resourceRequests(Request $request): Response
    {
        $this->authorizeRole('super_admin', 'evac_admin', 'evac_personnel');

        return $this->renderer->respond($request, $this->exportService->buildResourceRequests($request));
    }

    // ─── 6. CENTER ISSUES ───

    #[OA\Get(
        path: '/analytics/export/issues',
        summary: 'Export Center Issues Summary',
        security: [['bearerAuth' => []]],
        tags: ['Analytics']
    )]
    #[OA\Parameter(name: 'center_id', in: 'query', description: 'Filter by center ID', required: false, schema: new OA\Schema(type: 'string'))]
    #[OA\Parameter(name: 'start_date', in: 'query', description: 'Start date filter', required: false, schema: new OA\Schema(type: 'string', format: 'date'))]
    #[OA\Parameter(name: 'end_date', in: 'query', description: 'End date filter', required: false, schema: new OA\Schema(type: 'string', format: 'date'))]
    #[OA\Parameter(name: 'format', in: 'query', description: 'Export format (json, pdf)', required: false, schema: new OA\Schema(type: 'string', enum: ['json', 'pdf'], default: 'json'))]
    #[OA\Response(response: 200, description: 'Success')]
    #[OA\Response(response: 401, description: 'Unauthenticated')]
    public function centerIssues(Request $request): Response
    {
        $this->authorizeRole('super_admin', 'evac_admin', 'evac_personnel');

        return $this->renderer->respond($request, $this->exportService->buildCenterIssues($request));
    }

    // ─── 7. DAILY INTAKE TRENDS ───

    #[OA\Get(
        path: '/analytics/export/daily-intake',
        summary: 'Export Daily Intake Trends',
        security: [['bearerAuth' => []]],
        tags: ['Analytics']
    )]
    #[OA\Parameter(name: 'event_id', in: 'query', description: 'Filter by event ID', required: false, schema: new OA\Schema(type: 'string'))]
    #[OA\Parameter(name: 'center_id', in: 'query', description: 'Filter by center ID', required: false, schema: new OA\Schema(type: 'string'))]
    #[OA\Parameter(name: 'start_date', in: 'query', description: 'Start date filter', required: false, schema: new OA\Schema(type: 'string', format: 'date'))]
    #[OA\Parameter(name: 'end_date', in: 'query', description: 'End date filter', required: false, schema: new OA\Schema(type: 'string', format: 'date'))]
    #[OA\Response(response: 200, description: 'Success')]
    #[OA\Response(response: 401, description: 'Unauthenticated')]
    public function dailyIntake(Request $request): Response
    {
        $this->authorizeRole('super_admin', 'evac_admin', 'evac_personnel');

        return $this->renderer->respond($request, $this->exportService->buildDailyIntake($request));
    }
}
