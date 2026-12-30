<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name', 'Fitness') }}</title>
    <link rel="icon" href="{{ asset('images/logo.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="hevy-body">
    <div class="auth-shell anim-in">
        <div class="text-center">
            <img src="{{ asset('images/logo.svg') }}" alt="Logo" class="w-16 h-16 mx-auto mb-5 rounded-2xl shadow-lg">

            @auth
            <a href="{{ route('dashboard') }}" class="btn btn-blue btn-lg">
                Перейти к тренировкам
            </a>
            @else
            <a href="{{ route('login') }}" class="btn btn-blue btn-lg">
                Войти
            </a>
            @endauth
        </div>
    </div>
</body>

</html>