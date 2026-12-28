@props([
'primary' => null,
'secondary' => [],
])

@php
$secondaryList = is_array($secondary) ? $secondary : [];
$fillFor = function (string $muscle) use ($primary, $secondaryList): string {
if ($primary === $muscle) {
return 'fill="#ef4444"';
}
if (in_array($muscle, $secondaryList, true)) {
return 'fill="#f59e0b"';
}
return 'fill="#e5e7eb" dark:fill-slate-700';
};
@endphp

<div {{ $attributes->merge(['class' => 'flex flex-col items-center']) }}>
    <div class="grid grid-cols-2 gap-4 w-full max-w-xs">
        {{-- Вид спереди --}}
        <div class="flex flex-col items-center">
            <span class="text-xs font-medium text-slate-400 mb-1">Спереди</span>
            <svg viewBox="0 0 140 280" class="w-full h-56">
                {{-- Голова и шея --}}
                <circle cx="70" cy="24" r="14" class="fill-slate-300 dark:fill-slate-600" />
                <rect x="63" y="38" width="14" height="10" rx="3" class="{{ $fillFor('neck') }}" />

                {{-- Плечи (дельты) --}}
                <ellipse cx="42" cy="58" rx="11" ry="13" class="{{ $fillFor('shoulders') }}" />
                <ellipse cx="98" cy="58" rx="11" ry="13" class="{{ $fillFor('shoulders') }}" />

                {{-- Грудь --}}
                <path d="M49 50 H69 V76 H47 Z" class="{{ $fillFor('chest') }}" />
                <path d="M71 50 H91 L93 76 H71 Z" class="{{ $fillFor('chest') }}" />

                {{-- Бицепс --}}
                <rect x="28" y="70" width="12" height="32" rx="6" class="{{ $fillFor('biceps') }}" />
                <rect x="100" y="70" width="12" height="32" rx="6" class="{{ $fillFor('biceps') }}" />

                {{-- Предплечья --}}
                <rect x="25" y="105" width="10" height="36" rx="5" class="{{ $fillFor('forearms') }}" />
                <rect x="105" y="105" width="10" height="36" rx="5" class="{{ $fillFor('forearms') }}" />

                {{-- Пресс --}}
                <rect x="54" y="79" width="32" height="52" rx="6" class="{{ $fillFor('abs') }}" />

                {{-- Отводящие / Приводящие бедра --}}
                <rect x="44" y="135" width="8" height="35" rx="4" class="{{ $fillFor('abductors') }}" />
                <rect x="88" y="135" width="8" height="35" rx="4" class="{{ $fillFor('abductors') }}" />
                <rect x="65" y="140" width="4" height="36" rx="2" class="{{ $fillFor('adductors') }}" />
                <rect x="71" y="140" width="4" height="36" rx="2" class="{{ $fillFor('adductors') }}" />

                {{-- Квадрицепсы --}}
                <rect x="49" y="136" width="16" height="58" rx="7" class="{{ $fillFor('quads') }}" />
                <rect x="75" y="136" width="16" height="58" rx="7" class="{{ $fillFor('quads') }}" />

                {{-- Икры (передняя проекция голени) --}}
                <rect x="51" y="200" width="13" height="52" rx="6" class="{{ $fillFor('calves') }}" />
                <rect x="76" y="200" width="13" height="52" rx="6" class="{{ $fillFor('calves') }}" />
            </svg>
        </div>

        {{-- Вид сзади --}}
        <div class="flex flex-col items-center">
            <span class="text-xs font-medium text-slate-400 mb-1">Сзади</span>
            <svg viewBox="0 0 140 280" class="w-full h-56">
                {{-- Голова --}}
                <circle cx="70" cy="24" r="14" class="fill-slate-300 dark:fill-slate-600" />

                {{-- Трапеции --}}
                <polygon points="54,42 86,42 94,58 70,68 46,58" class="{{ $fillFor('traps') }}" />

                {{-- Задние дельты --}}
                <ellipse cx="40" cy="58" rx="10" ry="12" class="{{ $fillFor('shoulders') }}" />
                <ellipse cx="100" cy="58" rx="10" ry="12" class="{{ $fillFor('shoulders') }}" />

                {{-- Верх спины --}}
                <rect x="53" y="60" width="34" height="24" rx="4" class="{{ $fillFor('upper_back') }}" />

                {{-- Широчайшие --}}
                <polygon points="47,64 53,64 55,104 45,94" class="{{ $fillFor('lats') }}" />
                <polygon points="87,64 93,64 95,94 85,104" class="{{ $fillFor('lats') }}" />

                {{-- Трицепс --}}
                <rect x="28" y="70" width="12" height="32" rx="6" class="{{ $fillFor('triceps') }}" />
                <rect x="100" y="70" width="12" height="32" rx="6" class="{{ $fillFor('triceps') }}" />

                {{-- Предплечья --}}
                <rect x="25" y="105" width="10" height="36" rx="5" class="{{ $fillFor('forearms') }}" />
                <rect x="105" y="105" width="10" height="36" rx="5" class="{{ $fillFor('forearms') }}" />

                {{-- Поясница --}}
                <rect x="55" y="86" width="30" height="28" rx="5" class="{{ $fillFor('lower_back') }}" />

                {{-- Ягодицы --}}
                <ellipse cx="59" cy="128" rx="12" ry="14" class="{{ $fillFor('glutes') }}" />
                <ellipse cx="81" cy="128" rx="12" ry="14" class="{{ $fillFor('glutes') }}" />

                {{-- Бицепс бедра --}}
                <rect x="49" y="144" width="16" height="50" rx="7" class="{{ $fillFor('hamstrings') }}" />
                <rect x="75" y="144" width="16" height="50" rx="7" class="{{ $fillFor('hamstrings') }}" />

                {{-- Икры --}}
                <rect x="51" y="200" width="13" height="52" rx="6" class="{{ $fillFor('calves') }}" />
                <rect x="76" y="200" width="13" height="52" rx="6" class="{{ $fillFor('calves') }}" />
            </svg>
        </div>
    </div>

    {{-- Легенда --}}
    <div class="flex items-center gap-4 mt-3 text-xs text-slate-600 dark:text-slate-300">
        <span class="flex items-center gap-1.5">
            <span class="w-3 h-3 rounded-full bg-rose-500 inline-block"></span> Основная
        </span>
        <span class="flex items-center gap-1.5">
            <span class="w-3 h-3 rounded-full bg-amber-400 inline-block"></span> Второстепенная
        </span>
    </div>
</div>