<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name', 'Fitness') }}</title>
    <link rel="icon" href="{{ asset('images/logo.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="hevy-body" data-gender="{{ Auth::user()->gender ?? 'male' }}">
    <div class="app-shell">
        @include('layouts.navigation')

        <main class="app-main anim-in">
            {{ $slot }}
        </main>
    </div>

    @if(!empty($globalActiveWorkout))
    <div
        class="wk-float-pill"
        x-data="floatingWorkoutPill({{ $globalActiveWorkout['id'] }}, {{ $globalActiveWorkout['started_at_ts'] }}, @js(route('workouts.active', $globalActiveWorkout['id'])))"
        @pointerdown="onDown($event)"
        @pointermove.window="onMove($event)"
        @pointerup.window="onUp($event)"
        :style="`position:fixed; left:${x}px; top:${y}px; z-index:60; touch-action:none; user-select:none;`"
        title="Перетащите или нажмите, чтобы вернуться к тренировке">
        <div class="text-xs font-bold leading-tight">Тренировка</div>
        <div class="text-sm font-extrabold tabular-nums mt-0.5" x-text="formatted"></div>
        <div
            x-show="subLabel"
            x-cloak
            class="text-[11px] font-bold tabular-nums mt-1 pt-1 border-t border-white/25 leading-tight"
            x-text="subLabel"></div>
    </div>
    @endif
</body>

</html>