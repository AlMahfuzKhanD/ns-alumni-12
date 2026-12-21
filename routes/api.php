<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\PasswordController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/auth')->group(function () {
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:auth-register');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:auth-login');
    Route::post('forgot-password', [PasswordController::class, 'forgot'])->middleware('throttle:auth-recovery');
    Route::post('reset-password', [PasswordController::class, 'reset'])->middleware('throttle:auth-recovery');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('profile', [AuthController::class, 'profile'])->middleware('active');
        Route::post('logout', [AuthController::class, 'logout']);
    });
});
