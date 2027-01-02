@php
$rawStatus = session('status');
$statusMap = [
'profile-updated' => 'Профиль сохранён',
'password-updated' => 'Пароль успешно изменён',
'verification-link-sent' => 'Новая ссылка подтверждения отправлена на почту',
'watch-sync-queued' => 'Команда синхронизации поставлена в очередь для часов',
'watch-disconnected' => 'Часы отвязаны, API-ключ отозван',
'intervals-updated' => 'Настройки Intervals.icu сохранены',
'intervals-disconnected' => 'Интеграция с Intervals.icu отключена',
'passwords.sent' => 'Ссылка для сброса пароля отправлена на почту',
'passwords.reset' => 'Пароль успешно сброшен',
];

$message = $rawStatus ? ($statusMap[$rawStatus] ?? $rawStatus) : null;
if (! $message && request()->boolean('verified')) {
$message = 'Email успешно подтверждён';
} elseif (! $message && request()->boolean('watch_cancelled')) {
$message = 'Тренировка отменена с часов';
}

$isError = $message && (
str_starts_with($message, 'Ошибка') ||
str_starts_with($message, 'Укажите') ||
str_contains($message, 'был удалён')
);

$initialToast = $message ? ['message' => $message, 'type' => $isError ? 'error' : 'success'] : null;
@endphp

<div
    x-data="toastManager(@js($initialToast))"
    @toast.window="add($event.detail)"
    class="fixed top-4 right-4 sm:top-auto sm:bottom-6 sm:right-6 z-[95] flex flex-col gap-2 max-w-sm w-[calc(100%-2rem)] pointer-events-none">
    <template x-for="t in toasts" :key="t.id">
        <div
            x-show="t.visible"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 translate-y-2 sm:translate-y-3"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition ease-in duration-200"
            x-transition:leave-start="opacity-100 translate-y-0"
            x-transition:leave-end="opacity-0 translate-y-2"
            @click="dismiss(t.id)"
            class="pointer-events-auto cursor-pointer rounded-xl px-4 py-3 shadow-2xl border backdrop-blur-md flex items-center justify-between gap-3 text-sm font-semibold"
            :class="t.type === 'error'
                ? 'bg-red-950/90 border-red-500/40 text-red-200'
                : 'bg-zinc-900/95 border-emerald-500/45 text-emerald-300'">
            <div class="flex items-center gap-2.5 min-w-0">
                <span
                    class="w-2 h-2 rounded-full shrink-0"
                    :class="t.type === 'error' ? 'bg-red-400' : 'bg-emerald-400'"></span>
                <span class="leading-snug" x-text="t.message"></span>
            </div>
            <button type="button" class="bg-transparent border-0 text-zinc-400 hover:text-white p-0.5 cursor-pointer shrink-0">
                <x-icon name="x" :size="15" />
            </button>
        </div>
    </template>
</div>