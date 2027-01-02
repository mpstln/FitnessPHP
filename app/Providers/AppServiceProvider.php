<?php

namespace App\Providers;

use App\Models\Workout;
use Illuminate\Support\Facades\Auth;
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

            $workout = Workout::query()
                ->where('user_id', Auth::id())
                ->where('status', 'in_progress')
                ->latest('started_at')
                ->first(['id', 'title', 'started_at']);

            $view->with('globalActiveWorkout', $workout ? [
                'id' => $workout->id,
                'title' => $workout->title,
                'started_at_ts' => $workout->started_at->timestamp,
                'started_at_time' => $workout->started_at->format('H:i'),
                'url' => route('workouts.active', $workout),
            ] : null);
        });
    }
}
