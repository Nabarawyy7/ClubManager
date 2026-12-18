<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ClubController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\IndicatorController;
use App\Http\Controllers\MatchController;
use App\Http\Controllers\PlayerController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SportController;
use App\Http\Controllers\StaffMemberController;
use App\Http\Controllers\StatisticsController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TrainingController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// UC-01 Log In. Throttled per IP on top of the per-account lockout (NFR-17).
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:30,1');

// FR-05: everything below needs a valid sign-in token (401 otherwise).
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    Route::get('/dashboard', DashboardController::class);

    // FR-07 Club general information (added in Deliverable 04).
    Route::get('/club', [ClubController::class, 'show']);
    Route::put('/club', [ClubController::class, 'update']);

    // UC-03 Manage Accounts and Roles (added in Deliverable 04).
    Route::apiResource('users', UserController::class)->only(['index', 'store', 'update']);
    Route::post('/users/{user}/deactivate', [UserController::class, 'deactivate']);
    Route::post('/users/{user}/reactivate', [UserController::class, 'reactivate']);
    Route::post('/users/{user}/unlock', [UserController::class, 'unlock']);

    Route::apiResource('sports', SportController::class)->except('show');

    Route::get('/coaches', [TeamController::class, 'coaches']);
    Route::apiResource('teams', TeamController::class)->except('show');
    Route::post('/teams/{team}/coaches', [TeamController::class, 'assignCoach']);
    Route::delete('/teams/{team}/coaches/{user}', [TeamController::class, 'removeCoach']);

    // UC-12 Update Player Availability (added in Deliverable 04). Listed before the
    // players/{player} routes so "unavailable" is not read as a player ID.
    Route::get('/players/unavailable', [PlayerController::class, 'unavailable']);
    Route::put('/players/{player}/availability', [PlayerController::class, 'updateAvailability']);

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

    // UC-05 Define Sport Indicators (added in Deliverable 05).
    Route::get('/indicators', [IndicatorController::class, 'index']);
    Route::post('/indicators', [IndicatorController::class, 'store']);
    Route::put('/indicators/{indicator}', [IndicatorController::class, 'update']);
    Route::delete('/indicators/{indicator}', [IndicatorController::class, 'destroy']);
    Route::post('/indicators/{indicator}/deactivate', [IndicatorController::class, 'deactivate']);
    Route::post('/indicators/{indicator}/activate', [IndicatorController::class, 'activate']);

    // UC-15 Record Player Statistics and FR-36 season totals (added in Deliverable 05).
    Route::get('/matches/{match}/statistics', [StatisticsController::class, 'showMatch']);
    Route::put('/matches/{match}/statistics', [StatisticsController::class, 'saveMatch']);
    Route::get('/players/{player}/statistics', [StatisticsController::class, 'player']);
    Route::get('/teams/{team}/statistics', [StatisticsController::class, 'team']);

    // UC-13 Generate Performance Report (added in Deliverable 05).
    Route::get('/reports', ReportController::class);

    // UC-06 Manage Coaches and Staff (added in Deliverable 05).
    Route::apiResource('staff-members', StaffMemberController::class)
        ->parameters(['staff-members' => 'staffMember'])
        ->except('show');
    Route::post('/staff-members/{staffMember}/deactivate', [StaffMemberController::class, 'deactivate']);
    Route::post('/staff-members/{staffMember}/reactivate', [StaffMemberController::class, 'reactivate']);
});
