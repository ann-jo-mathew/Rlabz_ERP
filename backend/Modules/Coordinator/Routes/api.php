<?php

use Illuminate\Support\Facades\Route;
use Modules\Coordinator\Http\Controllers\CoordinatorController;
use Modules\Coordinator\Http\Middleware\CoordinatorAccessMiddleware;

Route::group(['prefix' => 'coordinator', 'middleware' => ['auth.jwt']], function () {
    // Read endpoints
    Route::get('/projects', [CoordinatorController::class, 'index'])
        ->middleware(CoordinatorAccessMiddleware::class . ':view-coordinator,view-certificates,project.view_global,view-projects');
    Route::get('/projects/{project}', [CoordinatorController::class, 'show'])
        ->middleware(CoordinatorAccessMiddleware::class . ':view-coordinator,view-certificates,project.view_global,view-projects');
    Route::get('/students/eligible', [CoordinatorController::class, 'eligibleStudents'])
        ->middleware(CoordinatorAccessMiddleware::class . ':view-coordinator,view-student');
    Route::get('/students/{studentId}/current-projects', [CoordinatorController::class, 'studentCurrentProjects'])
        ->middleware(CoordinatorAccessMiddleware::class . ':view-coordinator,view-student');
    Route::get('/projects/{project}/requirements', [CoordinatorController::class, 'requirements'])
        ->middleware(CoordinatorAccessMiddleware::class . ':view-coordinator,project.client_requirements.view');
    Route::get('/projects/{project}/requirement-changes', [CoordinatorController::class, 'requirementChanges'])
        ->middleware(CoordinatorAccessMiddleware::class . ':view-coordinator,project.client_requirements.view');
    Route::get('/students', [CoordinatorController::class, 'students'])
        ->middleware(CoordinatorAccessMiddleware::class . ':view-coordinator,view-student');
    Route::get('/faculty', [CoordinatorController::class, 'faculty'])
        ->middleware(CoordinatorAccessMiddleware::class . ':view-coordinator');
    Route::get('/meetings', [CoordinatorController::class, 'meetings'])
        ->middleware(CoordinatorAccessMiddleware::class . ':view-coordinator,view-communication');
    Route::get('/reports', [CoordinatorController::class, 'reports'])
        ->middleware(CoordinatorAccessMiddleware::class . ':view-coordinator');
    Route::get('/reports/{id}/download', [CoordinatorController::class, 'downloadReportFile'])
        ->middleware(CoordinatorAccessMiddleware::class . ':view-coordinator');
    Route::get('/notifications', [CoordinatorController::class, 'getNotifications'])
        ->middleware(CoordinatorAccessMiddleware::class . ':view-coordinator');
    Route::get('/profile', [CoordinatorController::class, 'getProfile'])
        ->middleware(CoordinatorAccessMiddleware::class . ':view-coordinator');

    // Write endpoints (strictly require write/management permissions; view-only permissions never suffice)
    Route::post('/projects', [CoordinatorController::class, 'store'])
        ->middleware(CoordinatorAccessMiddleware::class . ':project.create,view-coordinator');
    Route::post('/projects/{project}/start', [CoordinatorController::class, 'start'])
        ->middleware(CoordinatorAccessMiddleware::class . ':project.create,view-coordinator');
    Route::post('/projects/{project}/close', [CoordinatorController::class, 'close'])
        ->middleware(CoordinatorAccessMiddleware::class . ':project.close,view-coordinator');
    Route::post('/projects/{project}/students', [CoordinatorController::class, 'assignStudent'])
        ->middleware(CoordinatorAccessMiddleware::class . ':project.assign_students,view-coordinator');
    Route::delete('/projects/{project}/students/{studentId}', [CoordinatorController::class, 'removeStudent'])
        ->middleware(CoordinatorAccessMiddleware::class . ':project.assign_students,view-coordinator');

    // Module/task creation, editing, and student-to-module assignment are a Faculty
    // responsibility (see Modules\Faculty\Http\Controllers\FacultyController) — the
    // Coordinator module intentionally has no write endpoints for modules or tasks.
    // Read-only module/task data remains available via GET /projects/{project}
    // (project.modules.tasks, eager-loaded in show()).

    // Faculty assignment is a Director responsibility (see Modules\Dashboard) — the
    // Coordinator module intentionally has no faculty assignment/removal endpoint.
    // Read-only faculty listing (GET /faculty) remains, for display purposes only.

    Route::post('/projects/{project}/requirements', [CoordinatorController::class, 'storeRequirement'])
        ->middleware(CoordinatorAccessMiddleware::class . ':project.client_requirements.create,view-coordinator');
    Route::post('/projects/{project}/requirement-changes', [CoordinatorController::class, 'storeRequirementChange'])
        ->middleware(CoordinatorAccessMiddleware::class . ':project.client_requirements.create,view-coordinator');
    Route::post('/students', [CoordinatorController::class, 'storeStudent'])
        ->middleware(CoordinatorAccessMiddleware::class . ':view-coordinator,admin.manage_users');
    Route::post('/meetings', [CoordinatorController::class, 'storeMeeting'])
        ->middleware(CoordinatorAccessMiddleware::class . ':view-coordinator');
    Route::post('/meetings/{id}/status', [CoordinatorController::class, 'updateMeetingStatus'])
        ->middleware(CoordinatorAccessMiddleware::class . ':view-coordinator');
    Route::post('/reports/{id}/review', [CoordinatorController::class, 'reviewReport'])
        ->middleware(CoordinatorAccessMiddleware::class . ':view-coordinator');
    Route::post('/reports/weekly/generate', [CoordinatorController::class, 'generateWeeklyReport'])
        ->middleware(CoordinatorAccessMiddleware::class . ':view-coordinator');
    Route::post('/notifications/{id}/read', [CoordinatorController::class, 'markNotificationRead'])
        ->middleware(CoordinatorAccessMiddleware::class . ':view-coordinator');
    Route::post('/notifications/mark-all-read', [CoordinatorController::class, 'markAllNotificationsRead'])
        ->middleware(CoordinatorAccessMiddleware::class . ':view-coordinator');
    Route::put('/profile', [CoordinatorController::class, 'updateProfile'])
        ->middleware(CoordinatorAccessMiddleware::class . ':view-coordinator');
    Route::post('/profile', [CoordinatorController::class, 'updateProfile'])
        ->middleware(CoordinatorAccessMiddleware::class . ':view-coordinator');
    Route::post('/change-password', [CoordinatorController::class, 'changePassword'])
        ->middleware(CoordinatorAccessMiddleware::class . ':view-coordinator');
});

