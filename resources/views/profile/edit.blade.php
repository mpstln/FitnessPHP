<x-app-layout>
    <div class="page-wrap-narrow">
        <div class="page-head">
            <h1 class="page-title">Профиль и настройки</h1>
        </div>

        <div class="stack-md">
            <div class="panel mb-0">
                <div class="max-w-xl">
                    @include('profile.partials.update-profile-information-form')
                </div>
            </div>

            <div class="panel mb-0">
                <div class="max-w-xl">
                    <div class="row-between">
                        <h2 class="text-lg font-medium text-gray-900">Умные часы</h2>

                        <form method="POST" action="{{ route('profile.watch-refresh') }}">
                            @csrf
                            <button type="submit" class="btn btn-gray btn-sm" title="Обновить код и проверить статус">
                                <x-icon name="replace" :size="14" /> Обновить
                            </button>
                        </form>
                    </div>

                    <p class="mt-1 text-sm text-gray-600">
                        Вы можете подключить несколько часов. Введите этот код в приложении на часах (действует 5 минут).
                    </p>

                    {{-- 6-значный код для привязки --}}
                    <div class="mt-4 p-4 rounded-xl bg-sky-500/10 border border-sky-500/40 row-between">
                        <div>
                            <div class="text-xs text-sky-400 font-bold uppercase">Код для подключения часов:</div>
                            <div class="text-3xl font-mono font-extrabold tracking-widest text-white mt-1">
                                {{ $watchCode }}
                            </div>
                        </div>

                        <div class="text-right">
                            <div class="text-xs text-gray-400">Действует до</div>
                            <div class="text-lg font-mono font-bold text-sky-400 tabular-nums mt-0.5">
                                {{ \Carbon\Carbon::createFromTimestamp($watchExpiresAt, config('app.timezone'))->format('H:i:s') }}
                            </div>
                        </div>
                    </div>

                    {{-- Список подключённых часов --}}
                    @if($watchDevices->isNotEmpty())
                    <div class="mt-5">
                        <div class="text-xs font-bold uppercase text-gray-400 mb-2">
                            Подключённые устройства ({{ $watchDevices->count() }})
                        </div>

                        <div class="stack-sm">
                            @foreach($watchDevices as $dev)
                            <div class="p-3.5 rounded-xl bg-green-500/10 border border-green-500/35 row-between flex-wrap gap-2">
                                <div>
                                    <div class="text-sm font-bold text-green-400">{{ $dev['name'] }}</div>
                                    <div class="text-xs text-gray-400 mt-0.5">
                                        Подключены: {{ $dev['connected_at'] }} &bull;
                                        Синхронизация: {{ $dev['last_used'] }}
                                    </div>
                                </div>

                                <div class="row-gap">
                                    <form method="POST" action="{{ route('profile.watch-sync', $dev['id']) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-blue btn-sm">
                                            <x-icon name="replace" :size="14" /> Синхронизировать
                                        </button>
                                    </form>

                                    <form method="POST" action="{{ route('profile.watch-revoke', $dev['id']) }}" onsubmit="return confirm('Отвязать эти часы и отозвать их API-ключ?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-red btn-sm">Отвязать</button>
                                    </form>
                                </div>
                            </div>
                            @endforeach
                        </div>
                    </div>
                    @endif

                    @if(session('status') === 'watch-sync-queued')
                    <p class="mt-3 text-xs text-sky-400 font-semibold">Команда синхронизации поставлена в очередь — часы обновят шаблоны при ближайшем опросе.</p>
                    @endif

                    @if(session('status') === 'watch-disconnected')
                    <p class="mt-3 text-xs text-amber-400 font-semibold">Часы отвязаны, их API-ключ аннулирован.</p>
                    @endif
                </div>
            </div>

            <div class="panel mb-0">
                <div class="max-w-xl">
                    <div class="row-between">
                        <h2 class="text-lg font-medium text-gray-900">Интеграция с Intervals.icu</h2>
                        @if($user->intervals_athlete_id && $user->intervals_api_key)
                        <span class="tag-muscle !bg-green-500/15 !text-green-400">Подключено</span>
                        @endif
                    </div>
                    <p class="mt-1 text-sm text-gray-600">
                        Завершённые тренировки (длительность, пульс с часов и сводка упражнений) будут автоматически выгружаться в формат <code>.tcx</code>.
                    </p>

                    <form method="POST" action="{{ route('profile.intervals') }}" class="mt-4 stack-md">
                        @csrf
                        @method('PATCH')

                        <div>
                            <x-input-label for="intervals_athlete_id" value="Athlete ID (например, i12345)" />
                            <x-text-input
                                id="intervals_athlete_id"
                                name="intervals_athlete_id"
                                type="text"
                                class="mt-1 block w-full"
                                :value="old('intervals_athlete_id', $user->intervals_athlete_id)"
                                placeholder="i12345" />
                            <x-input-error class="mt-1.5" :messages="$errors->get('intervals_athlete_id')" />
                        </div>

                        <div>
                            <x-input-label for="intervals_api_key" value="API Key (из настроек Developer Settings в Intervals.icu)" />
                            <x-text-input
                                id="intervals_api_key"
                                name="intervals_api_key"
                                type="password"
                                class="mt-1 block w-full"
                                placeholder="{{ $user->intervals_api_key ? '•••••••• (ключ сохранён, введите новый для замены)' : 'Вставьте API ключ' }}" />
                            <x-input-error class="mt-1.5" :messages="$errors->get('intervals_api_key')" />
                        </div>

                        <div class="row-gap">
                            <x-primary-button>Сохранить настройки</x-primary-button>

                            @if($user->intervals_athlete_id || $user->intervals_api_key)
                            <button type="submit" name="disconnect_intervals" value="1" class="btn btn-red">
                                Отключить
                            </button>
                            @endif
                        </div>

                        @if(session('status') === 'intervals-updated')
                        <p class="text-xs text-green-400 font-semibold">Настройки Intervals.icu сохранены (API Key зашифрован).</p>
                        @endif
                        @if(session('status') === 'intervals-disconnected')
                        <p class="text-xs text-amber-400 font-semibold">Интеграция с Intervals.icu отключена.</p>
                        @endif
                    </form>
                </div>
            </div>

            <div class="panel mb-0">
                <div class="max-w-xl">
                    @include('profile.partials.update-password-form')
                </div>
            </div>

            <div class="panel mb-0">
                <div class="max-w-xl">
                    @include('profile.partials.delete-user-form')
                </div>
            </div>
        </div>
    </div>
</x-app-layout>