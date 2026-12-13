<?php

use Illuminate\Support\Facades\Route;
use Modules\Finance\Controllers\FinanceController;
use Modules\Finance\Controllers\SslStatusController;
use Modules\Finance\Http\Controllers\PaymentController;
use Modules\Finance\Http\Middleware\FinanceAccessMiddleware;

Route::group(['prefix' => 'finance', 'middleware' => ['auth.jwt']], function () {
    // Read-only Finance endpoints (Finance, Admin, Director, Developer, Coordinator)
    Route::group(['middleware' => [FinanceAccessMiddleware::class . ':read']], function () {
        Route::get('/dashboard', [FinanceController::class, 'getDashboard']);
        Route::get('/projects', [FinanceController::class, 'getProjects']);
        Route::get('/projects/{id}', [FinanceController::class, 'getProjectDetails']);
        Route::get('/projects/{id}/billing-limits', [PaymentController::class, 'getProjectBillingLimits']);

        Route::get('/student-payments', [FinanceController::class, 'getStudentPayments']);
        Route::get('/faculty-payments', [FinanceController::class, 'getFacultyPayments']);
        Route::get('/invoices', [FinanceController::class, 'getInvoices']);
        Route::get('/transactions', [FinanceController::class, 'getTransactions']);
        Route::get('/ssl-status', [SslStatusController::class, 'getSslStatus']);

        Route::get('/student-hourly-rate', [FinanceController::class, 'getStudentHourlyRate']);
        Route::get('/student-hourly-rate/history', [FinanceController::class, 'getStudentHourlyRateHistory']);
        Route::get('/ssl-renewal-history', [FinanceController::class, 'getSslRenewalHistory']);

        // Design Payroll, Global Budget Pool & Deliverable Rate Card (read-only)
        Route::get('/design-budget', [FinanceController::class, 'getDesignBudget']);
        Route::get('/design-rates', [FinanceController::class, 'getDesignRates']);
        Route::get('/design-payments', [FinanceController::class, 'getDesignPayments']);
        Route::get('/design-tickets', [FinanceController::class, 'getExternalDesignTickets']);
    });

    // Write Finance endpoints (Finance & Admin / view-finance only)
    Route::group(['middleware' => [FinanceAccessMiddleware::class . ':write']], function () {
        Route::post('/projects', [FinanceController::class, 'addProjectFinance']);     // Create finance record
        Route::post('/projects/{id}/allocations', [FinanceController::class, 'updateAllocations']);
        Route::patch('/projects/{id}/design-budget', [FinanceController::class, 'updateProjectDesignBudget']);
        Route::put('/projects/{id}/design-budget', [FinanceController::class, 'updateProjectDesignBudget']);

        // Payments, charges & invoices
        Route::post('/client-payments', [PaymentController::class, 'recordClientPayment']);
        Route::post('/student-payments', [PaymentController::class, 'recordStudentPayment']);
        Route::post('/faculty-payments', [PaymentController::class, 'recordFacultyPayment']);
        Route::post('/hosting-charges', [PaymentController::class, 'recordHostingCharge']);
        Route::post('/maintenance-charges', [PaymentController::class, 'recordMaintenanceCharge']);
        Route::post('/invoices', [PaymentController::class, 'createInvoice']);

        // Design Payroll write endpoints
        Route::post('/design-rates', [FinanceController::class, 'updateDesignRates']);
        Route::put('/design-rates', [FinanceController::class, 'updateDesignRates']);
        Route::post('/design-payments', [PaymentController::class, 'recordDesignPayment']);

        // Financial settings & SSL renewals
        Route::post('/student-hourly-rate', [FinanceController::class, 'updateStudentHourlyRate']);
        Route::post('/hosting-charges/{id}/renew', [FinanceController::class, 'renewSsl']);
    });
});
