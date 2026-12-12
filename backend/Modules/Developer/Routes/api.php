<?php

use Illuminate\Support\Facades\Route;
use Modules\Developer\Controllers\DeveloperController;
use Modules\Developer\Http\Middleware\DeveloperAccessMiddleware;
use Modules\Auth\Middleware\JwtMiddleware;

Route::group(['prefix' => 'developer', 'middleware' => [JwtMiddleware::class]], function () {
    // Read endpoints
    Route::get('/overview', [DeveloperController::class, 'getOverview'])
        ->middleware(DeveloperAccessMiddleware::class . ':view-dashboard');
    Route::get('/projects', [DeveloperController::class, 'getProjects'])
        ->middleware(DeveloperAccessMiddleware::class . ':view-projects,project.view_global,view-dashboard');
    Route::get('/proposals', [DeveloperController::class, 'getProposals'])
        ->middleware(DeveloperAccessMiddleware::class . ':view-projects,project.view_global,view-dashboard');
    Route::get('/finance', [DeveloperController::class, 'getFinanceSummary'])
        ->middleware(DeveloperAccessMiddleware::class . ':view-finance,view-finance-readonly');
    Route::get('/audit-logs', [DeveloperController::class, 'getAuditLogs'])
        ->middleware(DeveloperAccessMiddleware::class . ':view-audit-notifications,view-dashboard');
    Route::get('/faculties', [DeveloperController::class, 'getFaculties'])
        ->middleware(DeveloperAccessMiddleware::class . ':view-dashboard,project.assign_faculty,view-projects');
    Route::get('/client-requirements', [DeveloperController::class, 'getClientRequirements'])
        ->middleware(DeveloperAccessMiddleware::class . ':project.client_requirements.view,project.client_requirements.create');
    Route::get('/students', [DeveloperController::class, 'getStudents'])
        ->middleware(DeveloperAccessMiddleware::class . ':view-dashboard,admin.manage_users');
    Route::get('/students/{id}', [DeveloperController::class, 'getStudentDetail'])
        ->middleware(DeveloperAccessMiddleware::class . ':view-dashboard,admin.manage_users');

    // Write endpoints (view-only permissions such as view-dashboard / view-projects / view-finance-readonly never suffice)
    Route::post('/proposals/{proposalId}/status', [DeveloperController::class, 'updateProposalStatus'])
        ->middleware(DeveloperAccessMiddleware::class . ':project.create');
    Route::post('/projects/{projectId}/start', [DeveloperController::class, 'startProject'])
        ->middleware(DeveloperAccessMiddleware::class . ':project.create');
    Route::post('/projects/{projectId}/assign-faculty', [DeveloperController::class, 'assignFaculty'])
        ->middleware(DeveloperAccessMiddleware::class . ':project.assign_faculty');
});
