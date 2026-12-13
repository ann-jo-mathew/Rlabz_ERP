<?php

use Illuminate\Support\Facades\Route;
use Modules\Student\Controllers\StudentController;
use Modules\Student\Http\Middleware\StudentAccessMiddleware;

Route::group(['prefix' => 'student', 'middleware' => ['auth.jwt', StudentAccessMiddleware::class . ':view-student']], function () {
    Route::get('/projects', [StudentController::class, 'getProjects']);
    Route::get('/projects/{projectId}/tasks', [StudentController::class, 'getProjectTasks']);
    Route::get('/sprints', [StudentController::class, 'getSprints']);
    Route::post('/sprints', [StudentController::class, 'saveSprint']);
    Route::get('/reports', [StudentController::class, 'getReports']);
    Route::post('/reports', [StudentController::class, 'saveReport']);
    Route::get('/reports/{id}/download', [StudentController::class, 'downloadReportFile']);
    Route::get('/work-logs', [StudentController::class, 'getWorkLogs']);
    Route::post('/work-logs', [StudentController::class, 'saveWorkLog']);
    Route::get('/github', [StudentController::class, 'getGithub']);
    Route::post('/github', [StudentController::class, 'saveGithubUrl']);
    Route::post('/github/branch', [StudentController::class, 'saveGithubBranch']);
    Route::delete('/github/branch/{id}', [StudentController::class, 'deleteGithubBranch']);
    Route::post('/tasks/{id}/github', [StudentController::class, 'updateTaskGithub']);
    Route::get('/certificates', [StudentController::class, 'getCertificates']);
    Route::get('/meetings', [StudentController::class, 'getMeetings']);
    Route::get('/calendar-events', [StudentController::class, 'getCalendarEvents']);
    Route::get('/notifications', [StudentController::class, 'getNotifications']);
    Route::post('/notifications/{id}/read', [StudentController::class, 'markNotificationRead']);
    Route::post('/notifications/mark-all-read', [StudentController::class, 'markAllNotificationsRead']);
    Route::get('/profile', [StudentController::class, 'getProfile']);
    Route::post('/change-password', [StudentController::class, 'updatePassword']);
    Route::get('/dashboard', [StudentController::class, 'getDashboard']);
    Route::post('/tasks/{id}/status', [StudentController::class, 'updateTaskStatus']);
    Route::get('/chats/{projectId}', [StudentController::class, 'getChatMessages']);
    Route::post('/chats/{projectId}/messages', [StudentController::class, 'saveChatMessage']);
    Route::get('/design-dashboard', [StudentController::class, 'getDesignDashboard']);
    Route::get('/design-tickets', [StudentController::class, 'getDesignTickets']);
    Route::get('/design-tickets/{id}', [StudentController::class, 'getDesignTicketDetail']);
    Route::patch('/design-tickets/{id}/status', [StudentController::class, 'updateDesignTicketStatus']);
    Route::post('/design-tickets/{id}/versions', [StudentController::class, 'uploadDesignDeliverableVersion']);
    Route::post('/design-tickets/{id}/comments', [StudentController::class, 'addDesignTicketComment']);
    Route::patch('/design-tickets/{ticketId}/comments/{commentId}/resolve', [StudentController::class, 'resolveDesignTicketComment']);
    Route::patch('/design-comments/{commentId}/resolve', [StudentController::class, 'resolveDesignCommentDirect']);
    Route::post('/design-tickets/{id}/time', [StudentController::class, 'logDesignTime']);
});
