<x-app-layout>
    @php
    $monthNames = [
    1 => 'Январь', 2 => 'Февраль', 3 => 'Март', 4 => 'Апрель',
    5 => 'Май', 6 => 'Июнь', 7 => 'Июль', 8 => 'Август',
    9 => 'Сентябрь', 10 => 'Октябрь', 11 => 'Ноябрь', 12 => 'Декабрь',
    ];
    @endphp

    <div class="page-wrap" x-data="calendarPage(@js($days), @js(now()->format('Y-m-d')))" @keydown.escape.window="selectedDate = null">
        @if(session('status'))
        <div class="alert-ok">{{ session('status') }}</div>
        @endif

        <div class="page-head">
            <div class="row-gap">
                <a href="{{ route('calendar.index', ['month' => $prevMonth]) }}" class="btn btn-gray btn-sm" title="Предыдущий месяц">
                    <x-icon name="arrow-left" :size="16" />
                </a>
                <h1 class="page-title mx-2">
                    {{ $monthNames[$currentMonth->month] }} {{ $currentMonth->year }}
                </h1>
                <a href="{{ route('calendar.index', ['month' => $nextMonth]) }}" class="btn btn-gray btn-sm" title="Следующий месяц">
                    <x-icon name="arrow-right" :size="16" />
                </a>
                <a href="{{ route('calendar.index') }}" class="btn btn-gray btn-sm ml-1.5">Сегодня</a>
            </div>

            <div class="row-gap">
                <span class="text-xs text-gray-600 inline-flex items-center gap-1.5">
                    <span class="w-2.5 h-2.5 rounded-sm bg-green-300 inline-block"></span> Выполнено
                    <span class="w-2.5 h-2.5 rounded-sm bg-indigo-300 inline-block ml-1.5"></span> Запланировано
                </span>

                <button type="button" @click="openDay(todayDate)" class="btn btn-blue">
                    <x-icon name="plus" :size="15" /> Запланировать
                </button>
            </div>
        </div>

        {{-- Сетка календаря --}}
        <div class="cal-grid">
            @foreach(['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс'] as $dow)
            <div class="cal-dow">{{ $dow }}</div>
            @endforeach

            @foreach($days as $day)
            <div class="cal-cell {{ $day['in_month'] ? '' : 'muted' }}" @click="openDay('{{ $day['date'] }}')">
                <div>
                    <span class="cal-day-num {{ $day['is_today'] ? 'today' : '' }}">{{ $day['day'] }}</span>
                </div>

                @foreach($day['events'] as $ev)
                @if($ev['type'] === 'completed')
                <a
                    href="{{ $ev['url'] }}"
                    @click.stop
                    class="cal-ev cal-ev-done"
                    title="{{ $ev['title'] }} ({{ $ev['duration_min'] }} мин, {{ number_format($ev['volume'], 0, '.', ' ') }} кг)">
                    {{ $ev['time'] }} {{ $ev['title'] }} ({{ $ev['duration_min'] }} мин)
                </a>
                @else
                <div class="cal-ev cal-ev-plan" title="Запланировано на {{ $ev['time'] }}: {{ $ev['title'] }}">
                    {{ $ev['time'] }} {{ $ev['title'] }}
                </div>
                @endif
                @endforeach
            </div>
            @endforeach
        </div>

        {{-- Модальное окно выбранного дня --}}
        <div x-show="selectedDate !== null" x-cloak class="m-backdrop" @click.self="selectedDate = null">
            <div class="m-box m-box-sm">
                <div class="row-between mb-3.5">
                    <h3 class="text-lg font-extrabold m-0">
                        Дата: <span x-text="formatDateRu(selectedDate)"></span>
                    </h3>
                    <button type="button" @click="selectedDate = null" class="bg-transparent border-0 text-gray-500 cursor-pointer">
                        <x-icon name="x" :size="20" />
                    </button>
                </div>

                {{-- События выбранного дня --}}
                <template x-if="selectedEvents().length > 0">
                    <div class="stack-sm mb-4">
                        <template x-for="ev in selectedEvents()" :key="ev.type + '-' + ev.id">
                            <div class="panel-sm row-between">
                                <div>
                                    <div class="text-xs font-bold" :class="ev.type === 'completed' ? 'text-green-600' : 'text-blue-600'" x-text="ev.type === 'completed' ? 'Выполнено в ' + ev.time : 'План на ' + ev.time"></div>
                                    <div class="font-bold text-sm" x-text="ev.title"></div>
                                    <div x-show="ev.type === 'completed'" class="text-xs text-gray-500" x-text="ev.duration_min + ' мин • ' + ev.volume + ' кг'"></div>
                                    <div x-show="ev.type === 'scheduled' && ev.has_reminder" class="text-xs text-gray-600" x-text="ev.notified ? 'Письмо отправлено' : 'Уведомление по почте включено'"></div>
                                </div>

                                <div class="row-gap">
                                    <template x-if="ev.type === 'completed'">
                                        <a :href="ev.url" class="btn btn-green btn-sm text-white">Отчёт</a>
                                    </template>

                                    <template x-if="ev.type === 'scheduled' && ev.start_url">
                                        <form method="POST" :action="ev.start_url">
                                            @csrf
                                            <button type="submit" class="btn btn-green btn-sm">Старт</button>
                                        </form>
                                    </template>

                                    <template x-if="ev.type === 'scheduled'">
                                        <form method="POST" :action="ev.delete_url">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-red btn-sm" title="Удалить">
                                                <x-icon name="trash" :size="15" />
                                            </button>
                                        </form>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>

                {{-- Форма планирования новой тренировки --}}
                <div class="border-t border-gray-200 pt-3.5">
                    <h4 class="text-sm font-bold mb-2.5">Запланировать тренировку</h4>

                    @if($routines->isEmpty())
                    <p class="text-xs text-gray-500">
                        Сначала <a href="{{ route('routines.create') }}" class="link-blue text-xs">создайте шаблон тренировки</a>.
                    </p>
                    @else
                    <form method="POST" action="{{ route('calendar.store') }}" class="stack-sm">
                        @csrf
                        <div>
                            <label class="f-label">Шаблон тренировки</label>
                            <select name="routine_id" required class="f-select">
                                @foreach($routines as $routine)
                                <option value="{{ $routine->id }}">{{ $routine->title }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="grid-2-eq">
                            <div>
                                <label class="f-label">Дата</label>
                                <input type="date" name="date" x-model="selectedDate" required class="f-input">
                            </div>

                            <div>
                                <label class="f-label">Время начала</label>
                                <input type="time" name="time" value="18:00" required class="f-input">
                            </div>
                        </div>

                        <div>
                            <label class="f-label">Уведомление на почту</label>
                            <select name="notify_before" class="f-select">
                                <option value="">Без уведомления</option>
                                <option value="0">В момент начала</option>
                                <option value="30">За 30 минут</option>
                                <option value="60" selected>За 1 час</option>
                                <option value="180">За 3 часа</option>
                                <option value="1440">За 1 день</option>
                            </select>
                        </div>

                        <button type="submit" class="btn btn-blue btn-full mt-1">
                            Сохранить в календарь
                        </button>
                    </form>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-app-layout>