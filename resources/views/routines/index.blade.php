<x-app-layout>
    <div class="page-wrap-narrow">
        <div class="page-head">
            <h1 class="page-title">Мои шаблоны тренировок</h1>
            <a href="{{ route('routines.create') }}" class="btn btn-green btn-pill">
                <x-icon name="plus" :size="16" /> Создать шаблон
            </a>
        </div>

        @if(session('status'))
        <div class="alert-ok">{{ session('status') }}</div>
        @endif

        <div class="stack-md">
            @forelse($routines as $routine)
            <div class="panel mb-0 row-between">
                <a href="{{ route('routines.edit', $routine) }}" class="flex-1 min-w-0 no-underline text-inherit group">
                    <div class="text-base font-bold text-gray-900 group-hover:text-sky-400 transition-colors">
                        {{ $routine->title }}
                    </div>
                    <div class="text-xs text-gray-500 mt-1">
                        Упражнений: {{ $routine->items_count }}
                    </div>
                </a>

                <form method="POST" action="{{ route('routines.destroy', $routine) }}" onsubmit="return confirm('Удалить этот шаблон?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-red btn-sm">Удалить</button>
                </form>
            </div>
            @empty
            <div class="panel text-center text-gray-500 py-8">
                У вас пока нет ни одного шаблона. Нажмите «Создать шаблон».
            </div>
            @endforelse
        </div>
    </div>
</x-app-layout>