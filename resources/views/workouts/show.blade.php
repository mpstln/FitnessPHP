<x-app-layout>
    <div class="page-wrap max-w-5xl" x-data="workoutReport(@js($workout->muscle_stats ?? []), @js($muscles))">
        @if(session('status'))
        <div class="alert-ok">{{ session('status') }}</div>
        @endif

        <div class="row-between mb-4 flex-wrap gap-2">
            <a href="{{ route('dashboard') }}" class="link-blue">
                <x-icon name="arrow-left" :size="16" /> На главную
            </a>

            <div class="row-gap">
                @if(Auth::user()->intervals_athlete_id && Auth::user()->intervals_api_key)
                <form method="POST" action="{{ route('workouts.intervals', $workout) }}">
                    @csrf
                    <button type="submit" class="btn btn-blue btn-sm">
                        <x-icon name="external" :size="14" />
                        {{ $workout->intervals_activity_id ? 'Обновить в Intervals.icu' : 'Отправить в Intervals.icu' }}
                    </button>
                </form>
                @endif

                <form method="POST" action="{{ route('workouts.destroy', $workout) }}" onsubmit="return confirm('Удалить тренировку из истории и пересчитать статистику?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-red btn-sm">Удалить запись</button>
                </form>
            </div>
        </div>

        <div class="panel">
            <h1 class="page-title mb-1">{{ $workout->title }}</h1>
            <div class="text-xs text-gray-500 mb-4">
                {{ $workout->started_at->format('d.m.Y H:i') }} — {{ $workout->finished_at?->format('H:i') }}
            </div>

            <div class="grid-stats">
                <div class="panel-sm">
                    <div class="text-xs text-gray-500">Длительность</div>
                    <div class="text-xl font-extrabold">{{ floor($workout->duration_seconds / 60) }} мин {{ $workout->duration_seconds % 60 }} с</div>
                </div>
                <div class="panel-sm">
                    <div class="text-xs text-gray-500">Общий тоннаж</div>
                    <div class="text-xl font-extrabold text-blue-600">{{ number_format((float) $workout->total_volume, 0, '.', ' ') }} кг</div>
                </div>
                @if($workout->avg_heart_rate)
                <div class="panel-sm">
                    <div class="text-xs text-gray-500">Средний пульс</div>
                    <div class="text-xl font-extrabold text-red-600">{{ $workout->avg_heart_rate }} уд/мин</div>
                </div>
                @endif
            </div>
        </div>

        <div class="grid-2-asym">
            <div class="stack-md">
                @foreach($workout->items ?? [] as $item)
                @php
                $doneSets = collect($item['sets'] ?? [])->filter(fn ($s) => ! empty($s['completed']));
                @endphp
                @if($doneSets->isNotEmpty())
                <div class="panel mb-0 p-3.5">
                    <div class="font-bold text-sm mb-2">{{ $item['name'] }}</div>
                    <div class="stack-sm text-xs text-gray-700">
                        @foreach($doneSets->values() as $idx => $s)
                        <div class="row-between py-1 px-2 bg-gray-50 rounded-md">
                            <span>Подход {{ $idx + 1 }}</span>
                            <strong>
                                @if(($item['metric_type'] ?? 'weight_reps') === 'weight_reps')
                                {{ $s['weight'] }} кг &times; {{ $s['reps'] }} повт.
                                @elseif($item['metric_type'] === 'reps_only')
                                {{ $s['reps'] }} повт.
                                @elseif($item['metric_type'] === 'time_distance')
                                {{ $s['duration'] }} / {{ $s['distance'] }} км
                                @else
                                {{ $s['duration'] }}
                                @endif
                            </strong>
                        </div>
                        @endforeach
                    </div>
                </div>
                @endif
                @endforeach
            </div>

            <div class="panel mb-0">
                <h3 class="text-sm font-bold mb-2.5">Задействованные мышцы</h3>
                <div class="grid-2-eq panel-sm mb-3.5">
                    <div x-html="renderBody('front')"></div>
                    <div x-html="renderBody('back')"></div>
                </div>
                <div class="h-60 relative">
                    <canvas id="reportRadarChart"></canvas>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>