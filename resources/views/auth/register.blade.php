<x-guest-layout>
    <h1 class="text-xl font-extrabold text-center mb-1">Регистрация</h1>
    <p class="text-xs text-gray-400 text-center mb-5">Создайте профиль для ведения дневника тренировок</p>

    <form method="POST" action="{{ route('register') }}" class="stack-md">
        @csrf

        <div>
            <x-input-label for="name" value="Имя" />
            <x-text-input id="name" type="text" name="name" :value="old('name')" required autofocus autocomplete="name" />
            <x-input-error :messages="$errors->get('name')" class="mt-1.5" />
        </div>

        <div>
            <x-input-label for="email" value="Email" />
            <x-text-input id="email" type="email" name="email" :value="old('email')" required autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-1.5" />
        </div>

        <div>
            <x-input-label for="password" value="Пароль" />
            <x-text-input id="password" type="password" name="password" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-1.5" />
        </div>

        <div>
            <x-input-label for="password_confirmation" value="Подтвердите пароль" />
            <x-text-input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-1.5" />
        </div>

        <button type="submit" class="btn btn-blue btn-full py-3 text-sm">Создать аккаунт</button>

        <div class="text-center text-xs text-gray-400 pt-2 border-t border-zinc-800">
            Уже есть аккаунт? <a href="{{ route('login') }}" class="link-blue text-xs">Войти</a>
        </div>
    </form>
</x-guest-layout>