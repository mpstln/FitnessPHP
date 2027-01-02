<?php

namespace App\Http\Controllers;

use App\Models\Exercise;
use App\Models\Routine;
use App\Models\RoutineExercise;
use App\Models\UserExercise;
use App\Models\UserExerciseOverride;
use App\Models\UserFavoriteExercise;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ExerciseController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        $userId = $request->user()->id;
        $search = trim((string) $request->input('q', ''));
        $muscle = (string) $request->input('muscle', '');
        $equipment = (string) $request->input('equipment', '');
        $includeSecondary = $request->boolean('secondary');
        $onlyFavorites = $request->boolean('favorites');

        $muscleLabels = Exercise::muscleLabels();
        $equipmentLabels = Exercise::equipmentLabels();

        $favoriteIds = UserFavoriteExercise::query()
            ->where('user_id', $userId)
            ->pluck('exercise_id');

        $paginator = Exercise::query()
            ->leftJoin('user_favorite_exercises as fav', function ($join) use ($userId) {
                $join->on('exercises.id', '=', 'fav.exercise_id')
                    ->where('fav.user_id', '=', $userId);
            })
            ->leftJoin('user_exercise_overrides as ov', function ($join) use ($userId) {
                $join->on('exercises.id', '=', 'ov.exercise_id')
                    ->where('ov.user_id', '=', $userId);
            })
            ->select([
                'exercises.id',
                'exercises.slug',
                'exercises.name_ru',
                'exercises.name_en',
                'exercises.equipment',
                'exercises.primary_muscle',
                'exercises.gif_url',
                'exercises.video_url',
                'exercises.images',
            ])
            ->selectRaw('CASE WHEN fav.id IS NOT NULL THEN 1 ELSE 0 END as is_fav')
            ->when($onlyFavorites, fn ($q) => $q->whereNotNull('fav.id'))
            ->when($search !== '', function ($query) use ($search, $muscleLabels, $equipmentLabels) {
                $words = preg_split('/\s+/u', mb_strtolower($search), -1, PREG_SPLIT_NO_EMPTY);

                foreach ($words as $word) {
                    $stem = $this->stemRussianWord($word);

                    $matchedMuscles = array_keys(array_filter(
                        $muscleLabels,
                        fn (string $label) => str_contains(mb_strtolower($label), $stem)
                    ));
                    $matchedEquipments = array_keys(array_filter(
                        $equipmentLabels,
                        fn (string $label) => str_contains(mb_strtolower($label), $stem)
                    ));

                    $query->where(function ($q) use ($word, $stem, $matchedMuscles, $matchedEquipments) {
                        $q->whereRaw('LOWER(COALESCE(ov.name_ru, exercises.name_ru)) LIKE ?', ["%{$stem}%"])
                            ->orWhereRaw('LOWER(COALESCE(ov.name_en, exercises.name_en)) LIKE ?', ["%{$word}%"]);

                        if (! empty($matchedMuscles)) {
                            $q->orWhereIn('exercises.primary_muscle', $matchedMuscles)
                                ->orWhereIn('ov.primary_muscle', $matchedMuscles);
                        }
                        if (! empty($matchedEquipments)) {
                            $q->orWhereIn('exercises.equipment', $matchedEquipments)
                                ->orWhereIn('ov.equipment', $matchedEquipments);
                        }
                    });
                }
            })
            ->when($muscle !== '', function ($query) use ($muscle, $includeSecondary) {
                $query->where(function ($q) use ($muscle, $includeSecondary) {
                    $q->whereRaw('COALESCE(ov.primary_muscle, exercises.primary_muscle) = ?', [$muscle]);
                    if ($includeSecondary) {
                        $q->orWhereJsonContains('exercises.secondary_muscles', $muscle)
                            ->orWhereJsonContains('ov.secondary_muscles', $muscle);
                    }
                });
            })
            ->when($equipment !== '', fn ($q) => $q->whereRaw('COALESCE(ov.equipment, exercises.equipment) = ?', [$equipment]))
            ->orderByDesc('is_fav')
            ->orderByRaw('COALESCE(ov.name_ru, exercises.name_ru) ASC')
            ->paginate(24)
            ->withQueryString();

        $ids = collect($paginator->items())->pluck('id');
        $overrides = UserExerciseOverride::query()
            ->where('user_id', $userId)
            ->whereIn('exercise_id', $ids)
            ->get()
            ->keyBy('exercise_id');

        $baseItems = collect($paginator->items())->map(function (Exercise $ex) use ($overrides, $favoriteIds, $muscleLabels, $equipmentLabels) {
            $ov = $overrides->get($ex->id);
            $pm = $ov?->primary_muscle ?: $ex->primary_muscle;
            $eq = $ov?->equipment ?: $ex->equipment;
            $vid = ($ov && ! empty($ov->video_url)) ? $ov->video_url : $ex->video_url;
            $gif = ($ov && ! empty($ov->gif_url)) ? $ov->gif_url : $ex->gif_url;
            $imgs = ($ov && ! empty($ov->images)) ? $ov->images : ($ex->images ?? []);
            $directVid = ($vid && preg_match('/\.(mp4|webm)(\?.*)?$/i', $vid)) ? $vid : null;

            return [
                'key' => 'base-'.$ex->id,
                'exercise_type' => 'base',
                'exercise_id' => $ex->id,
                'slug' => $ex->slug,
                'name_ru' => $ov?->name_ru ?: $ex->name_ru,
                'name_en' => $ov?->name_en ?: $ex->name_en,
                'primary_muscle' => $pm,
                'primary_muscle_label' => $muscleLabels[$pm] ?? $pm,
                'equipment' => $eq,
                'equipment_label' => $equipmentLabels[$eq] ?? $eq,
                'preview_url' => $directVid ?: ($gif ?: ($imgs[0] ?? null)),
                'is_favorite' => $favoriteIds->contains($ex->id),
            ];
        });

        // Личные упражнения пользователя (на 1-й странице, с учётом фильтров и избранного)
        $customItems = collect();
        if ($paginator->currentPage() === 1) {
            $customItems = UserExercise::query()
                ->where('user_id', $userId)
                ->when($onlyFavorites, fn ($q) => $q->where('is_favorite', true))
                ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search) {
                    $s = mb_strtolower($search);
                    $sub->whereRaw('LOWER(name) LIKE ?', ["%{$s}%"])
                        ->orWhereRaw('LOWER(COALESCE(name_en, "")) LIKE ?', ["%{$s}%"]);
                }))
                ->when($muscle !== '', function ($q) use ($muscle, $includeSecondary) {
                    $q->where(function ($sub) use ($muscle, $includeSecondary) {
                        $sub->where('primary_muscle', $muscle);
                        if ($includeSecondary) {
                            $sub->orWhereJsonContains('secondary_muscles', $muscle);
                        }
                    });
                })
                ->when($equipment !== '', fn ($q) => $q->where('equipment', $equipment))
                ->orderByDesc('is_favorite')
                ->latest()
                ->get()
                ->map(fn (UserExercise $u) => [
                    'key' => 'custom-'.$u->id,
                    'exercise_type' => 'custom',
                    'exercise_id' => $u->id,
                    'slug' => null,
                    'name_ru' => $u->name,
                    'name_en' => $u->name_en ?: 'Личное упражнение',
                    'primary_muscle' => $u->primary_muscle,
                    'primary_muscle_label' => $muscleLabels[$u->primary_muscle] ?? $u->primary_muscle,
                    'equipment' => $u->equipment,
                    'equipment_label' => $equipmentLabels[$u->equipment] ?? $u->equipment,
                    'preview_url' => $u->preview_url,
                    'is_favorite' => (bool) $u->is_favorite,
                ]);
        }

        // Объединяем так, чтобы избранные (и личные, и базовые) шли первыми
        $allItems = $customItems->concat($baseItems)
            ->sortByDesc(fn (array $item) => $item['is_favorite'] ? 1 : 0)
            ->values();

        $payload = [
            'items' => $allItems,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total() + $customItems->count(),
            ],
        ];

        if ($request->wantsJson()) {
            return response()->json($payload);
        }

        return view('exercises.index', [
            'initialData' => $payload,
            'muscles' => $muscleLabels,
            'equipments' => $equipmentLabels,
            'routines' => Routine::where('user_id', $userId)->orderBy('title')->get(['id', 'title']),
            'filters' => [
                'q' => $search,
                'muscle' => $muscle,
                'equipment' => $equipment,
                'secondary' => $includeSecondary,
                'favorites' => $onlyFavorites,
            ],
        ]);
    }

    public function showItem(Request $request, string $type, int $id): JsonResponse
    {
        abort_unless(in_array($type, ['base', 'custom'], true), 404);
        $userId = $request->user()->id;
        $muscleLabels = Exercise::muscleLabels();
        $equipmentLabels = Exercise::equipmentLabels();

        if ($type === 'custom') {
            $u = UserExercise::where('user_id', $userId)->findOrFail($id);
            $sec = $u->secondary_muscles ?? [];

            return response()->json([
                'key' => 'custom-'.$u->id,
                'exercise_type' => 'custom',
                'exercise_id' => $u->id,
                'name_ru' => $u->name,
                'name_en' => $u->name_en ?? '',
                'short_name_ru' => $u->short_name,
                'is_favorite' => (bool) $u->is_favorite,
                'primary_muscle' => $u->primary_muscle,
                'primary_muscle_label' => $muscleLabels[$u->primary_muscle] ?? $u->primary_muscle,
                'secondary_muscles' => $sec,
                'secondary_muscles_labels' => collect($sec)->map(fn ($m) => $muscleLabels[$m] ?? $m)->join(', '),
                'equipment' => $u->equipment,
                'equipment_label' => $equipmentLabels[$u->equipment] ?? $u->equipment,
                'gif_url' => $u->gif_url ?? '',
                'images' => $u->images ?? [],
                'video_url' => $u->video_url ?? '',
                'instructions_ru' => $u->instructions_ru ?? [],
            ]);
        }
        $ex = Exercise::findOrFail($id);
        $ov = UserExerciseOverride::where('user_id', $userId)->where('exercise_id', $ex->id)->first();
        $isFav = UserFavoriteExercise::where('user_id', $userId)->where('exercise_id', $ex->id)->exists();
        $pm = $ov?->primary_muscle ?: $ex->primary_muscle;
        $eq = $ov?->equipment ?: $ex->equipment;
        $sec = $ov && $ov->secondary_muscles !== null ? $ov->secondary_muscles : ($ex->secondary_muscles ?? []);
        $vid = $ov && $ov->video_url !== null ? $ov->video_url : $ex->video_url;
        $gif = $ov && $ov->gif_url !== null ? $ov->gif_url : $ex->gif_url;
        $imgs = $ov && $ov->images !== null ? $ov->images : ($ex->images ?? []);
        $directVid = ($vid && preg_match('/\.(mp4|webm)(\?.*)?$/i', $vid)) ? $vid : null;
        $instr = $ov && $ov->instructions_ru !== null ? $ov->instructions_ru : ($ex->instructions_ru ?? []);

        return response()->json([
            'key' => 'base-'.$ex->id,
            'exercise_type' => 'base',
            'exercise_id' => $ex->id,
            'slug' => $ex->slug,
            'name_ru' => $ov?->name_ru ?: $ex->name_ru,
            'name_en' => $ov?->name_en ?: $ex->name_en,
            'short_name_ru' => $ov?->short_name_ru ?: $ex->short_name_ru,
            'is_favorite' => $isFav,
            'primary_muscle' => $pm,
            'primary_muscle_label' => $muscleLabels[$pm] ?? $pm,
            'secondary_muscles' => $sec,
            'secondary_muscles_labels' => collect($sec)->map(fn ($m) => $muscleLabels[$m] ?? $m)->join(', '),
            'equipment' => $eq,
            'equipment_label' => $equipmentLabels[$eq] ?? $eq,
            'preview_url' => $directVid ?: ($gif ?: ($imgs[0] ?? null)),
            'gif_url' => $gif,
            'images' => $imgs,
            'video_url' => $vid,
            'instructions_ru' => $instr,
        ]);
    }

    public function updateItem(Request $request, string $type, int $id): JsonResponse
    {
        abort_unless(in_array($type, ['base', 'custom'], true), 404);
        $userId = $request->user()->id;
        $validated = $request->validate([
            'name_ru' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'short_name_ru' => ['required', 'string', 'max:40'],
            'primary_muscle' => ['required', 'string', 'max:50'],
            'secondary_muscles' => ['nullable', 'array'],
            'equipment' => ['required', 'string', 'max:50'],
            'gif_url' => ['nullable', 'url', 'max:500'],
            'video_url' => ['nullable', 'url', 'max:500'],
            'images' => ['nullable', 'array'],
            'instructions_ru' => ['nullable', 'array'],
        ]);
        $payload = [
            'name_en' => $validated['name_en'] ?? null,
            'primary_muscle' => $validated['primary_muscle'],
            'secondary_muscles' => array_values($validated['secondary_muscles'] ?? []),
            'equipment' => $validated['equipment'],
            'gif_url' => $validated['gif_url'] ?: null,
            'video_url' => $validated['video_url'] ?: null,
            'images' => array_values(array_filter($validated['images'] ?? [])),
            'instructions_ru' => array_values(array_filter($validated['instructions_ru'] ?? [])),
        ];
        if ($type === 'custom') {
            $u = UserExercise::where('user_id', $userId)->findOrFail($id);
            $u->update(array_merge($payload, [
                'name' => $validated['name_ru'],
                'short_name' => $validated['short_name_ru'],
            ]));
        } else {
            Exercise::findOrFail($id);
            UserExerciseOverride::updateOrCreate(
                ['user_id' => $userId, 'exercise_id' => $id],
                array_merge($payload, [
                    'name_ru' => $validated['name_ru'],
                    'short_name_ru' => $validated['short_name_ru'],
                ])
            );
        }

        return $this->showItem($request, $type, $id);
    }

    public function storeCustom(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name_ru' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'short_name_ru' => ['nullable', 'string', 'max:40'],
            'primary_muscle' => ['required', 'string', 'max:50'],
            'secondary_muscles' => ['nullable', 'array'],
            'equipment' => ['required', 'string', 'max:50'],
            'gif_url' => ['nullable', 'url', 'max:500'],
            'video_url' => ['nullable', 'url', 'max:500'],
            'images' => ['nullable', 'array'],
            'instructions_ru' => ['nullable', 'array'],
        ]);
        $shortName = trim((string) ($validated['short_name_ru'] ?? '')) ?: mb_substr($validated['name_ru'], 0, 24);
        $muscleLabels = Exercise::muscleLabels();
        $equipmentLabels = Exercise::equipmentLabels();
        $u = UserExercise::create([
            'user_id' => $request->user()->id,
            'name' => $validated['name_ru'],
            'name_en' => $validated['name_en'] ?? null,
            'short_name' => $shortName,
            'primary_muscle' => $validated['primary_muscle'],
            'secondary_muscles' => array_values($validated['secondary_muscles'] ?? []),
            'equipment' => $validated['equipment'],
            'gif_url' => $validated['gif_url'] ?? null,
            'video_url' => $validated['video_url'] ?? null,
            'images' => array_values(array_filter($validated['images'] ?? [])),
            'instructions_ru' => array_values(array_filter($validated['instructions_ru'] ?? [])),
        ]);

        return response()->json([
            'key' => 'custom-'.$u->id,
            'exercise_type' => 'custom',
            'exercise_id' => $u->id,
            'slug' => null,
            'name_ru' => $u->name,
            'name_en' => $u->name_en ?: 'Личное упражнение',
            'primary_muscle' => $u->primary_muscle,
            'primary_muscle_label' => $muscleLabels[$u->primary_muscle] ?? $u->primary_muscle,
            'equipment' => $u->equipment,
            'equipment_label' => $equipmentLabels[$u->equipment] ?? $u->equipment,
            'preview_url' => $u->preview_url,
            'is_favorite' => false,
        ]);
    }

    public function destroyCustom(Request $request, UserExercise $userExercise): JsonResponse
    {
        abort_if($userExercise->user_id !== $request->user()->id, 403);

        RoutineExercise::query()
            ->where('exerciseable_type', UserExercise::class)
            ->where('exerciseable_id', $userExercise->id)
            ->delete();

        $userExercise->delete();

        return response()->json(['deleted' => true]);
    }

    public function toggleFavorite(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'exercise_type' => ['required', 'in:base,custom'],
            'exercise_id' => ['required', 'integer'],
        ]);
        $userId = $request->user()->id;
        if ($validated['exercise_type'] === 'custom') {
            $u = UserExercise::where('user_id', $userId)->findOrFail($validated['exercise_id']);
            $u->update(['is_favorite' => ! $u->is_favorite]);

            return response()->json(['is_favorite' => (bool) $u->is_favorite]);
        }
        $existing = UserFavoriteExercise::where('user_id', $userId)
            ->where('exercise_id', $validated['exercise_id'])
            ->first();
        if ($existing) {
            $existing->delete();
            $isFavorite = false;
        } else {
            UserFavoriteExercise::create([
                'user_id' => $userId,
                'exercise_id' => $validated['exercise_id'],
            ]);
            $isFavorite = true;
        }

        return response()->json(['is_favorite' => $isFavorite]);
    }

    public function addToRoutine(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'routine_id' => ['required', 'integer'],
            'exercise_type' => ['required', 'in:base,custom'],
            'exercise_id' => ['required', 'integer'],
        ]);
        $userId = $request->user()->id;
        $routine = Routine::where('user_id', $userId)->findOrFail($validated['routine_id']);
        if ($validated['exercise_type'] === 'custom') {
            $ex = UserExercise::where('user_id', $userId)->findOrFail($validated['exercise_id']);
            $morphType = UserExercise::class;
            $pm = $ex->primary_muscle;
        } else {
            $ex = Exercise::findOrFail($validated['exercise_id']);
            $ov = UserExerciseOverride::where('user_id', $userId)->where('exercise_id', $ex->id)->first();
            $morphType = Exercise::class;
            $pm = $ov?->primary_muscle ?: $ex->primary_muscle;
        }
        $nextOrder = ((int) $routine->items()->max('sort_order')) + 1;
        $routine->items()->create([
            'exerciseable_type' => $morphType,
            'exerciseable_id' => $ex->id,
            'sort_order' => $nextOrder,
            'metric_type' => $pm === 'cardio' ? 'time_distance' : 'weight_reps',
            'target_sets' => 3,
            'target_reps' => '10',
            'rest_seconds' => 90,
            'sets' => [
                ['weight' => 20, 'reps' => 10, 'duration' => '01:00', 'distance' => 1.0, 'completed' => false],
                ['weight' => 20, 'reps' => 10, 'duration' => '01:00', 'distance' => 1.0, 'completed' => false],
                ['weight' => 20, 'reps' => 10, 'duration' => '01:00', 'distance' => 1.0, 'completed' => false],
            ],
        ]);

        return response()->json(['message' => "Добавлено в «{$routine->title}»"]);
    }

    public function show(Exercise $exercise): View
    {
        return view('exercises.show', [
            'exercise' => $exercise,
            'muscles' => Exercise::muscleLabels(),
        ]);
    }

    public function update(Request $request, Exercise $exercise): RedirectResponse
    {
        $validated = $request->validate([
            'name_ru' => ['required', 'string', 'max:255'],
            'short_name_ru' => ['required', 'string', 'max:40'],
        ]);
        UserExerciseOverride::updateOrCreate(
            ['user_id' => $request->user()->id, 'exercise_id' => $exercise->id],
            ['name_ru' => $validated['name_ru'], 'short_name_ru' => $validated['short_name_ru']]
        );

        return back()->with('status', 'Личное название упражнения сохранено');
    }

    private function stemRussianWord(string $word): string
    {
        if (mb_strlen($word) <= 3) {
            return $word;
        }
        $stem = preg_replace(
            '/(ами|ями|ого|его|ому|ему|ыми|ими|иях|иям|ием|ая|яя|ое|ее|ые|ие|ой|ей|ый|ий|ую|юю|ом|ем|ах|ях|ов|ев|ия|ье|ья|ии|ам|ям|у|ю|а|я|ы|и|е|о|ь)$/u',
            '',
            $word
        );

        return mb_strlen((string) $stem) >= 3 ? (string) $stem : $word;
    }
}
