<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CalendarController;
use App\Http\Controllers\Api\CampusController;
use App\Http\Controllers\Api\DesignSystemController;
use App\Http\Controllers\Api\DivisionController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\MemberController;
use App\Http\Controllers\Api\OrmawaController;
use App\Http\Controllers\Api\ReferenceController;
use App\Http\Controllers\Api\ReportExportController;
use App\Http\Controllers\Api\RiskController;
use App\Http\Controllers\Api\SettingController;
use App\Http\Controllers\Api\TaskChecklistController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\TaskUploadController;
use App\Http\Controllers\Api\WhatsappWebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| BantuKoor REST API Routes
|--------------------------------------------------------------------------
*/

// Public Authentication Endpoints
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

// Workspace Jobdesk Landing Page (Public Read-Only)
Route::get('/jobdesk/{scopeSlug}/{picSlug}/{taskNumber}', [TaskController::class, 'showBySlug']);

// Authenticated Routes (Laravel Sanctum)
Route::middleware('auth:sanctum')->group(function () {

    // Jobdesk Workspace Mutations (Membutuhkan Login & Verifikasi Kepemilikan)
    Route::post('/jobdesk/{id}/submit-result', [TaskController::class, 'submitResult']);
    Route::post('/jobdesk/{taskId}/uploads', [TaskUploadController::class, 'store']);
    Route::match(['put', 'patch'], '/jobdesk/{taskId}/uploads/{id}', [TaskUploadController::class, 'update']);
    Route::delete('/jobdesk/{taskId}/uploads/{id}', [TaskUploadController::class, 'destroy']);
    
    // Auth Session & Profile
    Route::prefix('auth')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::match(['put', 'patch'], '/profile', [AuthController::class, 'updateProfile']);
        Route::match(['put', 'patch'], '/password', [AuthController::class, 'updatePassword']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });

    // Campuses
    Route::get('/campuses', [CampusController::class, 'index']);
    Route::get('/campuses/{id}', [CampusController::class, 'show']);

    // Ormawas
    Route::get('/ormawas', [OrmawaController::class, 'index']);
    Route::get('/ormawas/{id}', [OrmawaController::class, 'show']);
    Route::match(['put', 'patch'], '/ormawas/{id}', [OrmawaController::class, 'update']);

    // Members & RBAC Management
    Route::get('/members', [MemberController::class, 'index']);
    Route::post('/members/quick', [EventController::class, 'quickMember']);
    Route::post('/members', [MemberController::class, 'store']);
    Route::get('/members/{id}', [MemberController::class, 'show']);
    Route::match(['put', 'patch'], '/members/{id}', [MemberController::class, 'update']);
    Route::patch('/members/{id}/toggle-active', [MemberController::class, 'toggleActive']);
    Route::delete('/members/{id}', [MemberController::class, 'destroy']);

    // Divisions
    Route::get('/divisions', [DivisionController::class, 'index']);
    Route::post('/divisions', [DivisionController::class, 'store']);
    Route::get('/divisions/{id}', [DivisionController::class, 'show']);
    Route::match(['put', 'patch'], '/divisions/{id}', [DivisionController::class, 'update']);
    Route::get('/divisions/{id}/members', [DivisionController::class, 'members']);

    // Events
    Route::get('/events', [EventController::class, 'index']);
    Route::post('/events/quick-member', [EventController::class, 'quickMember']);
    Route::post('/events', [EventController::class, 'store']);
    Route::get('/events/{id}', [EventController::class, 'show']);
    Route::match(['put', 'patch'], '/events/{id}', [EventController::class, 'update']);
    Route::delete('/events/{id}', [EventController::class, 'destroy']);

    // Design Systems (Polymorphic Event / Division)
    Route::post('/design-systems', [DesignSystemController::class, 'store']);

    // Tasks Core Management, Interactive Calendar, Risk Engine & Export
    Route::get('/calendar', [CalendarController::class, 'index']);
    Route::get('/risk-summary', [RiskController::class, 'index']);
    Route::get('/reports/export', [ReportExportController::class, 'export']);
    Route::get('/tasks', [TaskController::class, 'index']);
    Route::post('/tasks/ai-transcribe', [TaskController::class, 'aiTranscribe']);
    Route::post('/tasks/ai-parse', [TaskController::class, 'aiParse']);
    Route::post('/tasks/bulk', [TaskController::class, 'bulkStore']);
    Route::post('/tasks', [TaskController::class, 'store']);
    Route::get('/tasks/{id}', [TaskController::class, 'show']);
    Route::match(['put', 'patch'], '/tasks/{id}', [TaskController::class, 'update']);
    Route::patch('/tasks/{id}/toggle-archive', [TaskController::class, 'toggleArchive']);
    Route::patch('/tasks/{id}/status', [TaskController::class, 'updateStatus']);
    Route::post('/tasks/{id}/submit-result', [TaskController::class, 'submitResult']);
    Route::post('/tasks/{id}/review', [TaskController::class, 'review']);
    Route::delete('/tasks/{id}', [TaskController::class, 'destroy']);

    // Task Checklists
    Route::post('/tasks/{taskId}/checklists', [TaskChecklistController::class, 'store']);
    Route::patch('/tasks/checklists/{id}', [TaskChecklistController::class, 'update']);
    Route::patch('/checklists/{id}/toggle', [TaskChecklistController::class, 'update']);
    Route::delete('/tasks/checklists/{id}', [TaskChecklistController::class, 'destroy']);
    Route::delete('/checklists/{id}', [TaskChecklistController::class, 'destroy']);

    // Task Uploads / Work History
    Route::post('/tasks/{taskId}/uploads', [TaskUploadController::class, 'store']);
    Route::match(['put', 'patch'], '/tasks/{taskId}/uploads/{id}', [TaskUploadController::class, 'update']);
    Route::match(['put', 'patch'], '/tasks/uploads/{id}', [TaskUploadController::class, 'update']);
    Route::delete('/tasks/{taskId}/uploads/{id}', [TaskUploadController::class, 'destroy']);
    Route::delete('/tasks/uploads/{id}', [TaskUploadController::class, 'destroy']);

    // Bank Referensi Desain
    Route::get('/references/recommend', [ReferenceController::class, 'recommend']);
    Route::apiResource('/references', ReferenceController::class);

    // Pengaturan WhatsApp Gateway & Reminder Engine
    Route::get('/settings/whatsapp', [SettingController::class, 'getWhatsappSettings']);
    Route::post('/settings/whatsapp', [SettingController::class, 'updateWhatsappSettings']);
    Route::get('/settings/whatsapp/groups', [SettingController::class, 'fetchWhatsappGroups']);
    Route::post('/settings/whatsapp/test-send', [SettingController::class, 'testSend']);
    Route::post('/settings/whatsapp/test-send-file', [SettingController::class, 'testSendFile']);
    Route::post('/settings/whatsapp/run-reminders', [SettingController::class, 'runReminders']);
    Route::post('/settings/whatsapp/simulate-bot', [SettingController::class, 'simulateWhatsappBot']);
    Route::post('/settings/ai/test-provider', [SettingController::class, 'testAiProvider']);
    Route::post('/settings/ai/check-all', [SettingController::class, 'checkAllAiProviders']);
    Route::delete('/settings/ai/key', [SettingController::class, 'deleteAiProviderKey']);
    Route::get('/whatsapp-logs', [SettingController::class, 'logs']);
});

// Public Webhook 2-Arah Green-API WhatsApp Bot (dengan rate-limit)
Route::post('/webhooks/whatsapp/green-api', [WhatsappWebhookController::class, 'handleGreenApi'])
    ->middleware('throttle:120,1');

// External Protected HTTP Cron Endpoint (pemicu reminder engine dari cron-job.org / cPanel)
Route::match(['get', 'post'], '/cron/reminders', [SettingController::class, 'handleHttpCron']);
