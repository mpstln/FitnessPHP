<x-guest-layout>
    <h1 class="text-xl font-extrabold text-center mb-2">Подтвердите Email</h1>
    <p class="text-xs text-gray-400 text-center mb-5 leading-relaxed">
        Мы отправили ссылку для подтверждения на <strong class="text-white">{{ Auth::user()->email }}</strong>. Перейдите по ней, чтобы открыть доступ к тренировкам.
    </p>

    @if (session('status') == 'verification-link-sent')
    <div class="alert-ok text-xs">
        Новая ссылка подтверждения отправлена на вашу почту.
    </div>
    @endif

    <div class="stack-sm">
        <form method="POST" action="{{ route('verification.send') }}">
            @csrf
            <button type="submit" class="btn btn-blue btn-full py-2.5">
                Отправить письмо повторно
            </button>
        </form>

        <div class="row-between pt-2 border-t border-zinc-800">
            <a href="{{ route('profile.edit') }}" class="link-blue text-xs">Изменить Email</a>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="bg-transparent border-0 text-xs text-gray-400 hover:text-white cursor-pointer">
                    Выйти
                </button>
            </form>
        </div>
    </div>
</x-guest-layout>