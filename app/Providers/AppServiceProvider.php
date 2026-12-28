<?php

namespace App\Providers;

use App\Models\Workout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        View::composer('layouts.app', function ($view) {
            if (! Auth::check() || request()->routeIs('workouts.active')) {
                $view->with('globalActiveWorkout', null);

                return;
            }

            $userId = Auth::id();
            $cached = Cache::store('file')->remember(
                "user:{$userId}:active_workout_meta",
                3600,
                function () use ($userId) {
                    $workout = Workout::query()
                        ->where('user_id', $userId)
                        ->where('status', 'in_progress')
                        ->latest('started_at')
                        ->first(['id', 'started_at']);

                    return $workout
                        ? ['id' => $workout->id, 'started_at_ts' => $workout->started_at->timestamp]
                        : null;
                }
            );

            $view->with('globalActiveWorkout', $cached);
        });
    }
}
