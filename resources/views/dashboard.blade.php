<x-app-layout>
    <div
        class="page-wrap"
        x-data="{
            conflictRoutineAction: null,
            conflictId: {{ $activeWorkout?->id ?? 'null' }},
            conflictTitle: @js($activeWorkout?->title ?? ''),
            conflictStartedTime: @js($activeWorkout ? $activeWorkout->started_at->format('H:i') : ''),
            conflictUrl: @js($activeWorkout ? route('workouts.active', $activeWorkout) : '')
        }"
        @workout-started.window="
            conflictId = $event.detail.id;
            conflictTitle = $event.detail.title;
            conflictStartedTime = $event.detail.started_at_time;
            conflictUrl = $event.detail.url;
        "
        @workout-stopped.window="
            conflictId = null;
            conflictTitle = '';
            conflictStartedTime = '';
            conflictUrl = '';
        ">
        <div x-show="conflictId !== null" x-cloak class="wk-banner">
            <div>
                <div class="text-xs uppercase tracking-wider text-sky-400 font-bold">
                    Идёт тренировка (начата <span x-text="conflictStartedTime"></span>)
                </div>
                <div class="text-lg font-extrabold mt-0.5" x-text="conflictTitle"></div>
            </div>
            <a :href="conflictUrl" class="btn btn-blue btn-pill">
                <x-icon name="play" :size="14" /> Продолжить
            </a>
        </div>

        <div class="page-head">
            <h1 class="page-title">Главная</h1>
            <a href="{{ route('routines.create') }}" class="btn btn-blue btn-sm">
                <x-icon name="plus" :size="15" /> Новый шаблон
            </a>
        </div>

        <div class="grid-2-asym">
            {{-- Левая колонка: Шаблоны + Лента последних тренировок --}}
            <div>
                @if($routines->isNotEmpty())
                <div class="grid-cards mb-5">
                    @foreach($routines as $routine)
                    <div class="panel mb-0 flex flex-col justify-between gap-3 relative" x-data="{ open: false }" @click.outside="open = false">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="text-base font-bold truncate">{{ $routine->title }}</div>
                                <div class="text-xs text-gray-400 mt-1">Упражнений: {{ $routine->items_count }}</div>
                            </div>

                            <button type="button" class="rt-dots -mr-1.5 -mt-1" @click="open = !open" title="Действия">
                                <x-icon name="dots" :size="18" />
                            </button>
                        </div>

                        <div x-show="open" x-cloak class="rt-menu !top-11 !w-44">
                            <a href="{{ route('routines.edit', $routine) }}" class="flex items-center gap-2 px-2.5 py-2 rounded-lg text-xs font-semibold text-zinc-100 no-underline hover:bg-zinc-800">
                                <x-icon name="replace" :size="15" /> Изменить
                            </a>
                            <form method="POST" action="{{ route('routines.destroy', $routine) }}" onsubmit="return confirm('Удалить шаблон?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="!text-red-400 !text-xs !font-semibold">
                                    <x-icon name="trash" :size="15" /> Удалить
                                </button>
                            </form>
                        </div>

                        <form method="POST" action="{{ route('workouts.start', $routine) }}" @submit.prevent="if (conflictId) { conflictRoutineAction = $el.action; } else { $el.submit(); }">
                            @csrf
                            <button type="submit" class="btn btn-blue btn-full">
                                <x-icon name="play" :size="14" /> Начать тренировку
                            </button>
                        </form>
                    </div>
                    @endforeach
                </div>
                @endif

                {{-- Лента завершённых тренировок в стиле Hevy --}}
                <div class="stack-md">
                    @forelse($recentWorkouts as $w)
                    <div class="panel mb-0">
                        <div class="row-between mb-3 relative" x-data="{ open: false }" @click.outside="open = false">
                            <div class="flex items-center gap-3">
                                <x-avatar :user="Auth::user()" />
                                <div>
                                    <div class="text-sm font-bold">{{ Auth::user()->name }}</div>
                                    <div class="text-xs text-gray-400">{{ $w->started_at->format('d.m.Y, H:i') }}</div>
                                </div>
                            </div>

                            <button type="button" class="rt-dots -mr-1.5" @click="open = !open" title="Действия">
                                <x-icon name="dots" :size="18" />
                            </button>

                            <div x-show="open" x-cloak class="rt-menu !top-9 !right-0 !w-52">
                                <a href="{{ route('workouts.show', $w) }}" class="flex items-center gap-2 px-2.5 py-2 rounded-lg text-xs font-semibold text-zinc-100 no-underline hover:bg-zinc-800">
                                    <x-icon name="external" :size="15" /> Открыть отчёт
                                </a>

                                <a href="{{ route('workouts.download', $w) }}" class="flex items-center gap-2 px-2.5 py-2 rounded-lg text-xs font-semibold text-zinc-100 no-underline hover:bg-zinc-800">
                                    <x-icon name="download" :size="15" /> Скачать (.tcx)
                                </a>

                                @if(Auth::user()->intervals_athlete_id && Auth::user()->intervals_api_key)
                                <form method="POST" action="{{ route('workouts.intervals', $w) }}">
                                    @csrf
                                    <button type="submit" class="!text-sky-400 !text-xs !font-semibold">
                                        <x-icon name="replace" :size="15" />
                                        {{ $w->intervals_activity_id ? 'Обновить в Intervals.icu' : 'Отправить в Intervals.icu' }}
                                    </button>
                                </form>
                                @endif

                                <form method="POST" action="{{ route('workouts.destroy', $w) }}" onsubmit="return confirm('Удалить тренировку и пересчитать статистику?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="!text-red-400 !text-xs !font-semibold">
                                        <x-icon name="trash" :size="15" /> Удалить
                                    </button>
                                </form>
                            </div>
                        </div>

                        <a href="{{ route('workouts.show', $w) }}" class="text-lg font-extrabold no-underline text-inherit hover:text-sky-400 block mb-3">
                            {{ $w->title }}
                        </a>

                        <div class="flex gap-8 pb-3 mb-3 border-b border-zinc-800">
                            <div>
                                <div class="text-xs text-gray-400">Продолжительность</div>
                                <div class="text-sm font-bold mt-0.5">
                                    @if($w->duration_seconds >= 3600)
                                    {{ floor($w->duration_seconds / 3600) }} ч {{ floor(($w->duration_seconds % 3600) / 60) }} мин
                                    @else
                                    {{ max(1, floor($w->duration_seconds / 60)) }} мин
                                    @endif
                                </div>
                            </div>
                            <div>
                                <div class="text-xs text-gray-400">Объём</div>
                                <div class="text-sm font-bold mt-0.5">{{ number_format((float) $w->total_volume, 0, '.', ' ') }} кг</div>
                            </div>
                        </div>

                        @php
                        $doneExercises = collect($w->items ?? [])->filter(
                        fn ($item) => collect($item['sets'] ?? [])->contains(fn ($s) => ! empty($s['completed']))
                        );
                        @endphp

                        <div class="stack-sm">
                            @foreach($doneExercises->take(3) as $exItem)
                            @php
                            $setsCnt = collect($exItem['sets'] ?? [])->filter(fn ($s) => ! empty($s['completed']))->count();
                            @endphp
                            <div
                                class="flex items-center gap-3 {{ !empty($exItem['exercise_id']) ? 'cursor-pointer hover:text-sky-400 transition-colors' : '' }}"
                                @if(!empty($exItem['exercise_id']))
                                @click="$dispatch('open-exercise-preview', { type: '{{ $exItem['exercise_type'] ?? 'base' }}', id: {{ (int) $exItem['exercise_id'] }} })"
                                @endif>
                                <div class="rt-thumb !w-10 !h-10 !rounded-full">
                                    @if(!empty($exItem['preview_url']) && preg_match('/\.(mp4|webm)(\?.*)?$/i', $exItem['preview_url']))
                                    <video src="{{ $exItem['preview_url'] }}" autoplay loop muted playsinline preload="auto" onerror="this.style.display='none';this.nextElementSibling.style.display='inline'"></video>
                                    <span style="display:none" class="text-blue-600 font-extrabold text-sm">{{ mb_substr($exItem['name'], 0, 1) }}</span>
                                    @elseif(!empty($exItem['preview_url']))
                                    <img src="{{ $exItem['preview_url'] }}" alt="{{ $exItem['name'] }}" referrerpolicy="no-referrer" onerror="this.style.display='none';this.nextElementSibling.style.display='inline'">
                                    <span style="display:none" class="text-blue-600 font-extrabold text-sm">{{ mb_substr($exItem['name'], 0, 1) }}</span>
                                    @else
                                    <span class="text-blue-600 font-extrabold text-sm">{{ mb_substr($exItem['name'], 0, 1) }}</span>
                                    @endif
                                </div>
                                <div class="text-sm font-medium">
                                    {{ $setsCnt }} {{ $setsCnt === 1 ? 'подход' : ($setsCnt < 5 ? 'подхода' : 'подходов') }} {{ $exItem['name'] }}
                                </div>
                            </div>
                            @endforeach
                        </div>

                        @if($doneExercises->count() > 3)
                        <a href="{{ route('workouts.show', $w) }}" class="link-blue text-xs mt-3">
                            Показать ещё {{ $doneExercises->count() - 3 }} упр.
                        </a>
                        @endif
                    </div>
                    @empty
                    <div class="panel text-center text-gray-400 py-8">
                        Завершённых тренировок пока нет. Выберите шаблон выше и нажмите «Начать тренировку».
                    </div>
                    @endforelse
                </div>
            </div>

            {{-- Правая колонка: Карточка атлета + Статистика за месяц --}}
            <div class="stack-md">
                <div class="panel mb-0 text-center">
                    <x-avatar :user="Auth::user()" size="lg" class="mx-auto mb-2" />
                    <div class="text-lg font-extrabold">{{ Auth::user()->name }}</div>

                    <div class="grid-2-eq my-4 py-3 border-y border-zinc-800">
                        <div>
                            <div class="text-xs text-gray-400">Тренировок (мес.)</div>
                            <div class="text-lg font-extrabold mt-0.5">{{ $monthlyCount }}</div>
                        </div>
                        <div>
                            <div class="text-xs text-gray-400">Тоннаж (мес.)</div>
                            <div class="text-lg font-extrabold mt-0.5">{{ number_format($monthlyVolume, 0, '.', ' ') }} кг</div>
                        </div>
                    </div>

                    <a href="{{ route('profile.edit') }}" class="btn btn-gray btn-full">Посмотреть профиль</a>
                </div>

                @if(!empty($monthlyMuscles))
                <div class="panel mb-0 min-w-0 overflow-hidden" x-data="workoutReport(@js($monthlyMuscles), @js($muscleLabels))">
                    <h3 class="text-sm font-bold mb-2.5">Нагрузка по мышцам за месяц</h3>

                    <div class="grid-2-eq panel-sm mb-3.5">
                        <div x-html="renderBody('front')"></div>
                        <div x-html="renderBody('back')"></div>
                    </div>

                    <div class="h-60 relative w-full">
                        <canvas id="reportRadarChart"></canvas>
                    </div>
                </div>
                @endif
            </div>
        </div>
    </div>

    <div x-show="conflictRoutineAction !== null" x-cloak class="m-backdrop" @click.self="conflictRoutineAction = null">
        <div class="m-box m-box-sm">
            <h3 class="text-lg font-extrabold mb-2">Уже идёт тренировка</h3>
            <p class="text-sm text-gray-400 mb-4">
                У вас сейчас активна тренировка <strong class="text-white" x-text="conflictTitle"></strong>. Продолжить её или отменить и начать новую?
            </p>
            <div class="stack-sm">
                <a :href="conflictUrl" class="btn btn-blue btn-full">Продолжить текущую</a>
                <form method="POST" :action="conflictRoutineAction" @submit="localStorage.removeItem('wk_state_' + conflictId)">
                    @csrf
                    <input type="hidden" name="force" value="1">
                    <button type="submit" class="btn btn-red btn-full">Отменить старую и начать новую</button>
                </form>
                <button type="button" @click="conflictRoutineAction = null" class="btn btn-gray btn-full">Закрыть</button>
            </div>
        </div>
    </div>
</x-app-layout>