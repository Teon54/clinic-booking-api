<?php

use App\Http\Controllers\Api\AdminStatsController;
use App\Http\Controllers\Api\AppointmentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AvailabilityController;
use App\Http\Controllers\Api\DoctorController;
use App\Http\Controllers\Api\PatientController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\ScheduleController;
use App\Http\Controllers\Api\ServiceController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Public catalogue + availability (what a booking widget needs).
    Route::get('/doctors', [DoctorController::class, 'index']);
    Route::get('/doctors/{doctor}', [DoctorController::class, 'show']);
    Route::get('/services', [ServiceController::class, 'index']);
    Route::get('/services/{service}', [ServiceController::class, 'show']);
    Route::get('/availability', AvailabilityController::class);
    Route::get('/doctors/{doctor}/schedule', [ScheduleController::class, 'index']);

    // Payment gateway callback (no auth: the gateway redirects the browser here).
    Route::match(['get', 'post'], '/payments/{payment}/verify', [PaymentController::class, 'verify']);

    Route::middleware('throttle:auth')->group(function () {
        Route::post('/auth/register', [AuthController::class, 'register']);
        Route::post('/auth/login', [AuthController::class, 'login']);
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        Route::get('/appointments', [AppointmentController::class, 'index']);
        Route::post('/appointments', [AppointmentController::class, 'store'])->middleware('throttle:booking');
        Route::get('/appointments/{appointment}', [AppointmentController::class, 'show']);
        Route::patch('/appointments/{appointment}/status', [AppointmentController::class, 'updateStatus']);
        Route::post('/appointments/{appointment}/payments', [PaymentController::class, 'initiate']);

        // CRM — staff only.
        Route::middleware('role:admin,doctor,receptionist')->group(function () {
            Route::get('/patients', [PatientController::class, 'index']);
            Route::get('/patients/{patient}', [PatientController::class, 'show']);
            Route::get('/patients/{patient}/visit-notes', [PatientController::class, 'visitNotes']);
            Route::post('/patients/{patient}/visit-notes', [PatientController::class, 'storeVisitNote']);
        });

        // Schedule management — admin + receptionist.
        Route::middleware('role:admin,receptionist')->group(function () {
            Route::put('/doctors/{doctor}/schedule', [ScheduleController::class, 'store']);
            Route::post('/doctors/{doctor}/schedule-exceptions', [ScheduleController::class, 'storeException']);
        });

        // Administration.
        Route::middleware('role:admin')->group(function () {
            Route::post('/doctors', [DoctorController::class, 'store']);
            Route::post('/services', [ServiceController::class, 'store']);
            Route::put('/services/{service}', [ServiceController::class, 'update']);
            Route::delete('/services/{service}', [ServiceController::class, 'destroy']);
            Route::get('/admin/stats', AdminStatsController::class);
        });
    });
});
