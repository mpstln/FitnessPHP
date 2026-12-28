@props([
'name',
'size' => 18,
])

<svg
    {{ $attributes->merge([
        'width' => $size,
        'height' => $size,
        'style' => 'display: inline-block; vertical-align: middle; flex-shrink: 0;',
    ]) }}
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round">
    @switch($name)
    @case('arrow-left')
    <path d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
    @break

    @case('arrow-right')
    <path d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
    @break

    @case('arrow-up')
    <path d="M4.5 10.5 12 3m0 0 7.5 7.5M12 3v18" />
    @break

    @case('arrow-down')
    <path d="M19.5 13.5 12 21m0 0-7.5-7.5M12 21V3" />
    @break

    @case('download')
    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3" />
    @break

    @case('dots')
    <circle cx="5" cy="12" r="1.5" fill="currentColor" stroke="none" />
    <circle cx="12" cy="12" r="1.5" fill="currentColor" stroke="none" />
    <circle cx="19" cy="12" r="1.5" fill="currentColor" stroke="none" />
    @break

    @case('star')
    <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2" fill="inherit" />
    @break

    @case('check')
    <path d="m4.5 12.75 6 6 9-13.5" />
    @break

    @case('x')
    <path d="M6 18 18 6M6 6l12 12" />
    @break

    @case('replace')
    <path d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
    @break

    @case('copy')
    <rect x="9" y="9" width="11" height="11" rx="2" />
    <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1" />
    @break

    @case('clock')
    <circle cx="12" cy="12" r="9" />
    <path d="M12 7v5l3 3" />
    @break

    @case('play')
    <polygon points="6 4 20 12 6 20 6 4" fill="currentColor" stroke="none" />
    @break

    @case('pause')
    <rect x="6" y="4" width="4" height="16" rx="1" fill="currentColor" stroke="none" />
    <rect x="14" y="4" width="4" height="16" rx="1" fill="currentColor" stroke="none" />
    @break

    @case('reorder')
    <path d="M7 15l5 5 5-5M7 9l5-5 5 5" />
    @break

    @case('plus')
    <path d="M12 4.5v15m7.5-7.5h-15" />
    @break

    @case('calendar')
    <rect x="3" y="4" width="18" height="18" rx="2" />
    <path d="M16 2v4M8 2v4M3 10h18" />
    @break

    @case('external')
    <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6M15 3h6v6M10 14 21 3" />
    @break

    @case('trash')
    <path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2m3 0v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6h14Z" />
    @break

    @case('home')
    <path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1v-9.5Z" />
    @break

    @case('dumbbell')
    <path d="M6.5 6.5v11M17.5 6.5v11M3 9v6M21 9v6M6.5 12h11" />
    @break

    @case('user')
    <circle cx="12" cy="8" r="4" />
    <path d="M4 20c1.5-4 14.5-4 16 0" />
    @break

    @case('logout')
    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9" />
    @break

    @endswitch
</svg>