<aside class="app-sidebar">
    <div>
        <a href="{{ route('dashboard') }}" class="side-brand">
            <img src="{{ asset('images/logo.svg') }}" alt="Logo">
            <span>FITNESS</span>
        </a>

        <nav class="side-nav">
            <a href="{{ route('dashboard') }}" class="side-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                <x-icon name="home" :size="18" /> Главная
            </a>
            <a href="{{ route('routines.index') }}" class="side-link {{ request()->routeIs('routines.*') ? 'active' : '' }}">
                <x-icon name="copy" :size="18" /> Шаблоны
            </a>
            <a href="{{ route('exercises.index') }}" class="side-link {{ request()->routeIs('exercises.*') ? 'active' : '' }}">
                <x-icon name="dumbbell" :size="18" /> Упражнения
            </a>
            <a href="{{ route('calendar.index') }}" class="side-link {{ request()->routeIs('calendar.*') ? 'active' : '' }}">
                <x-icon name="calendar" :size="18" /> Календарь
            </a>
        </nav>
    </div>

    <div class="side-user">
        <a href="{{ route('profile.edit') }}" class="flex items-center gap-2.5 no-underline text-inherit min-w-0">
            <x-avatar :user="Auth::user()" />
            <span class="text-sm font-bold truncate">{{ Auth::user()->name }}</span>
        </a>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="btn btn-dark btn-sm" title="Выйти">
                <x-icon name="logout" :size="16" />
            </button>
        </form>
    </div>
</aside>

{{-- Мобильная нижняя навигация --}}
<nav class="mobile-bar">
    <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'active' : '' }}">
        <x-icon name="home" :size="18" /> Главная
    </a>
    <a href="{{ route('routines.index') }}" class="{{ request()->routeIs('routines.*') ? 'active' : '' }}">
        <x-icon name="copy" :size="18" /> Шаблоны
    </a>
    <a href="{{ route('exercises.index') }}" class="{{ request()->routeIs('exercises.*') ? 'active' : '' }}">
        <x-icon name="dumbbell" :size="18" /> Упражнения
    </a>
    <a href="{{ route('calendar.index') }}" class="{{ request()->routeIs('calendar.*') ? 'active' : '' }}">
        <x-icon name="calendar" :size="18" /> Календарь
    </a>
    <a href="{{ route('profile.edit') }}" class="{{ request()->routeIs('profile.*') ? 'active' : '' }}">
        <x-icon name="user" :size="18" /> Профиль
    </a>
</nav>