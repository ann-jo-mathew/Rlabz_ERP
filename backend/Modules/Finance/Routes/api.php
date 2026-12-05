<?php

use Illuminate\Support\Facades\Route;
use Modules\Finance\Controllers\FinanceController;
use Modules\Finance\Http\Controllers\PaymentController;

Route::group(['prefix' => 'finance', 'middleware' => ['auth.jwt']], function () {
    Route::get('/dashboard', [FinanceController::class, 'getDashboard']);
    Route::get('/projects', [FinanceController::class, 'getProjects']);
    Route::post('/projects', [FinanceController::class, 'addProjectFinance']);     // Create finance record
    Route::get('/projects/{id}', [FinanceController::class, 'getProjectDetails']);
    Route::get('/projects/{id}/billing-limits', [PaymentController::class, 'getProjectBillingLimits']);
    Route::post('/projects/{id}/allocations', [FinanceController::class, 'updateAllocations']);
    
    // Payments
    Route::post('/client-payments', [PaymentController::class, 'recordClientPayment']); 
    Route::post('/student-payments', [PaymentController::class, 'recordStudentPayment']); 
    Route::post('/faculty-payments', [PaymentController::class, 'recordFacultyPayment']);
    Route::post('/hosting-charges', [PaymentController::class, 'recordHostingCharge']);
    Route::post('/maintenance-charges', [PaymentController::class, 'recordMaintenanceCharge']);
    Route::post('/marketing-expenses', [PaymentController::class, 'recordMarketingExpense']);
    Route::post('/invoices', [PaymentController::class, 'createInvoice']);

    Route::get('/student-payments', [FinanceController::class, 'getStudentPayments']);
    Route::get('/faculty-payments', [FinanceController::class, 'getFacultyPayments']);
    Route::get('/invoices', [FinanceController::class, 'getInvoices']);
    Route::get('/transactions', [FinanceController::class, 'getTransactions']);
    Route::get('/ssl-status', [\Modules\Finance\Controllers\SslStatusController::class, 'getSslStatus']);

    Route::get('/student-hourly-rate', [FinanceController::class, 'getStudentHourlyRate']);
    Route::get('/student-hourly-rate/history', [FinanceController::class, 'getStudentHourlyRateHistory']);
    Route::post('/student-hourly-rate', [FinanceController::class, 'updateStudentHourlyRate']);
    Route::get('/ssl-renewal-history', [FinanceController::class, 'getSslRenewalHistory']);
    Route::post('/hosting-charges/{id}/renew', [FinanceController::class, 'renewSsl']);

    // Design Payroll, Global Budget Pool & Deliverable Rate Card
    Route::get('/design-budget', [FinanceController::class, 'getDesignBudget']);
    Route::post('/design-budget', [FinanceController::class, 'addDesignBudget']);
    Route::get('/design-rates', [FinanceController::class, 'getDesignRates']);
    Route::post('/design-rates', [FinanceController::class, 'updateDesignRates']);
    Route::put('/design-rates', [FinanceController::class, 'updateDesignRates']);
    Route::get('/design-payments', [FinanceController::class, 'getDesignPayments']);
    Route::post('/design-payments', [PaymentController::class, 'recordDesignPayment']);
});
