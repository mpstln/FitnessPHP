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

<body class="hevy-body">
    <div class="auth-shell anim-in">
        <a href="/" class="mb-6">
            <img src="{{ asset('images/logo.svg') }}" alt="Logo" class="w-14 h-14 rounded-xl">
        </a>

        <div class="auth-card">
            {{ $slot }}
        </div>
    </div>
    <x-exercise-preview-modal />
    <x-toast-notifications />
</body>

</html>