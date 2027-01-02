<x-app-layout>
    <div
        class="rt-page"
        x-data="routineEditor(
            @js($initialState),
            @js($muscles),
            @js($equipments),
            @js($routine ? route('routines.update', $routine) : route('routines.store')),
            @js($routine ? 'PUT' : 'POST'),
            @js(route('routines.exercises.search')),
            @js(route('routines.exercises.custom'))
        )"
        @click="openMenuUid=null">

        <div class="rt-topbar">
            <div class="rt-topbar-in">
                <div class="flex items-center gap-2.5 flex-1">
                    <a href="{{ route('routines.index') }}" class="text-zinc-200 p-1.5 inline-flex items-center" title="К списку шаблонов">
                        <x-icon name="arrow-left" :size="20" />
                    </a>
                    <input type="text" x-model="title" placeholder="Название тренировки" class="rt-title">
                </div>

                <div class="row-gap">
                    <button type="button" @click="saveRoutine(false)" :disabled="saving" class="btn btn-dark btn-pill">
                        Сохранить
                    </button>
                    <button type="button" @click="saveRoutine(true)" :disabled="saving" class="btn btn-green-bright btn-pill">
                        <x-icon name="play" :size="14" /> Начать
                    </button>
                </div>
            </div>
        </div>

        <div class="rt-grid">
            <div>
                <template x-for="(item, idx) in items" :key="item.uid">
                    <div class="rt-card" draggable="true" @dragstart="dragIndex=idx" @dragover.prevent @drop="moveItem(dragIndex,idx)">
                        <div class="rt-head" @click="item.expanded=!item.expanded">
                            <div class="rt-thumb" @click.stop="$dispatch('open-exercise-preview', { type: item.exercise_type, id: item.exercise_id })" title="Техника выполнения">
                                <template x-if="item.preview_url && /\.(mp4|webm)(\?.*)?$/i.test(item.preview_url)"><video :src="item.preview_url" autoplay loop muted playsinline x-on:error="item.preview_url = null"></video></template>
                                <template x-if="item.preview_url && !/\.(mp4|webm)(\?.*)?$/i.test(item.preview_url)"><img :src="item.preview_url" :alt="item.name" referrerpolicy="no-referrer" x-on:error="item.preview_url = null"></template>
                                <template x-if="!item.preview_url"><span class="text-blue-600 font-extrabold text-lg" x-text="item.name.charAt(0).toUpperCase()"></span></template>
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="text-base font-semibold text-zinc-100 hover:text-sky-400 transition-colors inline-block" @click.stop="$dispatch('open-exercise-preview', { type: item.exercise_type, id: item.exercise_id })" x-text="item.name"></div>
                                <div class="text-xs text-gray-400 mt-0.5">
                                    <span x-text="completedCount(item)+' / '+item.sets.length"></span>
                                    <span x-show="item.rest_seconds>0" x-text="' • Отдых '+formatSeconds(item.rest_seconds)"></span>
                                    <span x-show="item.feeling" x-text="' • '+feelingLabel(item.feeling)"></span>
                                </div>
                            </div>
                            <button type="button" class="rt-dots" @click.stop="openMenuUid=(openMenuUid===item.uid?null:item.uid)">
                                <x-icon name="dots" :size="20" />
                            </button>
                        </div>

                        <div x-show="openMenuUid===item.uid" x-cloak class="rt-menu" @click.stop>
                            <button type="button" @click="openPicker(idx);openMenuUid=null">
                                <x-icon name="replace" :size="16" /> Заменить упражнение
                            </button>
                            <button type="button" @click="duplicateItem(idx);openMenuUid=null">
                                <x-icon name="copy" :size="16" /> Копировать
                            </button>
                            <button type="button" @click="restModalIndex=idx;openMenuUid=null">
                                <x-icon name="clock" :size="16" /> Отдых (<span x-text="formatSeconds(item.rest_seconds)"></span>)
                            </button>
                            <button type="button" @click="reorderMode=!reorderMode;openMenuUid=null">
                                <x-icon name="reorder" :size="16" /> Переупорядочить
                            </button>
                            <button type="button" class="!text-red-400" @click="removeItem(idx);openMenuUid=null">
                                <x-icon name="trash" :size="16" /> Удалить упражнение
                            </button>
                        </div>

                        <div x-show="reorderMode" x-cloak class="row-gap mt-2.5">
                            <button type="button" class="rt-pill" :disabled="idx===0" @click="moveItem(idx,idx-1)">
                                <x-icon name="arrow-up" :size="14" /> Выше
                            </button>
                            <button type="button" class="rt-pill" :disabled="idx===items.length-1" @click="moveItem(idx,idx+1)">
                                <x-icon name="arrow-down" :size="14" /> Ниже
                            </button>
                            <button type="button" class="rt-pill rt-pill-g" @click="reorderMode=false">Готово</button>
                        </div>

                        <div x-show="item.expanded" x-cloak>
                            <div class="rt-pills">
                                <button type="button" class="rt-pill rt-pill-g" @click="openPicker(idx)">Заменить</button>
                                <select x-model="item.metric_type" class="rt-pill">
                                    <option value="weight_reps">Метрика: Вес и счёт</option>
                                    <option value="time_distance">Метрика: Время и расстояние</option>
                                    <option value="reps_only">Метрика: Только счёт</option>
                                    <option value="duration">Метрика: Длительность</option>
                                </select>
                                <select x-model="item.feeling" class="rt-pill" :class="item.feeling?'rt-pill-on':''">
                                    <option value="">Ощущение: не выбрано</option>
                                    <option value="easy">Ощущение: Легко</option>
                                    <option value="normal">Ощущение: Нормально</option>
                                    <option value="hard">Ощущение: Тяжело</option>
                                </select>
                            </div>

                            <input type="text" x-model="item.notes" placeholder="Нажмите для заметки..." class="rt-note">

                            <table class="rt-tbl">
                                <thead>
                                    <tr>
                                        <th class="w-11">Сеты</th>
                                        <th x-show="item.metric_type==='weight_reps'">кг</th>
                                        <th x-show="item.metric_type==='weight_reps'||item.metric_type==='reps_only'">Повт.</th>
                                        <th x-show="item.metric_type==='time_distance'||item.metric_type==='duration'">Время</th>
                                        <th x-show="item.metric_type==='time_distance'">Км</th>
                                        <th class="w-14">Готово</th>
                                        <th class="w-8"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <template x-for="(set, sIdx) in item.sets" :key="sIdx">
                                        <tr>
                                            <td class="text-center"><span class="rt-num" x-text="sIdx+1"></span></td>
                                            <td x-show="item.metric_type==='weight_reps'" class="text-center">
                                                <div class="inline-flex items-center justify-center gap-1">
                                                    <input type="number" step="0.5" min="0" x-model.number="set.weight" class="rt-in">
                                                    <div class="fill-arrows" x-show="item.sets.length > 1">
                                                        <button type="button" x-show="sIdx > 0" @click="fillField(item, sIdx, 'weight', 'up')" title="Заполнить вес вверх"><x-icon name="arrow-up" :size="10" /></button>
                                                        <button type="button" x-show="sIdx < item.sets.length - 1" @click="fillField(item, sIdx, 'weight', 'down')" title="Заполнить вес вниз"><x-icon name="arrow-down" :size="10" /></button>
                                                    </div>
                                                </div>
                                            </td>
                                            <td x-show="item.metric_type==='weight_reps'||item.metric_type==='reps_only'" class="text-center">
                                                <div class="inline-flex items-center justify-center gap-1">
                                                    <input type="number" step="1" min="0" x-model.number="set.reps" class="rt-in">
                                                    <div class="fill-arrows" x-show="item.sets.length > 1">
                                                        <button type="button" x-show="sIdx > 0" @click="fillField(item, sIdx, 'reps', 'up')" title="Заполнить повторения вверх"><x-icon name="arrow-up" :size="10" /></button>
                                                        <button type="button" x-show="sIdx < item.sets.length - 1" @click="fillField(item, sIdx, 'reps', 'down')" title="Заполнить повторения вниз"><x-icon name="arrow-down" :size="10" /></button>
                                                    </div>
                                                </div>
                                            </td>
                                            <td x-show="item.metric_type==='time_distance'||item.metric_type==='duration'" class="text-center">
                                                <div class="inline-flex items-center justify-center gap-1">
                                                    <input type="text" x-model="set.duration" placeholder="10:00" class="rt-in">
                                                    <div class="fill-arrows" x-show="item.sets.length > 1">
                                                        <button type="button" x-show="sIdx > 0" @click="fillField(item, sIdx, 'duration', 'up')" title="Заполнить время вверх"><x-icon name="arrow-up" :size="10" /></button>
                                                        <button type="button" x-show="sIdx < item.sets.length - 1" @click="fillField(item, sIdx, 'duration', 'down')" title="Заполнить время вниз"><x-icon name="arrow-down" :size="10" /></button>
                                                    </div>
                                                </div>
                                            </td>
                                            <td x-show="item.metric_type==='time_distance'" class="text-center">
                                                <div class="inline-flex items-center justify-center gap-1">
                                                    <input type="number" step="0.1" min="0" x-model.number="set.distance" class="rt-in">
                                                    <div class="fill-arrows" x-show="item.sets.length > 1">
                                                        <button type="button" x-show="sIdx > 0" @click="fillField(item, sIdx, 'distance', 'up')" title="Заполнить расстояние вверх"><x-icon name="arrow-up" :size="10" /></button>
                                                        <button type="button" x-show="sIdx < item.sets.length - 1" @click="fillField(item, sIdx, 'distance', 'down')" title="Заполнить расстояние вниз"><x-icon name="arrow-down" :size="10" /></button>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="text-center">
                                                <button type="button" class="rt-chk" :class="set.completed?'done':''" @click="set.completed=!set.completed">
                                                    <x-icon name="check" :size="16" />
                                                </button>
                                            </td>
                                            <td class="text-center">
                                                <button type="button" x-show="item.sets.length>1" @click="removeSet(item,sIdx)" class="bg-transparent border-0 text-zinc-500 cursor-pointer inline-flex items-center">
                                                    <x-icon name="x" :size="16" />
                                                </button>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                            <button type="button" class="rt-addset" @click="addSet(item)">
                                <x-icon name="plus" :size="15" /> Новый подход
                            </button>
                        </div>
                    </div>
                </template>

                <button type="button" @click="openPicker(null)" class="dark-add-ex">
                    <x-icon name="plus" :size="16" /> Добавить упражнение
                </button>
            </div>

            <div class="rt-side">
                <div class="row-between mb-3">
                    <h3 class="text-sm font-bold m-0">Сводка шаблона</h3>
                    <div class="inline-flex bg-zinc-800 rounded-md p-0.5 gap-0.5">
                        <button type="button" @click="setGender('male')" class="w-6 h-5 rounded text-xs font-extrabold border-0 cursor-pointer" :class="gender==='male'?'bg-green-400 text-green-950':'bg-transparent text-zinc-400'">М</button>
                        <button type="button" @click="setGender('female')" class="w-6 h-5 rounded text-xs font-extrabold border-0 cursor-pointer" :class="gender==='female'?'bg-green-400 text-green-950':'bg-transparent text-zinc-400'">Ж</button>
                    </div>
                </div>

                <div class="grid-2-eq bg-zinc-900 rounded-xl p-2.5 text-center">
                    <div>
                        <div class="text-xs text-zinc-500 mb-0.5">Спереди</div>
                        <div x-html="renderCombinedBody('front')"></div>
                    </div>
                    <div>
                        <div class="text-xs text-zinc-500 mb-0.5">Сзади</div>
                        <div x-html="renderCombinedBody('back')"></div>
                    </div>
                </div>

                <div class="mt-4">
                    <h4 class="text-xs font-semibold text-zinc-400 mb-2 text-center">Роза нагрузки (подходы по мышцам)</h4>
                    <div class="relative h-60 w-full">
                        <canvas id="muscleRadarChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        {{-- Модалка выбора / замены упражнения --}}
        <div x-show="pickerOpen" x-cloak class="m-backdrop-dark" @click.self="pickerOpen=false">
            <div class="m-box-dark">
                <div class="row-between mb-3">
                    <h3 class="text-base font-bold m-0" x-text="replaceIndex!==null?'Заменить упражнение':'Выбор упражнения'"></h3>
                    <button type="button" @click="pickerOpen=false" class="bg-transparent border-0 text-gray-400 cursor-pointer inline-flex items-center">
                        <x-icon name="x" :size="20" />
                    </button>
                </div>
                <div class="inline-flex bg-zinc-900 border border-zinc-800 rounded-xl p-1 gap-1 mb-3">
                    <button
                        type="button"
                        @click="pickerTab = 'all'; searchExercises()"
                        class="btn btn-sm !rounded-lg"
                        :class="pickerTab === 'all' ? 'btn-blue' : 'bg-transparent text-gray-400 hover:text-white'">
                        Все упражнения
                    </button>
                    <button
                        type="button"
                        @click="pickerTab = 'favorites'; searchExercises()"
                        class="btn btn-sm !rounded-lg"
                        :class="pickerTab === 'favorites' ? 'btn-blue' : 'bg-transparent text-gray-400 hover:text-white'">
                        <x-icon name="star" :size="14" /> Избранное
                    </button>
                </div>
                <div class="grid grid-cols-[1.4fr_1fr] gap-2 mb-3">
                    <input type="text" x-model="pickerQuery" @input.debounce.300ms="searchExercises()" placeholder="Поиск..." class="dark-in">
                    <select x-model="pickerMuscle" @change="searchExercises()" class="dark-in">
                        <option value="">Все мышцы</option>
                        @foreach($muscles as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="max-h-64 overflow-y-auto grid gap-1.5 mb-3.5">
                    <template x-for="(ex, pIdx) in pickerResults" :key="ex.exercise_type+'-'+ex.exercise_id">
                        <div class="grid gap-1.5">
                            <div
                                x-show="pickerTab === 'all' && pIdx > 0 && !ex.is_favorite && pickerResults[pIdx - 1].is_favorite"
                                class="border-t border-zinc-700 my-1"></div>

                            <button type="button" @click="selectExercise(ex)" class="flex items-center gap-2.5 bg-zinc-800 border border-zinc-700 rounded-lg p-2 text-white text-left cursor-pointer hover:border-zinc-500">
                                <div class="rt-thumb w-9 h-9">
                                    <template x-if="ex.preview_url && /\.(mp4|webm)(\?.*)?$/i.test(ex.preview_url)"><video :src="ex.preview_url" autoplay loop muted playsinline x-on:error="ex.preview_url = null"></video></template>
                                    <template x-if="ex.preview_url && !/\.(mp4|webm)(\?.*)?$/i.test(ex.preview_url)"><img :src="ex.preview_url" referrerpolicy="no-referrer" x-on:error="ex.preview_url = null"></template>
                                    <template x-if="!ex.preview_url"><span class="text-blue-600 font-extrabold" x-text="ex.name.charAt(0)"></span></template>
                                </div>
                                <div class="flex-1 min-w-0">
                                    <div class="text-xs font-semibold truncate" x-text="ex.name"></div>
                                    <div class="text-[11px] text-gray-400" x-text="muscleLabels[ex.primary_muscle]||ex.primary_muscle"></div>
                                </div>
                                <span x-show="ex.is_favorite" class="text-amber-400 pr-1" style="fill: currentColor">
                                    <x-icon name="star" :size="14" />
                                </span>
                            </button>
                        </div>
                    </template>
                </div>

                <div class="border-t border-zinc-700 pt-3">
                    <div class="text-xs font-bold text-green-400 mb-2"><x-icon name="plus" :size="14" /> Создать своё упражнение</div>
                    <div class="grid grid-cols-[1.3fr_1fr_1fr_auto] gap-1.5">
                        <input type="text" x-model="customForm.name" placeholder="Название" class="dark-in !py-1.5 !text-xs">
                        <select x-model="customForm.primary_muscle" class="dark-in !py-1.5 !text-xs">
                            @foreach($muscles as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <select x-model="customForm.equipment" class="dark-in !py-1.5 !text-xs">
                            @foreach($equipments as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <button type="button" @click="createCustomExercise()" class="btn btn-green btn-sm">ОК</button>
                    </div>
                </div>
            </div>
        </div>

        {{-- Модалка таймера отдыха --}}
        <div x-show="restModalIndex!==null" x-cloak class="m-backdrop-dark" @click.self="restModalIndex=null">
            <div class="m-box-dark m-box-xs">
                <h3 class="text-sm font-bold mb-3">Таймер отдыха</h3>
                <div class="grid grid-cols-3 gap-2">
                    <template x-for="sec in (new Array(0, 30, 60, 90, 120, 180, 240, 300))" :key="sec">
                        <button type="button" @click="items[restModalIndex].rest_seconds=sec;restModalIndex=null" class="rt-pill justify-center py-2.5" x-text="sec===0?'Выкл':formatSeconds(sec)"></button>
                    </template>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>