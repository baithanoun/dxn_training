<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\ContentTreeController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\LevelController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\PublishController;
use App\Http\Controllers\Admin\ReorderController;
use App\Http\Controllers\Admin\RoundsController;
use App\Http\Controllers\Admin\SectionController;
use App\Http\Controllers\Admin\SectionTransferController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SkillController;
use App\Http\Controllers\Admin\TeamController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AppConfigController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Mobile\CompletionController;
use App\Http\Controllers\Mobile\EventController;
use App\Http\Controllers\Mobile\LeaderMemberController;
use App\Http\Controllers\Mobile\LeaderTeamController;
use App\Http\Controllers\Mobile\ProgressController;
use App\Http\Controllers\Mobile\ReviewController;
use App\Http\Controllers\Mobile\TeamConversationController;
use App\Http\Controllers\Mobile\TeamMeetingController;
use App\Http\Controllers\Mobile\TeamMessageController;
use App\Http\Controllers\Mobile\TreeController;
use App\Http\Controllers\Super\TenantController;
use App\Http\Controllers\Super\UserController as SuperUserController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/register', [AuthController::class, 'register'])->middleware(['throttle:5,1', 'tenant', 'maintenance']);
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

// Public, throttled, and deliberately outside the maintenance middleware so the app can render its locked state.
Route::get('/app/config', [AppConfigController::class, 'index'])->middleware(['throttle:60,1', 'tenant']);

Route::middleware('auth:sanctum')->group(function () {
    // /me and /logout intentionally skip tenant scoping (plan decision 5):
    // Sanctum resolves the user before the tenant middleware can run.
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);

    Route::middleware('tenant')->group(function () {
        Route::post('/auth/change-password', [AuthController::class, 'changePassword'])->middleware('throttle:5,1');
        Route::delete('/account', [AccountController::class, 'destroy'])->middleware('throttle:3,1');

        // Mobile endpoints stay reachable for login/logout/me and all /admin routes during maintenance.
        Route::middleware('maintenance')->group(function () {
            Route::get('/sections/tree', TreeController::class);
            Route::get('/users/{userId}/progress', [ProgressController::class, 'progress']);
            Route::get('/users/{userId}/sections-progress', [ProgressController::class, 'sectionsProgress']);
            Route::get('/users/{userId}/profile', [ProgressController::class, 'profile']);
            Route::post('/levels/{levelId}/complete', CompletionController::class)->middleware('throttle:completion');
            Route::get('/review/due', [ReviewController::class, 'due']);
            Route::post('/review/answers', [ReviewController::class, 'answer'])->middleware('throttle:60,1');
            Route::get('/leader/team', LeaderTeamController::class);
            Route::put('/leader/members/{id}', [LeaderMemberController::class, 'update']);
            Route::post('/leader/members/{id}/password', [LeaderMemberController::class, 'password'])->middleware('throttle:10,1');
            Route::post('/events', EventController::class)->middleware('throttle:60,1');

            // Team chat: members and their leader can converse.
            Route::get('/team/conversations', [TeamConversationController::class, 'index']);
            Route::post('/team/conversations', [TeamConversationController::class, 'store']);
            Route::get('/team/conversations/{conversation}/messages', [TeamMessageController::class, 'index']);
            Route::post('/team/conversations/{conversation}/messages', [TeamMessageController::class, 'store'])->middleware('throttle:30,1');
            Route::post('/team/conversations/{conversation}/read', [TeamConversationController::class, 'markRead']);

            // Team meetings (Google Meet): leader manages, members view and join.
            Route::get('/team/meetings', [TeamMeetingController::class, 'index']);
            Route::post('/team/meetings', [TeamMeetingController::class, 'store']);
            Route::put('/team/meetings/{id}', [TeamMeetingController::class, 'update']);
            Route::delete('/team/meetings/{id}', [TeamMeetingController::class, 'destroy']);
            Route::post('/team/meetings/{id}/recording', [TeamMeetingController::class, 'uploadRecording']);
        });
    });
});

Route::middleware(['auth:sanctum', 'tenant', 'role:admin', 'audit'])->prefix('admin')->group(function () {
    Route::get('audit-logs', [AuditLogController::class, 'index']);
    Route::get('users/export', [UserController::class, 'export']);
    Route::post('users/{id}/reset-password', [UserController::class, 'resetPassword'])->middleware('throttle:10,1');
    Route::apiResource('users', UserController::class)->only(['index', 'show', 'store', 'update']);
    Route::get('teams', [TeamController::class, 'index']);
    Route::get('teams/{leaderId}', [TeamController::class, 'show']);
    Route::get('settings', [SettingsController::class, 'index']);
    Route::put('settings', [SettingsController::class, 'update']);
    Route::get('dashboard/overview', [DashboardController::class, 'overview']);
    Route::get('analytics/export', [DashboardController::class, 'analyticsExport']);
    Route::get('analytics', [DashboardController::class, 'analytics']);
    Route::get('certificates', [DashboardController::class, 'certificates']);
    Route::get('content/tree', ContentTreeController::class);
    Route::apiResource('sections', SectionController::class)->only(['store', 'update', 'destroy']);
    Route::post('sections/{id}/publish', [PublishController::class, 'section']);
    Route::get('sections/{id}/export', [SectionTransferController::class, 'export']);
    Route::post('sections/import', [SectionTransferController::class, 'import'])->middleware('throttle:10,1');
    Route::get('templates', [SectionTransferController::class, 'templates']);
    Route::post('templates/{id}/use', [SectionTransferController::class, 'useTemplate'])->middleware('throttle:10,1');
    Route::post('skills/{id}/duplicate', [SkillController::class, 'duplicate']);
    Route::post('skills/{id}/publish', [PublishController::class, 'skill']);
    Route::apiResource('skills', SkillController::class)->only(['store', 'update', 'destroy']);
    Route::apiResource('levels', LevelController::class)->only(['show', 'store', 'update', 'destroy']);
    Route::put('levels/{id}/cards', [LevelController::class, 'saveCards']);
    Route::post('levels/{id}/duplicate', [LevelController::class, 'duplicate']);
    Route::put('levels/{id}/rounds', RoundsController::class);
    Route::post('reorder', ReorderController::class);
    Route::post('media', [MediaController::class, 'store']);
    Route::delete('media/{id}', [MediaController::class, 'destroy']);
});

// Platform super admin: tenant management only, deliberately without the
// tenant middleware (super_admin belongs to no tenant).
Route::middleware(['auth:sanctum', 'role:super_admin'])->prefix('super')->group(function () {
    Route::apiResource('tenants', TenantController::class)->only(['index', 'store', 'update']);
    Route::get('tenants/{id}/admins', [TenantController::class, 'indexAdmins']);
    Route::post('tenants/{id}/admins', [TenantController::class, 'storeAdmin']);
    Route::get('users', [SuperUserController::class, 'index']);
    Route::get('users/{id}', [SuperUserController::class, 'show']);
    Route::put('users/{id}', [SuperUserController::class, 'update']);
    Route::post('users/{id}/reset-password', [SuperUserController::class, 'resetPassword'])->middleware('throttle:10,1');
    // Same uploader as the admin group (no card attached): used for tenant logos.
    Route::post('media', [MediaController::class, 'store']);
});
