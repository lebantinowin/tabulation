<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\CriteriaController;
use App\Http\Controllers\ContestantController;
use App\Http\Controllers\ScoreController;
use App\Http\Controllers\ScoreImportController;
use App\Http\Controllers\SuperadminPasswordController;
use App\Http\Controllers\TabulationController;
use App\Http\Controllers\JudgeController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\BulkDeleteController;

// Landing Page
Route::get('/landing', function () {
    return view('landing');
})->name('landing');

// Public Contestant View
Route::get('/contestants', [ContestantController::class, 'publicIndex'])->name('contestants.public');

// Authentication - Judge Login (root URL is now the judge portal)
Route::get('/', [AuthController::class, 'showJudgeLoginForm'])->name('login');
Route::post('/', [AuthController::class, 'handleLogin']);
Route::post('/login/verify-code', [AuthController::class, 'verifyCode'])->name('login.verifyCode');
Route::post('/login', [AuthController::class, 'handleLogin']);
// Alias so old /login links still work
Route::get('/login', [AuthController::class, 'showJudgeLoginForm'])->name('login.page');

// Admin Login (admin role only)
Route::get('/admin', [AuthController::class, 'showAdminLoginForm'])->name('admin.login');
Route::post('/admin', [AuthController::class, 'handleAdminLogin'])->name('admin.login.post');
Route::post('/admin/verify-email', [AuthController::class, 'verifyAdminEmail'])->name('admin.verifyEmail');

// Superadmin Login (superadmin role only)
Route::get('/superadmin', [AuthController::class, 'showSuperadminLoginForm'])->name('superadmin.login');
Route::post('/superadmin', [AuthController::class, 'handleSuperadminLogin'])->name('superadmin.login.post');

// Logout (shared)
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Agreement (Judge only)
Route::middleware(['auth', 'role:judge'])->group(function () {
    Route::get('/agreement', [AuthController::class, 'agreement'])->name('agreement');
    Route::post('/agreement/accept', [AuthController::class, 'acceptAgreement'])->name('agreement.accept');
});

// Admin Dashboard
Route::middleware(['auth', 'role:admin'])->group(function () {
    Route::get('/admin/dashboard', [App\Http\Controllers\AdminController::class, 'dashboard'])->name('admin.dashboard');

    // Event Management
    Route::post('/events/{event}/archive', [App\Http\Controllers\EventController::class, 'archive'])->name('events.archive');
    Route::post('/events/{event}/unarchive', [App\Http\Controllers\EventController::class, 'unarchive'])->name('events.unarchive');
    Route::post('/events/{event}/reset-scores', [App\Http\Controllers\EventController::class, 'resetScores'])->name('events.resetScores');
    Route::post('/events/{event}/set-performing', [App\Http\Controllers\EventController::class, 'setPerforming'])->name('events.setPerforming');
    Route::get('/events/{event}/part2', [App\Http\Controllers\EventController::class, 'createPart2Form'])->name('events.part2');
    Route::post('/events/{event}/part2', [App\Http\Controllers\EventController::class, 'storePart2'])->name('events.storePart2');
    Route::resource('events', EventController::class);

    // Criteria routes
    Route::resource('criteria', CriteriaController::class)->parameters(['criteria' => 'criteria']);

    // Trash / Recycle Bin routes
    Route::get('/trash', [App\Http\Controllers\TrashController::class, 'index'])->name('trash.index');
    Route::post('/trash/event/{id}/restore', [App\Http\Controllers\TrashController::class, 'restoreEvent'])->name('trash.restore.event');
    Route::delete('/trash/event/{id}/force', [App\Http\Controllers\TrashController::class, 'forceDeleteEvent'])->name('trash.force-delete.event');
    
    Route::post('/trash/contestant/{id}/restore', [App\Http\Controllers\TrashController::class, 'restoreContestant'])->name('trash.restore.contestant');
    Route::delete('/trash/contestant/{id}/force', [App\Http\Controllers\TrashController::class, 'forceDeleteContestant'])->name('trash.force-delete.contestant');
    
    Route::post('/trash/judge/{id}/restore', [App\Http\Controllers\TrashController::class, 'restoreJudge'])->name('trash.restore.judge');
    Route::delete('/trash/judge/{id}/force', [App\Http\Controllers\TrashController::class, 'forceDeleteJudge'])->name('trash.force-delete.judge');
    
    Route::post('/trash/score/{id}/restore', [App\Http\Controllers\TrashController::class, 'restoreScore'])->name('trash.restore.score');
    Route::delete('/trash/score/{id}/force', [App\Http\Controllers\TrashController::class, 'forceDeleteScore'])->name('trash.force-delete.score');

    // System configurations / Participants
    Route::resource('contestants', ContestantController::class);

    // Judges Management
    Route::resource('judges', JudgeController::class);
    
    Route::get('/judges/{judge}/export-pdf', [JudgeController::class, 'exportPdf'])->name('judges.exportPdf');
    
    // Toggle Judge Active Status
    Route::post('/judges/{judge}/toggle-active', [JudgeController::class, 'toggleActive'])->name('judges.toggleActive');

    // Assign Judges to Event
    Route::get('/events/{event}/assign-judges', [EventController::class, 'assignJudges'])->name('events.assignJudges');
    Route::post('/events/{event}/assign-judges', [EventController::class, 'storeAssignedJudges'])->name('events.storeAssignedJudges');

    // Tabulation Control (override, lock, unlock, message)
    Route::post('/tabulation/override', [TabulationController::class, 'override'])->name('tabulation.override');
    Route::post('/tabulation/lock', [TabulationController::class, 'lock'])->name('tabulation.lock');
    Route::post('/tabulation/unlock', [TabulationController::class, 'unlock'])->name('tabulation.unlock');
    Route::post('/tabulation/message', [TabulationController::class, 'message'])->name('tabulation.message');

    // Export / Print
    Route::get('/tabulation/export', [TabulationController::class, 'export'])->name('tabulation.export');
    Route::get('/tabulation/export-category/{criteriaId}', [TabulationController::class, 'exportCategory'])->name('tabulation.export-category');
    Route::get('/tabulation/results', [TabulationController::class, 'results'])->name('tabulation.results');
    Route::get('/tabulation/print', [TabulationController::class, 'print'])->name('tabulation.print');
    Route::get('/tabulation/print-category/{criteriaId}', [TabulationController::class, 'printCategory'])->name('tabulation.print-category');
    Route::get('/tabulation/print-judge/{eventId}/{judgeId}', [TabulationController::class, 'printJudge'])->name('tabulation.print-judge');

    // Documents
    Route::get('/documents', [App\Http\Controllers\DocumentsController::class, 'index'])->name('documents.index');

    // Audit Logs
    Route::get('/audit-logs', [App\Http\Controllers\AuditLogController::class, 'index'])->name('auditLogs.index');
});

// Superadmin Management (superadmin only)
Route::middleware(['auth', 'role:superadmin'])->group(function () {
    Route::view('/superadmin/site-admin', 'admin.site-admin')->name('superadmin.site-admin');
    Route::put('/superadmin/password', SuperadminPasswordController::class)
        ->middleware('throttle:superadmin-password')
        ->name('superadmin.password.update');

    Route::prefix('events/{event}/score-import')->name('score-import.')->group(function () {
        Route::get('/print/{judge?}', [ScoreImportController::class, 'print'])->name('print');
        Route::get('/{judge}', [ScoreImportController::class, 'show'])->name('show');
        Route::post('/{judge}', [ScoreImportController::class, 'store'])->name('store');
    });

    Route::delete('/bulk/{resource}', BulkDeleteController::class)
        ->whereIn('resource', ['events', 'judges', 'contestants', 'criteria', 'system-admins'])
        ->name('bulk.destroy');
    Route::post('/trash/bulk/{resource}/restore', [App\Http\Controllers\TrashController::class, 'bulkRestore'])
        ->whereIn('resource', ['events', 'judges', 'contestants', 'scores'])
        ->name('trash.bulk-restore');
    Route::delete('/trash/bulk/{resource}', BulkDeleteController::class)
        ->whereIn('resource', ['events', 'judges', 'contestants', 'scores'])
        ->name('trash.bulk-destroy');

    Route::resource('system-admins', App\Http\Controllers\SystemAdminController::class)
        ->except(['edit', 'update'])
        ->parameters(['system-admins' => 'id']);
    Route::post('/system-admins/{id}/toggle-active', [App\Http\Controllers\SystemAdminController::class, 'toggleActive'])->name('system-admins.toggleActive');
    Route::post('/system-admins/reports/{id}/read', [App\Http\Controllers\SystemAdminController::class, 'markReportRead'])->name('system-admins.reports.read');
    
    // Assistance Requests
    Route::get('/superadmin/assistance-requests', [App\Http\Controllers\AssistanceRequestController::class, 'index'])->name('superadmin.assistance-requests.index');
    Route::post('/superadmin/assistance-requests/{id}/resolve', [App\Http\Controllers\AssistanceRequestController::class, 'resolve'])->name('superadmin.assistance-requests.resolve');
    Route::get('/superadmin/assistance-requests/active', [App\Http\Controllers\AssistanceRequestController::class, 'active'])->name('superadmin.assistance-requests.active');
});

// Admin Reports (admin role only)
Route::middleware(['auth', 'role:admin'])->group(function () {
    Route::get('/admin/reports', [App\Http\Controllers\AdminReportController::class, 'index'])->name('admin.reports.index');
    Route::get('/admin/reports/create', [App\Http\Controllers\AdminReportController::class, 'create'])->name('admin.reports.create');
    Route::post('/admin/reports', [App\Http\Controllers\AdminReportController::class, 'store'])->name('admin.reports.store');
});

// Admin first-login password setup (Unauthenticated)
Route::get('/admin/setup', [App\Http\Controllers\SystemAdminController::class, 'showSetup'])->name('admin.setup');
Route::post('/admin/setup', [App\Http\Controllers\SystemAdminController::class, 'completeSetup'])->name('admin.setup.complete');

// Public Results Routes (accessible to all)
Route::get('/results', [TabulationController::class, 'publicIndex'])->name('results.index');
Route::get('/results/{event}', [TabulationController::class, 'publicResults'])->name('results.show');

// Judge Dashboard
Route::middleware(['auth', 'role:judge'])->group(function () {
    Route::get('/judge/dashboard', [JudgeController::class, 'dashboard'])->name('judge.dashboard');
    Route::get('/judge/current-performing', [JudgeController::class, 'currentPerforming'])->name('judge.currentPerforming');

    // Scoring
    Route::post('/scores/finalize', [ScoreController::class, 'finalize'])->name('scores.finalize');
    Route::delete('/scores/bulk', BulkDeleteController::class)->name('scores.bulk-destroy');
    Route::resource('scores', ScoreController::class);

    // Profile Management
    Route::get('/judge/profile', [AuthController::class, 'profile'])->name('judge.profile');
    Route::post('/judge/profile/update', [AuthController::class, 'updateProfile'])->name('judge.profile.update');
    
    // Assistance request (Judge)
    Route::post('/assistance-requests', [App\Http\Controllers\AssistanceRequestController::class, 'store'])->name('assistance-requests.store');

    // Judge Feedback
    Route::post('/judge/feedback', [App\Http\Controllers\JudgeFeedbackController::class, 'store'])->name('judge.feedback.store');
});
