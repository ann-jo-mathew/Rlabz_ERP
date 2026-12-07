<?php

use Illuminate\Support\Facades\Route;
use Modules\Project\Controllers\ProjectController;
use Modules\Project\Controllers\ProjectAssignmentController;
use Modules\Project\Controllers\ClientRequirementController;
use Modules\Project\Controllers\ProjectTaskController;
use Modules\Auth\Middleware\JwtMiddleware;

Route::group(['prefix' => 'projects', 'middleware' => [JwtMiddleware::class]], function () {
    Route::get('/', [ProjectController::class, 'index']);
    Route::post('/', [ProjectController::class, 'store']);
    Route::get('/faculties', [ProjectController::class, 'getFaculties']);
    Route::get('/students/eligible', [ProjectAssignmentController::class, 'eligibleStudents']);
    Route::get('/students/{studentId}/current-projects', [ProjectAssignmentController::class, 'studentCurrentProjects']);
    Route::get('/{id}', [ProjectController::class, 'show']);
    Route::post('/{id}/proposal-status', [ProjectController::class, 'updateProposalStatus']);
    Route::post('/{id}/start', [ProjectController::class, 'startProject']);
    Route::get('/{id}/github', [ProjectController::class, 'getGithubRepo']);
    Route::post('/{id}/github/verify', [ProjectController::class, 'verifyGithubRepo']);
    Route::get('/{id}/work-logs', [ProjectController::class, 'getWorkLogs']);
    Route::get('/{id}/requirement-changes', [ProjectController::class, 'getRequirementChanges']);
    Route::post('/{id}/requirement-changes', [ProjectController::class, 'storeRequirementChange']);
    Route::post('/{id}/close', [ProjectController::class, 'close']);

    Route::post('/{id}/faculty', [ProjectAssignmentController::class, 'assignFaculty']);
    Route::post('/{id}/students', [ProjectAssignmentController::class, 'assignStudent']);
    Route::delete('/{id}/students/{studentId}', [ProjectAssignmentController::class, 'removeStudent']);

    Route::get('/{id}/requirements', [ClientRequirementController::class, 'index']);
    Route::post('/{id}/requirements', [ClientRequirementController::class, 'store']);
    Route::put('/requirements/{id}', [ClientRequirementController::class, 'update']);

    Route::post('/{id}/modules', [ProjectTaskController::class, 'storeModule']);
    Route::patch('/modules/{id}/status', [ProjectTaskController::class, 'updateModuleStatus']);
    Route::post('/modules/{id}/tasks', [ProjectTaskController::class, 'storeTask']);
    Route::patch('/tasks/{id}/status', [ProjectTaskController::class, 'updateTaskStatus']);
});
