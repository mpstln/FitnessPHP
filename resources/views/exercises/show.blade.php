<x-app-layout>
    <div class="page-wrap-narrow">
        <div class="mb-3">
            <a href="{{ route('exercises.index') }}" class="link-blue">
                <x-icon name="arrow-left" :size="16" /> Назад к каталогу
            </a>
        </div>

        @if(session('status'))
        <div class="alert-ok">{{ session('status') }}</div>
        @endif

        <div class="panel p-6">
            <h1 class="text-2xl font-bold text-gray-900 mb-1.5">{{ $exercise->name_ru }}</h1>
            <p class="text-sm text-gray-600 mb-3">
                Оригинал: <strong>{{ $exercise->name_en }}</strong> &bull;
                На часах GT 4: <code>{{ $exercise->short_name_ru }}</code>
            </p>

            <div class="row-gap">
                <span class="tag-muscle">Основная мышца: {{ $exercise->primary_muscle_label }}</span>
                <span class="tag-eq">Снаряд: {{ $exercise->equipment_label }}</span>
            </div>

            {{-- Быстрое исправление названия --}}
            <form method="POST" action="{{ route('exercises.update', $exercise->slug) }}" class="panel-sm mt-4 flex flex-wrap gap-2.5 items-end">
                @csrf
                @method('PATCH')
                <div class="flex-[2] min-w-[220px]">
                    <label class="f-label">Название на сайте</label>
                    <input type="text" name="name_ru" value="{{ $exercise->name_ru }}" class="f-input" required>
                </div>
                <div class="flex-1 min-w-[160px]">
                    <label class="f-label">Для часов (до 24 симв.)</label>
                    <input type="text" name="short_name_ru" value="{{ $exercise->short_name_ru }}" maxlength="40" class="f-input" required>
                </div>
                <button type="submit" class="btn btn-blue">Сохранить название</button>
            </form>

            <div class="grid-2-asym mt-5">
                <div>
                    @if($exercise->video_url && preg_match('/\.(mp4|webm)(\?.*)?$/i', $exercise->video_url))
                    <div class="media-card">
                        <video
                            src="{{ $exercise->video_url }}"
                            poster="{{ $exercise->gif_url ?: ($exercise->images[0] ?? '') }}"
                            autoplay
                            loop
                            muted
                            playsinline></video>
                    </div>
                    @elseif($exercise->gif_url)
                    <div class="media-card">
                        <img src="{{ $exercise->gif_url }}" alt="{{ $exercise->name_ru }}" referrerpolicy="no-referrer">
                    </div>
                    @elseif(!empty($exercise->images))
                    <div class="grid-2-eq">
                        @foreach($exercise->images as $img)
                        <div class="media-card">
                            <img src="{{ $img }}" alt="{{ $exercise->name_ru }}" referrerpolicy="no-referrer">
                        </div>
                        @endforeach
                    </div>
                    @endif
                </div>

                <div class="panel-sm">
                    <h3 class="text-sm font-bold text-center text-gray-900 mb-2.5">Карта мышц</h3>
                    <x-muscle-map
                        :primary="$exercise->primary_muscle"
                        :secondary="$exercise->secondary_muscles ?? []" />
                    @if(!empty($exercise->secondary_muscles))
                    <p class="text-xs text-gray-700 mt-3 border-t border-gray-200 pt-2">
                        <strong>Второстепенные:</strong>
                        {{ collect($exercise->secondary_muscles)->map(fn ($m) => $muscles[$m] ?? $m)->join(', ') }}
                    </p>
                    @endif
                </div>
            </div>

            @if(!empty($exercise->instructions_ru))
            <div class="mt-6 border-t border-gray-200 pt-4">
                <h2 class="text-lg font-bold text-gray-900 mb-3">Техника выполнения</h2>
                <ol class="list-decimal pl-5 leading-relaxed text-gray-800 text-sm space-y-2">
                    @foreach($exercise->instructions_ru as $step)
                    <li>{{ $step }}</li>
                    @endforeach
                </ol>
            </div>
            @endif
        </div>
    </div>
</x-app-layout>