<?php

use App\Http\Controllers\Api\AccountCategoryController;
use App\Http\Controllers\Api\AccountingController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ChadaController;
use App\Http\Controllers\Api\ChadaPaymentController;
use App\Http\Controllers\Api\CommitteeController;
use App\Http\Controllers\Api\DonationController;
use App\Http\Controllers\Api\FinancialReportController;
use App\Http\Controllers\Api\HelpRequestController;
use App\Http\Controllers\Api\MemberController;
use App\Http\Controllers\Api\PasswordController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\ProjectExpenseController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/auth')->group(function () {
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:auth-register');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:auth-login');
    Route::post('forgot-password', [PasswordController::class, 'forgot'])->middleware('throttle:auth-recovery');
    Route::post('reset-password', [PasswordController::class, 'reset'])->middleware('throttle:auth-recovery');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('profile', [AuthController::class, 'profile'])->middleware('active');
        Route::put('profile', [MemberController::class, 'updateMine'])->middleware('active');
        Route::post('logout', [AuthController::class, 'logout']);
    });
});

Route::get('v1/public/committees', [CommitteeController::class, 'publicIndex']);
Route::get('v1/public/projects', [ProjectController::class, 'publicIndex']);
Route::get('v1/public/projects/{slug}', [ProjectController::class, 'publicShow']);
Route::post('v1/public/projects/{slug}/donations', [DonationController::class, 'store'])->middleware('throttle:5,1');
Route::post('v1/public/help-requests', [HelpRequestController::class, 'store'])->middleware('throttle:5,1');

Route::middleware(['auth:sanctum', 'active'])->prefix('v1')->group(function () {
    Route::get('transactions', [AccountingController::class, 'index'])->middleware('can:view-accounting');
    Route::get('transactions/{transaction}', [AccountingController::class, 'show'])->middleware('can:view-accounting');
    Route::post('transactions/{transaction}/corrections', [AccountingController::class, 'requestCorrection'])->middleware('can:edit-transactions');
    Route::patch('transactions/{transaction}/review', [AccountingController::class, 'reviewCorrection'])->middleware('can:approve-adjustments');
    Route::get('transactions/{transaction}/proof', [AccountingController::class, 'proof'])->middleware('can:view-accounting');
    Route::post('income', [AccountingController::class, 'storeIncome'])->middleware('can:create-income');
    Route::post('expenses', [AccountingController::class, 'storeExpense'])->middleware('can:create-expense');
    Route::get('financial-reports', [FinancialReportController::class, 'show'])->middleware('can:view-financial-report');
    Route::get('financial-reports/export', [FinancialReportController::class, 'export'])->middleware('can:export-financial-report');
    Route::get('account-categories', [AccountCategoryController::class, 'index'])->middleware('can:view-accounting');
    Route::post('account-categories', [AccountCategoryController::class, 'store'])->middleware('can:manage-account-categories');
    Route::patch('account-categories/{category}', [AccountCategoryController::class, 'update'])->middleware('can:manage-account-categories');
    Route::get('accounting/audit', [AccountingController::class, 'audit'])->middleware('can:view-audit-logs');
    Route::get('projects', [ProjectController::class, 'index'])->middleware('can:view-projects');
    Route::post('projects', [ProjectController::class, 'store'])->middleware('can:create-projects');
    Route::get('projects/{project}', [ProjectController::class, 'show'])->middleware('can:view-projects');
    Route::put('projects/{project}', [ProjectController::class, 'update'])->middleware('can:edit-projects');
    Route::post('projects/{project}/submit', [ProjectController::class, 'submit'])->middleware('can:create-projects');
    Route::post('projects/{project}/approve', [ProjectController::class, 'approve'])->middleware('can:approve-projects');
    Route::post('projects/{project}/reject', [ProjectController::class, 'reject'])->middleware('can:approve-projects');
    Route::post('projects/{project}/complete', [ProjectController::class, 'complete'])->middleware('can:approve-projects');
    Route::post('projects/{project}/cancel', [ProjectController::class, 'cancel'])->middleware('can:approve-projects');
    Route::delete('projects/{project}', [ProjectController::class, 'archive'])->middleware('can:delete-projects');
    Route::post('projects/{project}/expenses', [ProjectExpenseController::class, 'store'])->middleware('can:create-expense');
    Route::get('project-expenses/{expense}/proof', [ProjectExpenseController::class, 'proof'])->middleware('can:view-accounting');
    Route::get('donations', [DonationController::class, 'index'])->middleware('can:view-projects');
    Route::get('donations/{donation}', [DonationController::class, 'show'])->middleware('can:view-projects');
    Route::post('donations/{donation}/verify', [DonationController::class, 'verify'])->middleware('can:manage-donations');
    Route::post('donations/{donation}/reject', [DonationController::class, 'reject'])->middleware('can:manage-donations');
    Route::get('donations/{donation}/proof', [DonationController::class, 'proof'])->middleware('can:view-projects');
    Route::get('my-help-requests', [HelpRequestController::class, 'mine']);
    Route::get('help-requests', [HelpRequestController::class, 'index'])->middleware('can:view-help-requests');
    Route::patch('help-requests/{help}', [HelpRequestController::class, 'review'])->middleware('can:manage-help-requests');
    Route::get('chadas', [ChadaController::class, 'index'])->middleware('can:view-chada');
    Route::get('chada-settings', [ChadaController::class, 'settings'])->middleware('can:view-chada');
    Route::put('chada-settings', [ChadaController::class, 'saveSetting'])->middleware('can:create-chada');
    Route::post('chadas/generate', [ChadaController::class, 'generate'])->middleware('can:create-chada');
    Route::get('chada-payments', [ChadaPaymentController::class, 'index'])->middleware('can:view-chada');
    Route::post('chada-payments', [ChadaPaymentController::class, 'store'])->middleware('can:collect-chada');
    Route::get('chada-payments/{payment}', [ChadaPaymentController::class, 'show'])->middleware('can:view-chada');
    Route::get('chada-payments/{payment}/proof', [ChadaPaymentController::class, 'proof'])->middleware('can:view-chada');
    Route::get('chada-reports', [ChadaController::class, 'report'])->middleware('can:view-chada');
    Route::get('members', [MemberController::class, 'index'])->middleware('can:view-members');
    Route::get('members/search', [MemberController::class, 'index'])->middleware('can:view-members');
    Route::get('members/pending', [MemberController::class, 'pending'])->middleware('can:approve-members');
    Route::get('members/export', [MemberController::class, 'export'])->middleware('can:export-members');
    Route::post('members', [MemberController::class, 'store'])->middleware('can:create-members');
    Route::get('members/{member}', [MemberController::class, 'show'])->middleware('can:view-member-details');
    Route::put('members/{member}', [MemberController::class, 'update'])->middleware('can:edit-members');
    Route::patch('members/{member}/status', [MemberController::class, 'setStatus'])->middleware('can:edit-members');
    Route::post('members/{member}/approve', [MemberController::class, 'approve'])->middleware('can:approve-members');
    Route::post('members/{member}/reject', [MemberController::class, 'reject'])->middleware('can:approve-members');
    Route::delete('members/{member}', [MemberController::class, 'destroy'])->middleware('can:delete-members');

    Route::get('committees', [CommitteeController::class, 'index'])->middleware('can:view-committee');
    Route::post('committees', [CommitteeController::class, 'store'])->middleware('can:create-committee');
    Route::get('committees/{committee}', [CommitteeController::class, 'show'])->middleware('can:view-committee');
    Route::put('committees/{committee}', [CommitteeController::class, 'update'])->middleware('can:edit-committee');
    Route::delete('committees/{committee}', [CommitteeController::class, 'archive'])->middleware('can:delete-committee');
    Route::post('committees/{committee}/assignments', [CommitteeController::class, 'assign'])->middleware('can:assign-committee-members');
    Route::patch('committee-assignments/{assignment}', [CommitteeController::class, 'updateAssignment'])->middleware('can:assign-committee-members');
    Route::delete('committee-assignments/{assignment}', [CommitteeController::class, 'removeAssignment'])->middleware('can:assign-committee-members');
});
