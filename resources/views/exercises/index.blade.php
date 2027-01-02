<x-app-layout>
    <div
        class="page-wrap max-w-6xl"
        x-data="exerciseCatalog(@js($initialData), @js($filters), @js(route('exercises.index')), @js($routines))"
        @exercise-updated.window="syncUpdatedCard($event.detail)"
        @exercise-deleted.window="items = items.filter(i => i.key !== $event.detail.key); meta.total = Math.max(0, meta.total - 1);">

        <div class="page-head">
            <div class="row-gap">
                <h1 class="page-title mr-2">Упражнения (<span x-text="meta.total"></span>)</h1>

                <div class="inline-flex bg-zinc-900 border border-zinc-800 rounded-xl p-1 gap-1">
                    <button
                        type="button"
                        @click="filters.favorites = false; fetchList(1)"
                        class="btn btn-sm !rounded-lg"
                        :class="!filters.favorites ? 'btn-blue' : 'bg-transparent text-gray-400 hover:text-white'">
                        Все
                    </button>
                    <button
                        type="button"
                        @click="filters.favorites = true; fetchList(1)"
                        class="btn btn-sm !rounded-lg"
                        :class="filters.favorites ? 'btn-blue' : 'bg-transparent text-gray-400 hover:text-white'">
                        <x-icon name="star" :size="14" /> Избранное
                    </button>
                </div>
            </div>

            <div class="row-gap">
                <button type="button" @click="createModalOpen = true" class="btn btn-blue btn-sm">
                    <x-icon name="plus" :size="15" /> Своё упражнение
                </button>
            </div>
        </div>

        {{-- Панель живого поиска и фильтров --}}
        <div class="ex-filters">
            <div>
                <label class="f-label">Быстрый поиск (название, мышца, снаряд)</label>
                <input
                    type="text"
                    x-model="filters.q"
                    @input.debounce.350ms="fetchList(1)"
                    placeholder="Начните вводить: жим, присед, бицепс, гантели..."
                    class="f-input">
            </div>

            <div>
                <label class="f-label">Целевая мышца</label>
                <select x-model="filters.muscle" @change="fetchList(1)" class="f-select">
                    <option value="">Все мышцы</option>
                    @foreach($muscles as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="f-label">Снаряд / Инвентарь</label>
                <select x-model="filters.equipment" @change="fetchList(1)" class="f-select">
                    <option value="">Любой снаряд</option>
                    @foreach($equipments as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <button
                    type="button"
                    x-show="filters.q || filters.muscle || filters.equipment || filters.favorites"
                    @click="resetFilters()"
                    class="btn btn-gray">
                    Сбросить
                </button>
            </div>

            <div x-show="filters.muscle" x-cloak class="col-span-full">
                <label class="inline-flex items-center gap-1.5 text-xs text-gray-300 cursor-pointer">
                    <input type="checkbox" x-model="filters.secondary" @change="fetchList(1)">
                    Включать упражнения, где эта мышца работает как второстепенная
                </label>
            </div>
        </div>

        {{-- Сетка карточек --}}
        <div class="grid-cards transition-opacity" :class="loadingList ? 'opacity-50 pointer-events-none' : ''">
            <template x-for="(ex, idx) in items" :key="ex.key">
                <div class="contents">
                    <div
                        x-show="!filters.favorites && idx > 0 && !ex.is_favorite && items[idx - 1].is_favorite"
                        class="col-span-full border-t border-zinc-700 my-1"></div>

                    <div
                        @click="$dispatch('open-exercise-preview', { type: ex.exercise_type, id: ex.exercise_id })"
                        class="ex-card"
                        x-data="{ menuOpen: false }"
                        @click.outside="menuOpen = false"
                        :class="{ 'z-30': menuOpen }">

                        <div class="ex-thumb relative">
                            <button
                                type="button"
                                @click="toggleFavorite(ex, $event)"
                                class="absolute top-2 right-2 w-8 h-8 rounded-full bg-zinc-900/80 border border-zinc-700 inline-flex items-center justify-center cursor-pointer"
                                :class="ex.is_favorite ? 'text-amber-400' : 'text-zinc-400 hover:text-white'"
                                :style="ex.is_favorite ? 'fill: currentColor' : 'fill: none'"
                                title="В избранное">
                                <x-icon name="star" :size="16" />
                            </button>

                            <template x-if="ex.preview_url && /\.(mp4|webm)(\?.*)?$/i.test(ex.preview_url)">
                                <video :src="ex.preview_url" autoplay loop muted playsinline x-on:error="ex.preview_url = null"></video>
                            </template>
                            <template x-if="ex.preview_url && !/\.(mp4|webm)(\?.*)?$/i.test(ex.preview_url)">
                                <img :src="ex.preview_url" :alt="ex.name_ru" loading="lazy" referrerpolicy="no-referrer" x-on:error="ex.preview_url = null">
                            </template>
                            <template x-if="!ex.preview_url">
                                <span class="text-blue-600 font-extrabold text-4xl select-none" x-text="ex.name_ru.charAt(0).toUpperCase()"></span>
                            </template>
                        </div>

                        <div class="ex-body">
                            <div class="flex items-start justify-between gap-2 relative">
                                <div class="min-w-0">
                                    <h3 class="text-sm font-bold text-gray-900 mb-1 leading-snug" x-text="ex.name_ru"></h3>
                                    <p class="text-xs text-gray-500 mb-2.5" x-text="ex.name_en"></p>
                                </div>

                                <button
                                    type="button"
                                    @click.stop="menuOpen = !menuOpen"
                                    class="rt-dots -mr-1.5 -mt-1 shrink-0"
                                    title="Действия">
                                    <x-icon name="dots" :size="18" />
                                </button>

                                <div x-show="menuOpen" x-cloak @click.stop class="rt-menu !top-8 !right-0 !w-48">
                                    <button type="button" @click="menuOpen = false; openAddToRoutine(ex)">
                                        <x-icon name="plus" :size="15" /> Добавить в шаблон
                                    </button>
                                    <button type="button" @click="menuOpen = false; toggleFavorite(ex)">
                                        <x-icon name="star" :size="15" />
                                        <span x-text="ex.is_favorite ? 'Убрать из избранного' : 'В избранное'"></span>
                                    </button>
                                    <button type="button" @click="menuOpen = false; $dispatch('open-exercise-preview', { type: ex.exercise_type, id: ex.exercise_id, edit: true })">
                                        <x-icon name="replace" :size="15" /> Редактировать
                                    </button>
                                    <template x-if="ex.exercise_type === 'custom'">
                                        <button type="button" class="!text-red-400" @click="menuOpen = false; deleteCustomExercise(ex)">
                                            <x-icon name="trash" :size="15" /> Удалить
                                        </button>
                                    </template>
                                </div>
                            </div>

                            <div class="row-gap">
                                <span class="tag-muscle" x-text="ex.primary_muscle_label"></span>
                                <span class="tag-eq" x-text="ex.equipment_label"></span>
                            </div>
                        </div>
                    </div>
                </div>
            </template>

            <div x-show="!loadingList && items.length === 0" x-cloak class="panel col-span-full text-center text-gray-600 py-8">
                По вашему запросу упражнений не найдено.
            </div>
        </div>

        {{-- AJAX Пагинация --}}
        <div class="ex-pager" x-show="meta.last_page > 1">
            <div class="text-xs text-gray-600">
                Страница <strong x-text="meta.current_page"></strong> из <strong x-text="meta.last_page"></strong>
                (всего: <span x-text="meta.total"></span>)
            </div>

            <div class="row-gap">
                <button type="button" class="btn btn-gray btn-sm" :disabled="meta.current_page <= 1" @click="fetchList(meta.current_page - 1)">
                    <x-icon name="arrow-left" :size="16" />
                </button>

                <template x-for="(p, idx) in visiblePages()" :key="idx">
                    <span>
                        <template x-if="p === '...'">
                            <span class="px-1.5 text-gray-500">...</span>
                        </template>
                        <template x-if="p !== '...'">
                            <button type="button" class="btn btn-sm" :class="p === meta.current_page ? 'btn-blue' : 'btn-gray'" @click="fetchList(p)" x-text="p"></button>
                        </template>
                    </span>
                </template>

                <button type="button" class="btn btn-gray btn-sm" :disabled="meta.current_page >= meta.last_page" @click="fetchList(meta.current_page + 1)">
                    <x-icon name="arrow-right" :size="16" />
                </button>
            </div>

            <form @submit.prevent="jumpToPage()" class="row-gap">
                <label class="text-xs text-gray-600">Перейти:</label>
                <input type="number" min="1" :max="meta.last_page" x-model.number="targetPage" placeholder="№" class="f-input w-20 py-1.5 px-2">
                <button type="submit" class="btn btn-blue btn-sm">ОК</button>
            </form>
        </div>

        {{-- Модалка добавления в шаблон --}}
        <div x-show="routineModalOpen" x-cloak class="m-backdrop" @click.self="routineModalOpen = false">
            <div class="m-box m-box-xs">
                <div class="row-between mb-3">
                    <h3 class="text-base font-bold m-0">Добавить в шаблон</h3>
                    <button type="button" @click="routineModalOpen = false" class="bg-transparent border-0 text-gray-400 cursor-pointer"><x-icon name="x" :size="18" /></button>
                </div>
                <p class="text-xs text-gray-400 mb-3" x-text="targetExercise?.name"></p>
                <template x-if="routines.length === 0">
                    <p class="text-xs text-gray-400">Нет шаблонов. <a href="{{ route('routines.create') }}" class="link-blue text-xs">Создать</a></p>
                </template>
                <div class="stack-sm">
                    <template x-for="r in routines" :key="r.id">
                        <button type="button" @click="confirmAddToRoutine(r.id)" :disabled="addingToRoutine" class="btn btn-gray btn-full justify-between">
                            <span x-text="r.title"></span><x-icon name="plus" :size="15" />
                        </button>
                    </template>
                </div>
            </div>
        </div>

        {{-- Модалка создания своего упражнения --}}
        <div x-show="createModalOpen" x-cloak class="m-backdrop" @click.self="createModalOpen = false">
            <div class="m-box">
                <div class="row-between mb-3">
                    <h3 class="text-lg font-extrabold m-0">Новое личное упражнение</h3>
                    <button type="button" @click="createModalOpen = false" class="bg-transparent border-0 text-gray-400 cursor-pointer"><x-icon name="x" :size="20" /></button>
                </div>

                <form @submit.prevent="submitCustomExercise()" class="stack-md">
                    <div class="grid-2-eq">
                        <div><label class="f-label">Название на русском *</label><input type="text" x-model="customForm.name_ru" required class="f-input"></div>
                        <div><label class="f-label">Название на английском</label><input type="text" x-model="customForm.name_en" class="f-input"></div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                        <div><label class="f-label">Для часов</label><input type="text" x-model="customForm.short_name_ru" maxlength="40" class="f-input"></div>
                        <div><label class="f-label">Основная мышца *</label><select x-model="customForm.primary_muscle" class="f-select">@foreach($muscles as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
                        <div><label class="f-label">Снаряд *</label><select x-model="customForm.equipment" class="f-select">@foreach($equipments as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
                    </div>
                    <div>
                        <label class="f-label">Второстепенные мышцы</label>
                        <div class="row-gap">
                            @foreach($muscles as $key => $label)
                            <button
                                type="button"
                                @click="toggleSecondary(customForm.secondary_muscles, '{{ $key }}')"
                                class="btn btn-sm !py-1 !px-2.5"
                                :class="customForm.secondary_muscles.includes('{{ $key }}') ? 'btn-blue' : 'btn-gray'">
                                {{ $label }}
                            </button>
                            @endforeach
                        </div>
                    </div>
                    <div class="grid-2-eq">
                        <div><label class="f-label">Ссылка на GIF</label><input type="url" x-model="customForm.gif_url" placeholder="https://..." class="f-input"></div>
                        <div><label class="f-label">Ссылка на видео</label><input type="url" x-model="customForm.video_url" placeholder="https://..." class="f-input"></div>
                    </div>
                    <div><label class="f-label">Ссылки на изображения (с новой строки)</label><textarea x-model="customForm.images_text" rows="2" class="f-input"></textarea></div>
                    <div><label class="f-label">Техника выполнения (каждый шаг с новой строки)</label><textarea x-model="customForm.instructions_text" rows="4" class="f-input"></textarea></div>

                    <button type="submit" :disabled="creatingCustom" class="btn btn-blue btn-full mt-2" x-text="creatingCustom ? 'Создание...' : 'Создать упражнение'"></button>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>