<?php

use Illuminate\Support\Facades\Route;
use App\Domains\Authentication\Controllers\AuthController;
use App\Domains\Authentication\Controllers\ForgotPasswordController;
use App\Http\Controllers\API\SyncController;
use App\Domains\Authentication\Controllers\UserController;
use App\Domains\Households\Controllers\HouseholdController;
use App\Domains\EvacuationCenters\Controllers\EvacuationCenterController;
use App\Domains\Evacuations\Controllers\EvacuationController;
use App\Http\Controllers\API\SmsWebhookController;
use App\Http\Controllers\API\Admin\UserAssignmentController;
use App\Domains\Notifications\Controllers\NotificationController;
use App\Domains\Notifications\Controllers\SmsGatewayWebhookController;
use App\Domains\Notifications\Controllers\UserNotificationController;
use App\Domains\EvacuationEvents\Controllers\EvacuationEventController;
use App\Domains\AccommodationUnits\Controllers\AccommodationUnitController;
use App\Domains\AccommodationUnits\Controllers\UnitAllocationController;
use App\Domains\Households\Controllers\HouseholdMemberController;
use App\Domains\ResourceRequests\Controllers\ResourceRequestController;
use App\Domains\ResourceRequests\Controllers\ResourceRequestCommentController;
use App\Domains\CenterIssueReports\Controllers\CenterIssueReportController;
use App\Domains\CenterIssueReports\Controllers\CenterIssueReportCommentController;
use App\Domains\ReferenceData\Controllers\AddressController;
use App\Domains\EvacuationEvents\Controllers\DisasterTypeController;
use App\Domains\EvacuationEvents\Controllers\SeverityLevelController;
use App\Domains\ReferenceData\Controllers\LookupController;
use App\Domains\Analytics\Controllers\AnalyticsController;
use App\Domains\EvacuationCenters\Controllers\CenterExportController;
use App\Domains\EvacuationCenters\Controllers\StatusUpdateController;
use App\Domains\Analytics\Controllers\AnalyticsExportController;

/*
|--------------------------------------------------------------------------
| AUTH ROUTES
|--------------------------------------------------------------------------
*/

Route::post('/login', [AuthController::class, 'apiLogin'])->middleware('throttle:6,1');
Route::post('/forgot-password/lookup', [ForgotPasswordController::class, 'lookup'])->middleware('throttle:10,1');
Route::post('/forgot-password/send-otp', [ForgotPasswordController::class, 'sendOtp'])->middleware('throttle:5,1');
Route::post('/forgot-password/verify-otp', [ForgotPasswordController::class, 'verifyOtp'])->middleware('throttle:10,1');
Route::post('/forgot-password/reset', [ForgotPasswordController::class, 'resetPassword'])->middleware('throttle:5,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'apiLogout']);
    Route::get('/user', [AuthController::class, 'currentUser']);
    Route::put('/user/profile', [UserController::class, 'updateProfile']);
    Route::put('/user/password', [UserController::class, 'updatePassword']);
});

/*
|--------------------------------------------------------------------------
| LOOK UPS
|--------------------------------------------------------------------------
*/
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/lookups', [LookupController::class, 'index']);
});
/*
|--------------------------------------------------------------------------
| USER MANAGEMENT ROUTES
|--------------------------------------------------------------------------
*/

// Staff mentionable directory for comment @tagging (accessible to all staff roles)
Route::middleware(['auth:sanctum', 'role:super_admin,evac_admin,evac_personnel'])->group(function () {
    Route::get('/users/mentionable', [UserController::class, 'mentionable']);
});

// User creation is exclusively restricted to Super Admin
Route::middleware(['auth:sanctum', 'role:super_admin'])->group(function () {
    Route::post('/users', [UserController::class, 'createUser']);
});

// User listing, updating, archiving, restoring, and center assignment
Route::middleware(['auth:sanctum', 'role:super_admin,evac_admin'])->group(function () {
    Route::get('/users', [UserController::class, 'index']);
    Route::get('/users/assignment-logs', [UserController::class, 'assignmentLogs']);
    Route::put('/users/{id}', [UserController::class, 'updateUser']);
    Route::delete('/users/{id}', [UserController::class, 'deleteUser']);
    Route::post('/users/{id}/archive', [UserController::class, 'deleteUser']);
    Route::post('/users/{id}/restore', [UserController::class, 'restoreUser']);
    Route::post('/users/{user}/assign-center', [UserController::class, 'assignCenter']);
    Route::get('/users/{user}/assignments', [UserController::class, 'assignments']);
});

/*
|--------------------------------------------------------------------------
| HOUSEHOLD MANAGEMENT ROUTES
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/households', [HouseholdController::class, 'index']);
    Route::get('/households/analytics-summary', [HouseholdController::class, 'analyticsSummary']);
    Route::get('/households/event-logs', [HouseholdController::class, 'eventLogs']);
    Route::get('/households/search', [HouseholdController::class, 'search']);
    Route::post('/households/sync', [HouseholdController::class, 'sync']);
    Route::get('/households/{id}', [HouseholdController::class, 'show']);
    Route::post('/households', [HouseholdController::class, 'store']);
    Route::patch('/households/{id}', [HouseholdController::class, 'update']);
    Route::delete('/households/{id}', [HouseholdController::class, 'destroy']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/households/{householdId}/members', [HouseholdMemberController::class, 'index']);
    Route::post('/households/{householdId}/members', [HouseholdMemberController::class, 'store']);
    Route::patch('/households/{householdId}/members/{memberId}', [HouseholdMemberController::class, 'update']);
    Route::delete('/households/{householdId}/members/{memberId}', [HouseholdMemberController::class, 'destroy']);
});

/*
|--------------------------------------------------------------------------
| EVACUATION ROUTES
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('evacuations/search-household', [HouseholdController::class, 'search']);
    Route::post('evacuations/{evacuationId}/checkout', [EvacuationController::class, 'checkout']);
    Route::patch(
        'evacuations/{evacuationId}/members/{memberId}/status',
        [EvacuationController::class, 'updateMemberStatus']
    );
    Route::delete('/evacuations/{evacuationId}', [EvacuationController::class, 'deleteRecord']);
    Route::apiResource('evacuations', EvacuationController::class)
        ->only(['index', 'show']);

    Route::middleware('role:super_admin,evac_personnel')->group(function () {
        Route::post('evacuations/process-scan', [EvacuationController::class, 'scan']);
        Route::post('evacuations/verify-manual', [EvacuationController::class, 'verifyManual']);
        Route::post('evacuations/admit', [EvacuationController::class, 'admit']);
    });
});

/*
|--------------------------------------------------------------------------
| EVACUATION CENTER ROUTES
|--------------------------------------------------------------------------
*/
Route::prefix('evacuation-centers')
    ->middleware(['auth:sanctum'])
    ->group(function () {
        Route::get('/', [EvacuationCenterController::class, 'index']);
        Route::get('/{center}', [EvacuationCenterController::class, 'show']);
        Route::get('/{center}/capacity', [EvacuationCenterController::class, 'capacity']);
        Route::get('/{center}/personnel', [EvacuationCenterController::class, 'personnel']);
        Route::get('/{center}/export', [CenterExportController::class, 'exportCenterHouseholds']);

        Route::middleware('role:super_admin,evac_admin')->group(function () {
            Route::post('/', [EvacuationCenterController::class, 'store']);
            Route::put('/{center}', [EvacuationCenterController::class, 'update']);
            Route::patch('/{center}/status', [EvacuationCenterController::class, 'toggleStatus']);
            Route::delete('/{center}', [EvacuationCenterController::class, 'destroy']);
        });
    });
/*
|--------------------------------------------------------------------------
| EVACUATION EVENT ROUTES
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('events', [EvacuationEventController::class, 'index']);
    Route::get('events/history', [EvacuationEventController::class, 'history']);
    Route::get('events/active', [EvacuationEventController::class, 'active']);
    Route::patch('events/{id}/end', [EvacuationEventController::class, 'end']);
    Route::patch('/events/{id}/assign-centers', [EvacuationEventController::class, 'assignCenters']);
    Route::patch('/centers/{centerId}/unassign', [EvacuationEventController::class, 'unassignCenter']);
});

/*
|--------------------------------------------------------------------------
| ACCOMMODATION UNIT ROUTES
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/accommodation-types', [AccommodationUnitController::class, 'types']);
    Route::get('/centers/{centerId}/units', [AccommodationUnitController::class, 'index']);
    Route::post('/centers/{centerId}/units', [AccommodationUnitController::class, 'store']);
    Route::match(['put', 'patch'], '/centers/{centerId}/units/{unitId}', [AccommodationUnitController::class, 'update']);
    Route::patch('/centers/{centerId}/units/{unitId}/status', [AccommodationUnitController::class, 'destroy']);
    Route::delete('/centers/{centerId}/units/{unitId}', [AccommodationUnitController::class, 'destroy']);
});

/* 
|--------------------------------------------------------------------------
| UNIT ALLOCATION ROUTES
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/centers/{centerId}/unassigned', [UnitAllocationController::class, 'unassigned']);
    Route::get('/units/{unitId}/allocations', [UnitAllocationController::class, 'index']);
    Route::post('/units/{unitId}/allocations', [UnitAllocationController::class, 'assign']);
    Route::delete('/units/{unitId}/allocations/{allocationId}', [UnitAllocationController::class, 'unassign']);
});

/*
|--------------------------------------------------------------------------
| RESOURCE REQUEST ROUTES
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/resource-request-types', [ResourceRequestController::class, 'types']);
    Route::get('/resource-requests', [ResourceRequestController::class, 'index']);
    Route::post('/resource-requests', [ResourceRequestController::class, 'store']);
    Route::get('/resource-requests/{id}', [ResourceRequestController::class, 'show']);
    Route::get('/resource-requests/{id}/comments', [ResourceRequestCommentController::class, 'index']);
    Route::post('/resource-requests/{id}/comments', [ResourceRequestCommentController::class, 'store']);
    Route::delete('/resource-requests/{id}/comments/{commentId}', [ResourceRequestCommentController::class, 'destroy']);
    Route::patch('/resource-requests/{id}/status', [ResourceRequestController::class, 'updateStatus']);
    Route::delete('/resource-requests/{id}', [ResourceRequestController::class, 'destroy']);
});

/*
|--------------------------------------------------------------------------
| CENTER ISSUE REPORT ROUTES
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/center-issue-reports', [CenterIssueReportController::class, 'index']);
    Route::post('/center-issue-reports', [CenterIssueReportController::class, 'store']);
    Route::get('/center-issue-reports/{id}', [CenterIssueReportController::class, 'show']);
    Route::get('/center-issue-reports/{id}/comments', [CenterIssueReportCommentController::class, 'index']);
    Route::post('/center-issue-reports/{id}/comments', [CenterIssueReportCommentController::class, 'store']);
    Route::delete('/center-issue-reports/{id}/comments/{commentId}', [CenterIssueReportCommentController::class, 'destroy']);
    Route::patch('/center-issue-reports/{id}', [CenterIssueReportController::class, 'update']);
    Route::patch('/center-issue-reports/{id}/status', [CenterIssueReportController::class, 'updateStatus']);
    Route::delete('/center-issue-reports/{id}', [CenterIssueReportController::class, 'destroy']);
    Route::get('/status-updates', [StatusUpdateController::class, 'index']);
});

/*
|--------------------------------------------------------------------------
| NOTIFICATION ROUTES
|--------------------------------------------------------------------------
*/

Route::prefix('notifications')
    ->middleware(['auth:sanctum', 'role:super_admin,evac_admin'])
    ->group(function () {
        // Preview & send
        Route::get('/preview', [NotificationController::class, 'preview']);
        Route::post('/', [NotificationController::class, 'send']);
        
        // List all & failed alerts
        Route::get('/', [NotificationController::class, 'index']);
        Route::get('/failed', [NotificationController::class, 'failed']);
        
        // Single notification actions
        Route::get('/{notification}', [NotificationController::class, 'show']);
        Route::get('/{notification}/logs', [NotificationController::class, 'logs']);
        Route::post('/{notification}/retry', [NotificationController::class, 'retry']);
        Route::post('/{notification}/acknowledge', [NotificationController::class, 'acknowledge']);
        Route::delete('/{notification}', [NotificationController::class, 'cancel']);
    });

// Android SMS Gateway (sms-gate.app) delivery status webhooks (sms:sent, sms:delivered, sms:failed)
Route::post('/webhooks/sms-gateway', [SmsGatewayWebhookController::class, 'handle']);

Route::prefix('user-notifications')
    ->middleware('auth:sanctum')
    ->group(function () {
        Route::get('/', [UserNotificationController::class, 'index']);
        Route::patch('/{id}/read', [UserNotificationController::class, 'markAsRead']);
        Route::post('/mark-all-read', [UserNotificationController::class, 'markAllAsRead']);
    });

Route::get('/barangays', [AddressController::class, 'barangays']);
Route::get('/barangays/{id}/sitios', [AddressController::class, 'sitios']);
Route::get('/sitios/{id}/puroks', [AddressController::class, 'puroks']);

Route::get('/disaster-types', [DisasterTypeController::class, 'index']);
Route::get('/severity-levels', [SeverityLevelController::class, 'index']);

Route::get('/public/evacuation-centers', [EvacuationCenterController::class, 'publicIndex']);
Route::get('/public/events/active', [EvacuationEventController::class, 'activePublic']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/analytics/dashboard', [AnalyticsController::class, 'dashboard']);
    Route::get('/analytics/events-list', [AnalyticsController::class, 'eventsList']);
    Route::get('/analytics/last-updated', [AnalyticsController::class, 'lastUpdated']);
    Route::get('/analytics/event/{eventId}', [AnalyticsController::class, 'eventAnalytics']);
    Route::get('/analytics/event/{eventId}/center/{centerId}', [AnalyticsController::class, 'centerAnalytics']);

    // Analytics export routes
    Route::get('/analytics/export/options', [AnalyticsExportController::class, 'options']);
    Route::get('/analytics/export/situation-report', [AnalyticsExportController::class, 'situationReport']);
    Route::get('/analytics/export/dromic', [AnalyticsExportController::class, 'dromicMasterList']);
    Route::get('/analytics/export/demographics', [AnalyticsExportController::class, 'demographicSummary']);
    Route::get('/analytics/export/utilization', [AnalyticsExportController::class, 'centerUtilization']);
    Route::get('/analytics/export/vulnerable', [AnalyticsExportController::class, 'vulnerableGroups']);
    Route::get('/analytics/export/resources', [AnalyticsExportController::class, 'resourceRequests']);
    Route::get('/analytics/export/issues', [AnalyticsExportController::class, 'centerIssues']);
    Route::get('/analytics/export/daily-intake', [AnalyticsExportController::class, 'dailyIntake']);
});

use App\Http\Controllers\API\External\ExternalReportController;

Route::prefix('v1/external')->group(function () {
    Route::middleware(['external.api.key', 'throttle:30,1'])->group(function () {
        // Dynamic options for partner report request modals (events, centers, sitios, findings sections)
        Route::get('/reports/options', [ExternalReportController::class, 'options']);
        // Feature 1 (Raw JSON default) & Feature 2 (Official PDF via format=pdf -> signed download_url)
        Route::match(['get', 'post'], '/reports', [ExternalReportController::class, 'generate']);
        Route::match(['get', 'post'], '/reports/generate', [ExternalReportController::class, 'generate']);
    });

    // Expiring signed PDF preview/download route (no X-API-KEY required so browsers/iframes can load it)
    Route::get('/reports/download/{filename}', [ExternalReportController::class, 'download'])
        ->name('external.reports.download')
        ->middleware('signed');
});
