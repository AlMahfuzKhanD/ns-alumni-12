<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ChadaController;
use App\Http\Controllers\Api\ChadaPaymentController;
use App\Http\Controllers\Api\CommitteeController;
use App\Http\Controllers\Api\MemberController;
use App\Http\Controllers\Api\PasswordController;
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

Route::middleware(['auth:sanctum', 'active'])->prefix('v1')->group(function () {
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
