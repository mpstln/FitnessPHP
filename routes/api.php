<?php

use App\Http\Controllers\Api\WatchApiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Публичный обмен 6-значного кода на постоянный API-ключ (макс. 5 попыток в минуту)
Route::post('/watch/pair', [WatchApiController::class, 'pair'])
    ->middleware('throttle:5,1');

// Защищённые маршруты только для ключей с правом watch:sync
Route::middleware(['auth:sanctum', 'throttle:60,1'])
    ->prefix('watch')
    ->group(function () {
        Route::get('/routines', function (Request $request, WatchApiController $ctrl) {
            abort_unless($request->user()->tokenCan('watch:sync'), 403);

            return $ctrl->routines($request);
        });

        Route::get('/active', function (Request $request, WatchApiController $ctrl) {
            abort_unless($request->user()->tokenCan('watch:sync'), 403);

            return $ctrl->active($request);
        });

        Route::post('/workouts/sync', function (Request $request, WatchApiController $ctrl) {
            abort_unless($request->user()->tokenCan('watch:sync'), 403);

            return $ctrl->sync($request);
        });
    });
