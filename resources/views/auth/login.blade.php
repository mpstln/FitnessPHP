<x-guest-layout>
    <h1 class="text-xl font-extrabold text-center mb-1">Вход в аккаунт</h1>
    <p class="text-xs text-gray-400 text-center mb-5">Введите данные для синхронизации тренировок</p>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}" class="stack-md">
        @csrf

        <div>
            <x-input-label for="email" value="Email" />
            <x-text-input id="email" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-1.5" />
        </div>

        <div>
            <x-input-label for="password" value="Пароль" />
            <x-text-input id="password" type="password" name="password" required autocomplete="current-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-1.5" />
        </div>

        <div class="row-between">
            <label for="remember_me" class="inline-flex items-center gap-2 text-xs text-gray-400 cursor-pointer">
                <input id="remember_me" type="checkbox" class="rounded border-zinc-700 bg-zinc-900 text-sky-500" name="remember">
                <span>Запомнить меня</span>
            </label>

            @if (Route::has('password.request'))
            <a class="link-blue text-xs" href="{{ route('password.request') }}">Забыли пароль?</a>
            @endif
        </div>

        <button type="submit" class="btn btn-blue btn-full py-3 text-sm">Войти</button>

        @if (Route::has('register'))
        <div class="text-center text-xs text-gray-400 pt-2 border-t border-zinc-800">
            Нет аккаунта? <a href="{{ route('register') }}" class="link-blue text-xs">Зарегистрироваться</a>
        </div>
        @endif
    </form>
</x-guest-layout>