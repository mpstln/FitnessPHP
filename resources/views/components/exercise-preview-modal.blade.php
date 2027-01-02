@php
$mLabels = \App\Models\Exercise::muscleLabels();
$eqLabels = \App\Models\Exercise::equipmentLabels();
@endphp
<div
    x-data="exercisePreviewModal()"
    @open-exercise-preview.window="show($event.detail)"
    @keydown.escape.window="if (open) close()"
    x-show="open"
    x-cloak
    class="m-backdrop !z-[70]"
    @click.self="close()">
    <div class="m-box">
        <div class="flex items-center justify-between gap-2 mb-2 relative" @click.outside="menuOpen = false">
            <div class="flex items-center gap-2">
                <template x-if="!loading && active">
                    <div class="relative">
                        <button type="button" @click="menuOpen = !menuOpen" class="m-close !static" title="Действия">
                            <x-icon name="dots" :size="18" />
                        </button>
                        <div x-show="menuOpen" x-cloak class="rt-menu !top-10 !right-0 !w-52">
                            <button type="button" @click="menuOpen = false; openAddToRoutine()">
                                <x-icon name="plus" :size="15" /> Добавить в шаблон
                            </button>
                            <button type="button" @click="menuOpen = false; toggleFavorite()">
                                <x-icon name="star" :size="15" />
                                <span x-text="active.is_favorite ? 'Убрать из избранного' : 'В избранное'"></span>
                            </button>
                            <button type="button" @click="menuOpen = false; editMode = !editMode">
                                <x-icon name="replace" :size="15" />
                                <span x-text="editMode ? 'Режим просмотра' : 'Редактировать'"></span>
                            </button>
                            <template x-if="active.exercise_type === 'custom'">
                                <button type="button" class="!text-red-400" @click="menuOpen = false; deleteCustomExercise()">
                                    <x-icon name="trash" :size="15" /> Удалить упражнение
                                </button>
                            </template>
                        </div>
                    </div>
                </template>
                <button type="button" class="m-close !static" @click="close()" title="Закрыть">
                    <x-icon name="x" :size="18" />
                </button>
            </div>
        </div>

        <div x-show="loading" class="py-10 text-center text-gray-600">Загрузка карточки...</div>

        <template x-if="!loading && active">
            <div>
                {{-- Режим просмотра --}}
                <div x-show="!editMode">
                    <h2 class="text-xl font-bold text-gray-900 mb-1.5" x-text="active.name_ru"></h2>
                    <p class="text-xs text-gray-600 mb-3">
                        <template x-if="active.name_en"><span>Оригинал: <strong x-text="active.name_en"></strong> &bull; </span></template>
                        На часах GT 4: <code x-text="active.short_name_ru"></code>
                    </p>
                    <div class="row-gap">
                        <span class="tag-muscle" x-text="'Основная: ' + active.primary_muscle_label"></span>
                        <span class="tag-eq" x-text="'Снаряд: ' + active.equipment_label"></span>
                    </div>
                    <div class="grid-2-asym mt-4">
                        <div>
                            <template x-if="active.video_url && /\.(mp4|webm)(\?.*)?$/i.test(active.video_url)">
                                <div class="media-card">
                                    <video
                                        :src="active.video_url"
                                        :poster="active.gif_url || (active.images?.[0] || '')"
                                        autoplay
                                        loop
                                        muted
                                        playsinline
                                        x-on:error="active.video_url = ''"></video>
                                </div>
                            </template>
                            <template x-if="(!active.video_url || !/\.(mp4|webm)(\?.*)?$/i.test(active.video_url)) && active.gif_url">
                                <div class="media-card"><img :src="active.gif_url" :alt="active.name_ru" referrerpolicy="no-referrer" x-on:error="active.gif_url = ''"></div>
                            </template>
                            <template x-if="(!active.video_url || !/\.(mp4|webm)(\?.*)?$/i.test(active.video_url)) && !active.gif_url && active.images && active.images.length > 0">
                                <div class="grid-2-eq">
                                    <template x-for="(img, idx) in active.images" :key="idx">
                                        <div class="media-card"><img :src="img" :alt="active.name_ru" referrerpolicy="no-referrer" x-on:error="active.images.splice(idx, 1)"></div>
                                    </template>
                                </div>
                            </template>
                            <template x-if="(!active.video_url || !/\.(mp4|webm)(\?.*)?$/i.test(active.video_url)) && !active.gif_url && (!active.images || active.images.length === 0)">
                                <div class="panel-sm text-center text-xs text-gray-500 py-10">Изображение или GIF не добавлены</div>
                            </template>
                            <template x-if="active.video_url && !/\.(mp4|webm)(\?.*)?$/i.test(active.video_url)">
                                <p class="mt-2.5"><a :href="active.video_url" target="_blank" rel="noopener" class="link-blue">Смотреть видео <x-icon name="external" :size="15" /></a></p>
                            </template>
                        </div>
                        <div class="panel-sm">
                            <div class="row-between mb-2">
                                <h3 class="text-sm font-bold text-gray-900 m-0">Карта мышц</h3>
                                <div class="inline-flex bg-zinc-900 border border-zinc-800 rounded-lg p-0.5 gap-0.5">
                                    <button type="button" @click="setGender('male')" class="w-7 h-6 rounded-md text-xs font-extrabold border-0 cursor-pointer" :class="gender === 'male' ? 'btn-blue' : 'bg-transparent text-gray-400 hover:text-white'">М</button>
                                    <button type="button" @click="setGender('female')" class="w-7 h-6 rounded-md text-xs font-extrabold border-0 cursor-pointer" :class="gender === 'female' ? 'btn-blue' : 'bg-transparent text-gray-400 hover:text-white'">Ж</button>
                                </div>
                            </div>
                            <div class="grid-2-eq text-center">
                                <div>
                                    <div class="text-xs text-gray-500 mb-0.5">Спереди</div>
                                    <div x-html="renderBodySvg('front')"></div>
                                </div>
                                <div>
                                    <div class="text-xs text-gray-500 mb-0.5">Сзади</div>
                                    <div x-html="renderBodySvg('back')"></div>
                                </div>
                            </div>
                            <div class="flex justify-center gap-3.5 mt-2 text-xs text-gray-700">
                                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-blue-600 inline-block"></span> Основная</span>
                                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-sky-400 inline-block"></span> Второстепенная</span>
                            </div>
                            <template x-if="active.secondary_muscles_labels">
                                <p class="text-xs text-gray-700 mt-2.5 border-t border-gray-200 pt-2"><strong>Дополнительно:</strong> <span x-text="active.secondary_muscles_labels"></span></p>
                            </template>
                        </div>
                    </div>
                    <template x-if="active.instructions_ru && active.instructions_ru.length > 0">
                        <div class="mt-5 border-t border-gray-200 pt-4">
                            <h3 class="text-base font-bold text-gray-900 mb-2.5">Техника выполнения</h3>
                            <ol class="list-decimal pl-5 leading-relaxed text-gray-800 text-sm space-y-1.5">
                                <template x-for="(step, idx) in active.instructions_ru" :key="idx">
                                    <li x-text="step"></li>
                                </template>
                            </ol>
                        </div>
                    </template>
                </div>
                {{-- Режим полного редактирования --}}
                <form x-show="editMode" x-cloak @submit.prevent="saveEdit()" class="stack-md">
                    <h3 class="text-lg font-extrabold text-gray-900 m-0">Редактирование упражнения (только для вас)</h3>
                    <div class="grid-2-eq">
                        <div>
                            <label class="f-label">Название на русском *</label>
                            <input type="text" x-model="editForm.name_ru" required class="f-input">
                        </div>
                        <div>
                            <label class="f-label">Название на английском</label>
                            <input type="text" x-model="editForm.name_en" class="f-input">
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                        <div>
                            <label class="f-label">Для часов GT 4 *</label>
                            <input type="text" x-model="editForm.short_name_ru" maxlength="40" required class="f-input">
                        </div>
                        <div>
                            <label class="f-label">Основная мышца *</label>
                            <select x-model="editForm.primary_muscle" class="f-select">
                                @foreach($mLabels as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="f-label">Снаряд *</label>
                            <select x-model="editForm.equipment" class="f-select">
                                @foreach($eqLabels as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="f-label">Второстепенные мышцы</label>
                        <div class="row-gap">
                            @foreach($mLabels as $key => $label)
                            <button
                                type="button"
                                @click="toggleSecondary(editForm.secondary_muscles, '{{ $key }}')"
                                class="btn btn-sm !py-1 !px-2.5"
                                :class="editForm.secondary_muscles.includes('{{ $key }}') ? 'btn-blue' : 'btn-gray'">
                                {{ $label }}
                            </button>
                            @endforeach
                        </div>
                    </div>
                    <div class="grid-2-eq">
                        <div>
                            <label class="f-label">Ссылка на GIF</label>
                            <input type="url" x-model="editForm.gif_url" placeholder="https://..." class="f-input">
                        </div>
                        <div>
                            <label class="f-label">Ссылка на видео</label>
                            <input type="url" x-model="editForm.video_url" placeholder="https://..." class="f-input">
                        </div>
                    </div>
                    <div>
                        <label class="f-label">Ссылки на изображения (с новой строки)</label>
                        <textarea x-model="editForm.images_text" rows="2" class="f-input"></textarea>
                    </div>
                    <div>
                        <label class="f-label">Техника выполнения (каждый шаг с новой строки)</label>
                        <textarea x-model="editForm.instructions_text" rows="4" class="f-input"></textarea>
                    </div>
                    <div class="flex justify-end gap-2.5 pt-2 border-t border-zinc-800">
                        <button type="button" @click="editMode = false" class="btn btn-gray">Отмена</button>
                        <button type="submit" :disabled="savingEdit" class="btn btn-blue" x-text="savingEdit ? 'Сохранение...' : 'Сохранить'"></button>
                    </div>
                </form>
            </div>
        </template>
    </div>

    {{-- Вложенная модалка выбора шаблона --}}
    <div x-show="routineModalOpen" x-cloak class="m-backdrop !z-[80]" @click.self="routineModalOpen = false">
        <div class="m-box m-box-xs">
            <div class="row-between mb-3">
                <h3 class="text-base font-bold m-0">Добавить в шаблон</h3>
                <button type="button" @click="routineModalOpen = false" class="bg-transparent border-0 text-gray-400 cursor-pointer">
                    <x-icon name="x" :size="18" />
                </button>
            </div>
            <p class="text-xs text-gray-400 mb-3" x-text="active?.name_ru"></p>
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
</div>