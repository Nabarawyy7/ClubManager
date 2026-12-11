<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MatchController;
use App\Http\Controllers\PlayerController;
use App\Http\Controllers\SportController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TrainingController;
use Illuminate\Support\Facades\Route;

// UC-01 Log In. Throttled per IP on top of the per-account lockout (NFR-17).
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:30,1');

// FR-05: everything below needs a valid sign-in token (401 otherwise).
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    Route::get('/dashboard', DashboardController::class);

    Route::apiResource('sports', SportController::class)->except('show');

    Route::get('/coaches', [TeamController::class, 'coaches']);
    Route::apiResource('teams', TeamController::class)->except('show');
    Route::post('/teams/{team}/coaches', [TeamController::class, 'assignCoach']);
    Route::delete('/teams/{team}/coaches/{user}', [TeamController::class, 'removeCoach']);

    Route::apiResource('players', PlayerController::class)->except('destroy');
    Route::post('/players/{player}/transfer', [PlayerController::class, 'transfer']);
    Route::post('/players/{player}/archive', [PlayerController::class, 'archive']);

    Route::apiResource('matches', MatchController::class)->except('destroy');
    Route::post('/matches/{match}/postpone', [MatchController::class, 'postpone']);
    Route::post('/matches/{match}/cancel', [MatchController::class, 'cancel']);
    Route::post('/matches/{match}/result', [MatchController::class, 'recordResult']);

    // UC-08 Schedule Training Session and UC-09 Record Attendance (added in Deliverable 04).
    Route::apiResource('training-sessions', TrainingController::class)
        ->parameters(['training-sessions' => 'session'])
        ->except('destroy');
    Route::post('/training-sessions/{session}/cancel', [TrainingController::class, 'cancel']);
    Route::post('/training-sessions/{session}/attendance', [TrainingController::class, 'recordAttendance']);
    Route::get('/teams/{team}/attendance', [TrainingController::class, 'teamAttendance']);
});
