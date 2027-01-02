<?php

use App\Http\Controllers\CalendarController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExerciseController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RoutineController;
use App\Http\Controllers\WorkoutController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    if ($request->user()) {
        return redirect()->route('dashboard');
    }

    return view('welcome');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::post('/profile/watch-refresh', [ProfileController::class, 'refreshWatchCode'])->name('profile.watch-refresh');
    Route::post('/profile/watch-tokens/{tokenId}/sync', [ProfileController::class, 'forceSyncWatch'])->name('profile.watch-sync');
    Route::delete('/profile/watch-tokens/{tokenId}', [ProfileController::class, 'revokeWatchToken'])->name('profile.watch-revoke');
    Route::patch('/profile/intervals', [ProfileController::class, 'updateIntervals'])->name('profile.intervals');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Каталог упражнений (базовые + личные + переопределения)
    Route::get('/exercises', [ExerciseController::class, 'index'])->name('exercises.index');
    Route::get('/exercises/item/{type}/{id}', [ExerciseController::class, 'showItem'])->name('exercises.item.show');
    Route::patch('/exercises/item/{type}/{id}', [ExerciseController::class, 'updateItem'])->name('exercises.item.update');
    Route::post('/exercises/custom', [ExerciseController::class, 'storeCustom'])->name('exercises.custom.store');
    Route::delete('/exercises/custom/{userExercise}', [ExerciseController::class, 'destroyCustom'])->name('exercises.custom.destroy');
    Route::post('/exercises/favorite', [ExerciseController::class, 'toggleFavorite'])->name('exercises.favorite');
    Route::post('/exercises/add-to-routine', [ExerciseController::class, 'addToRoutine'])->name('exercises.add-to-routine');
    Route::get('/exercises/{exercise:slug}', [ExerciseController::class, 'show'])->name('exercises.show');
    Route::patch('/exercises/{exercise:slug}', [ExerciseController::class, 'update'])->name('exercises.update');
    Route::get('/routines-api/list', fn (Request $request) => $request->user()->routines()->orderBy('title')->get(['id', 'title']));
    Route::get('/workouts-api/active-status', [WorkoutController::class, 'activeStatus'])->name('workouts.active-status');

    // Шаблоны тренировок
    Route::get('/routines', [RoutineController::class, 'index'])->name('routines.index');
    Route::get('/routines/create', [RoutineController::class, 'create'])->name('routines.create');
    Route::post('/routines', [RoutineController::class, 'store'])->name('routines.store');
    Route::get('/routines/{routine}/edit', [RoutineController::class, 'edit'])->name('routines.edit');
    Route::put('/routines/{routine}', [RoutineController::class, 'update'])->name('routines.update');
    Route::delete('/routines/{routine}', [RoutineController::class, 'destroy'])->name('routines.destroy');

    Route::get('/routines-api/exercises', [RoutineController::class, 'searchExercises'])->name('routines.exercises.search');
    Route::post('/routines-api/custom-exercises', [RoutineController::class, 'storeCustomExercise'])->name('routines.exercises.custom');

    // Активные тренировки и журнал
    Route::post('/routines/{routine}/start', [WorkoutController::class, 'start'])->name('workouts.start');
    Route::get('/workouts/{workout}/active', [WorkoutController::class, 'active'])
        ->name('workouts.active')
        ->missing(fn () => redirect()->route('dashboard'));
    Route::match(['get', 'post'], '/workouts/{workout}/sync', [WorkoutController::class, 'sync'])->name('workouts.sync');
    Route::post('/workouts/{workout}/command', [WorkoutController::class, 'command'])->name('workouts.command');
    Route::post('/workouts/{workout}/finish', [WorkoutController::class, 'finish'])->name('workouts.finish');
    Route::get('/workouts/{workout}', [WorkoutController::class, 'show'])->name('workouts.show');
    Route::delete('/workouts/{workout}', [WorkoutController::class, 'destroy'])->name('workouts.destroy');

    // Календарь
    Route::get('/calendar', [CalendarController::class, 'index'])->name('calendar.index');
    Route::post('/calendar', [CalendarController::class, 'store'])->name('calendar.store');
    Route::post('/calendar/{workout}/start', [CalendarController::class, 'start'])->name('calendar.start');
    Route::delete('/calendar/{workout}', [CalendarController::class, 'destroy'])->name('calendar.destroy');

    // Интервалс
    Route::post('/workouts/{workout}/intervals', [WorkoutController::class, 'syncIntervals'])->name('workouts.intervals');

    // Скачать тренировку
    Route::get('/workouts/{workout}/download', [WorkoutController::class, 'download'])->name('workouts.download');
});

Route::get('/cron/reminders', function (Request $request) {
    abort_unless(
        config('services.gas.token') && hash_equals((string) config('services.gas.token'), (string) $request->query('token')),
        403
    );
    Artisan::call('workouts:send-reminders');

    return response()->json(['status' => 'ok', 'output' => trim(Artisan::output())]);
});

require __DIR__.'/auth.php';
