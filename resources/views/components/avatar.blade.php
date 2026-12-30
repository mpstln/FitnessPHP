@props([
'user',
'size' => 'md',
])

@php
$sizeClasses = match ($size) {
'lg' => '!w-16 !h-16 !text-2xl',
'xl' => '!w-20 !h-20 !text-3xl',
default => '',
};
@endphp

<span {{ $attributes->merge(['class' => "avatar-circle overflow-hidden {$sizeClasses}"]) }}>
    @if(!empty($user?->avatar))
    <img src="{{ $user->avatar }}" alt="{{ $user->name }}" class="w-full h-full object-cover">
    @else
    {{ mb_strtoupper(mb_substr($user?->name ?? 'U', 0, 1)) }}
    @endif
</span>