<x-app-layout>
    <div class="page-wrap max-w-5xl" x-data="workoutReport(@js($workout->muscle_stats ?? []), @js($muscles))">
        <div class="row-between mb-4 flex-wrap gap-2">
            <a href="{{ route('dashboard') }}" class="link-blue">
                <x-icon name="arrow-left" :size="16" /> На главную
            </a>

            <div class="row-gap">
                <a href="{{ route('workouts.download', $workout) }}" class="btn btn-gray btn-sm">
                    <x-icon name="download" :size="14" /> Скачать (.tcx)
                </a>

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
            <div class="stack-md min-w-0">
                @foreach($workout->items ?? [] as $item)
                @php
                $doneSets = collect($item['sets'] ?? [])->filter(fn ($s) => ! empty($s['completed']));
                $setsCnt = $doneSets->count();
                @endphp
                @if($setsCnt > 0)
                <div class="panel mb-0 p-4">
                    <div
                        class="flex items-center gap-3 mb-3 {{ !empty($item['exercise_id']) ? 'cursor-pointer group' : '' }}"
                        @if(!empty($item['exercise_id']))
                        @click="$dispatch('open-exercise-preview', { type: '{{ $item['exercise_type'] ?? 'base' }}', id: {{ (int) $item['exercise_id'] }} })"
                        @endif>
                        <div class="rt-thumb !w-10 !h-10 !rounded-full shrink-0">
                            @if(!empty($item['preview_url']) && preg_match('/\.(mp4|webm)(\?.*)?$/i', $item['preview_url']))
                            <video src="{{ $item['preview_url'] }}" autoplay loop muted playsinline onerror="this.style.display='none';this.nextElementSibling.style.display='inline'"></video>
                            <span style="display:none" class="text-blue-600 font-extrabold text-sm">{{ mb_substr($item['name'], 0, 1) }}</span>
                            @elseif(!empty($item['preview_url']))
                            <img src="{{ $item['preview_url'] }}" alt="{{ $item['name'] }}" referrerpolicy="no-referrer" onerror="this.style.display='none';this.nextElementSibling.style.display='inline'">
                            <span style="display:none" class="text-blue-600 font-extrabold text-sm">{{ mb_substr($item['name'], 0, 1) }}</span>
                            @else
                            <span class="text-blue-600 font-extrabold text-sm">{{ mb_substr($item['name'], 0, 1) }}</span>
                            @endif
                        </div>
                        <div class="min-w-0">
                            <div class="font-bold text-sm text-gray-900 truncate group-hover:text-sky-400 transition-colors">{{ $item['name'] }}</div>
                            <div class="text-xs text-gray-500 mt-0.5">
                                {{ $setsCnt }} {{ $setsCnt === 1 ? 'подход' : ($setsCnt < 5 ? 'подхода' : 'подходов') }}
                            </div>
                        </div>
                    </div>

                    <div class="stack-sm text-xs text-gray-700">
                        @foreach($doneSets->values() as $idx => $s)
                        <div class="row-between py-1.5 px-2.5 bg-gray-50 rounded-lg">
                            <span class="text-gray-500 font-medium">Подход {{ $idx + 1 }}</span>
                            <strong class="text-gray-900 tabular-nums">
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

            <div class="panel mb-0 min-w-0 overflow-hidden">
                <h3 class="text-sm font-bold mb-2.5">Задействованные мышцы</h3>
                <div class="grid-2-eq panel-sm mb-3.5">
                    <div x-html="renderBody('front')"></div>
                    <div x-html="renderBody('back')"></div>
                </div>
                <div class="h-60 relative w-full">
                    <canvas id="reportRadarChart"></canvas>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>