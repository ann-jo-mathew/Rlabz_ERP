<?php

use Illuminate\Support\Facades\Route;
use Modules\Director\Controllers\DirectorController;
use Modules\Director\Controllers\NotificationController;
use Modules\Director\Http\Middleware\DirectorAccessMiddleware;
use Modules\Auth\Middleware\JwtMiddleware;

// Generic, user-scoped notification endpoints used across all authenticated roles.
Route::group(['prefix' => 'notifications', 'middleware' => [JwtMiddleware::class]], function () {
    Route::get('/', [NotificationController::class, 'index']);
    Route::post('/{notification}/read', [NotificationController::class, 'markRead']);
});

// Director-only oversight endpoints (Director + Admin cross-module access, permission-gated).
Route::group(['prefix' => 'director', 'middleware' => [JwtMiddleware::class]], function () {
    Route::get('/overview', [DirectorController::class, 'getOverview'])
        ->middleware(DirectorAccessMiddleware::class . ':view-dashboard');

    Route::get('/projects', [DirectorController::class, 'getProjects'])
        ->middleware(DirectorAccessMiddleware::class . ':view-projects,project.view_global,view-dashboard');

    Route::get('/proposals', [DirectorController::class, 'getProposals'])
        ->middleware(DirectorAccessMiddleware::class . ':view-projects,project.view_global,view-dashboard');

    Route::get('/finance', [DirectorController::class, 'getFinanceSummary'])
        ->middleware(DirectorAccessMiddleware::class . ':view-finance,view-finance-readonly');

    Route::get('/audit-logs', [DirectorController::class, 'getAuditLogs'])
        ->middleware(DirectorAccessMiddleware::class . ':view-audit-notifications,view-dashboard');

    Route::get('/faculties', [DirectorController::class, 'getFaculties'])
        ->middleware(DirectorAccessMiddleware::class . ':view-dashboard,project.assign_faculty,view-projects');

    Route::get('/client-requirements', [DirectorController::class, 'getClientRequirements'])
        ->middleware(DirectorAccessMiddleware::class . ':project.client_requirements.view,project.client_requirements.create');

    Route::get('/students', [DirectorController::class, 'getStudents'])
        ->middleware(DirectorAccessMiddleware::class . ':view-dashboard,view-student,admin.manage_users');

    Route::get('/students/{id}', [DirectorController::class, 'getStudentDetail'])
        ->middleware(DirectorAccessMiddleware::class . ':view-dashboard,view-student,admin.manage_users');
});
