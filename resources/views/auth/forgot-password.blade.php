<x-guest-layout>
    <h1 class="text-xl font-extrabold text-center mb-1">Восстановление пароля</h1>
    <p class="text-xs text-gray-400 text-center mb-5">Укажите ваш Email — мы отправим ссылку для сброса пароля.</p>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}" class="stack-md">
        @csrf

        <div>
            <x-input-label for="email" value="Email" />
            <x-text-input id="email" type="email" name="email" :value="old('email')" required autofocus />
            <x-input-error :messages="$errors->get('email')" class="mt-1.5" />
        </div>

        <button type="submit" class="btn btn-blue btn-full py-3 text-sm">Отправить ссылку</button>

        <div class="text-center text-xs text-gray-400 pt-2 border-t border-zinc-800">
            <a href="{{ route('login') }}" class="link-blue text-xs">Вернуться ко входу</a>
        </div>
    </form>
</x-guest-layout>