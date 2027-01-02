<?php

namespace App\Http\Controllers;

use App\Models\Exercise;
use App\Models\Routine;
use App\Models\UserExercise;
use App\Models\UserExerciseOverride;
use App\Models\UserFavoriteExercise;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class RoutineController extends Controller
{
    public function index(Request $request): View
    {
        $routines = Routine::query()
            ->where('user_id', $request->user()->id)
            ->withCount('items')
            ->latest()
            ->get();

        return view('routines.index', [
            'routines' => $routines,
        ]);
    }

    public function create(): View
    {
        return view('routines.editor', [
            'routine' => null,
            'initialState' => [
                'id' => null,
                'title' => 'Новая тренировка',
                'items' => [],
            ],
            'muscles' => Exercise::muscleLabels(),
            'equipments' => Exercise::equipmentLabels(),
        ]);
    }

    public function edit(Request $request, Routine $routine): View
    {
        abort_if($routine->user_id !== $request->user()->id, 403);

        $routine->load('items.exerciseable');

        $baseIds = $routine->items
            ->where('exerciseable_type', Exercise::class)
            ->pluck('exerciseable_id');

        $overrides = UserExerciseOverride::query()
            ->where('user_id', $request->user()->id)
            ->whereIn('exercise_id', $baseIds)
            ->get()
            ->keyBy('exercise_id');

        $items = $routine->items->map(function ($item) use ($overrides) {
            $ex = $item->exerciseable;
            $isCustom = $ex instanceof UserExercise;
            $resolved = $isCustom ? null : UserExerciseOverride::resolveFor($ex, $overrides->get($ex->id));

            return [
                'uid' => (string) Str::uuid(),
                'exercise_type' => $isCustom ? 'custom' : 'base',
                'exercise_id' => $ex->id,
                'name' => $isCustom ? $ex->name : $resolved['name_ru'],
                'preview_url' => $isCustom ? $ex->preview_url : $resolved['preview_url'],
                'primary_muscle' => $isCustom ? $ex->primary_muscle : $resolved['primary_muscle'],
                'secondary_muscles' => $isCustom ? ($ex->secondary_muscles ?? []) : $resolved['secondary_muscles'],
                'metric_type' => $item->metric_type ?? 'weight_reps',
                'feeling' => $item->feeling,
                'rest_seconds' => $item->rest_seconds ?? 90,
                'notes' => $item->notes ?? '',
                'sets' => $item->sets ?: [
                    ['weight' => 20, 'reps' => 10, 'duration' => '01:00', 'distance' => 1.0, 'completed' => false],
                ],
                'expanded' => false,
            ];
        })->values();

        return view('routines.editor', [
            'routine' => $routine,
            'initialState' => [
                'id' => $routine->id,
                'title' => $routine->title,
                'items' => $items,
            ],
            'muscles' => Exercise::muscleLabels(),
            'equipments' => Exercise::equipmentLabels(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->persistRoutine($request, new Routine(['user_id' => $request->user()->id]));
    }

    public function update(Request $request, Routine $routine): JsonResponse
    {
        abort_if($routine->user_id !== $request->user()->id, 403);

        return $this->persistRoutine($request, $routine);
    }

    public function destroy(Request $request, Routine $routine): RedirectResponse
    {
        abort_if($routine->user_id !== $request->user()->id, 403);
        $routine->delete();

        return redirect()->route('routines.index')->with('status', 'Шаблон удалён');
    }

    /**
     * Быстрый поиск по общей базе и личным упражнениям для модалки выбора.
     */
    public function searchExercises(Request $request): JsonResponse
    {
        $q = trim((string) $request->input('q', ''));
        $muscle = (string) $request->input('muscle', '');
        $onlyFavorites = $request->boolean('favorites');

        $favoriteIds = UserFavoriteExercise::query()
            ->where('user_id', $request->user()->id)
            ->pluck('exercise_id');

        $baseModels = Exercise::query()
            ->leftJoin('user_favorite_exercises as fav', function ($join) use ($request) {
                $join->on('exercises.id', '=', 'fav.exercise_id')
                    ->where('fav.user_id', '=', $request->user()->id);
            })
            ->select(['exercises.id', 'exercises.name_ru', 'exercises.name_en', 'exercises.primary_muscle', 'exercises.secondary_muscles', 'exercises.equipment', 'exercises.gif_url', 'exercises.video_url', 'exercises.images', 'exercises.short_name_ru'])
            ->selectRaw('CASE WHEN fav.id IS NOT NULL THEN 1 ELSE 0 END as is_fav')
            ->when($onlyFavorites, fn ($query) => $query->whereNotNull('fav.id'))
            ->when($q !== '', fn ($query) => $query->where(function ($sub) use ($q) {
                $sub->where('exercises.name_ru', 'like', "%{$q}%")
                    ->orWhere('exercises.name_en', 'like', "%{$q}%");
            }))
            ->when($muscle !== '', fn ($query) => $query->where('exercises.primary_muscle', $muscle))
            ->orderByDesc('is_fav')
            ->orderBy('exercises.name_ru')
            ->limit(25)
            ->get();

        $overrides = UserExerciseOverride::query()
            ->where('user_id', $request->user()->id)
            ->whereIn('exercise_id', $baseModels->pluck('id'))
            ->get()
            ->keyBy('exercise_id');

        $base = $baseModels->map(function (Exercise $ex) use ($overrides, $favoriteIds) {
            $resolved = UserExerciseOverride::resolveFor($ex, $overrides->get($ex->id));

            return [
                'exercise_type' => 'base',
                'exercise_id' => $ex->id,
                'name' => $resolved['name_ru'],
                'primary_muscle' => $resolved['primary_muscle'],
                'secondary_muscles' => $resolved['secondary_muscles'],
                'preview_url' => $resolved['preview_url'],
                'short_name' => $resolved['short_name_ru'],
                'is_favorite' => $favoriteIds->contains($ex->id),
            ];
        });

        $custom = UserExercise::query()
            ->where('user_id', $request->user()->id)
            ->when($onlyFavorites, fn ($query) => $query->where('is_favorite', true))
            ->when($q !== '', fn ($query) => $query->where('name', 'like', "%{$q}%"))
            ->when($muscle !== '', fn ($query) => $query->where('primary_muscle', $muscle))
            ->orderByDesc('is_favorite')
            ->latest()
            ->limit(15)
            ->get()
            ->map(fn (UserExercise $ex) => [
                'exercise_type' => 'custom',
                'exercise_id' => $ex->id,
                'name' => $ex->name.' (моё)',
                'primary_muscle' => $ex->primary_muscle,
                'secondary_muscles' => $ex->secondary_muscles ?? [],
                'preview_url' => $ex->preview_url,
                'short_name' => $ex->short_name,
                'is_favorite' => (bool) $ex->is_favorite,
            ]);

        $merged = $custom->concat($base)
            ->sortByDesc(fn (array $item) => $item['is_favorite'] ? 1 : 0)
            ->values();

        return response()->json($merged);
    }

    /**
     * Создание собственного упражнения прямо из конструктора шаблона.
     */
    public function storeCustomExercise(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'primary_muscle' => ['required', 'string', 'max:50'],
            'equipment' => ['required', 'string', 'max:50'],
        ]);

        $custom = UserExercise::create([
            'user_id' => $request->user()->id,
            'name' => $validated['name'],
            'short_name' => mb_substr($validated['name'], 0, 24),
            'primary_muscle' => $validated['primary_muscle'],
            'equipment' => $validated['equipment'],
            'secondary_muscles' => [],
        ]);

        return response()->json([
            'exercise_type' => 'custom',
            'exercise_id' => $custom->id,
            'name' => $custom->name.' (моё)',
            'primary_muscle' => $custom->primary_muscle,
            'secondary_muscles' => [],
            'preview_url' => null,
        ]);
    }

    private function persistRoutine(Request $request, Routine $routine): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'items' => ['array'],
            'items.*.exercise_type' => ['required', 'in:base,custom'],
            'items.*.exercise_id' => ['required', 'integer'],
            'items.*.metric_type' => ['required', 'in:weight_reps,time_distance,reps_only,duration'],
            'items.*.feeling' => ['nullable', 'in:easy,normal,hard'],
            'items.*.rest_seconds' => ['required', 'integer', 'min:0', 'max:3600'],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
            'items.*.sets' => ['required', 'array', 'min:1'],
        ]);

        DB::transaction(function () use ($routine, $validated) {
            $routine->title = $validated['title'];
            $routine->save();

            $routine->items()->delete();

            $userCustomIds = UserExercise::where('user_id', $routine->user_id)->pluck('id')->all();

            foreach ($validated['items'] ?? [] as $index => $item) {
                if ($item['exercise_type'] === 'custom' && ! in_array((int) $item['exercise_id'], $userCustomIds, true)) {
                    abort(403);
                }
                $sets = $item['sets'];
                $routine->items()->create([
                    'exerciseable_type' => $item['exercise_type'] === 'custom'
                        ? UserExercise::class
                        : Exercise::class,
                    'exerciseable_id' => $item['exercise_id'],
                    'sort_order' => $index,
                    'metric_type' => $item['metric_type'],
                    'feeling' => $item['feeling'] ?? null,
                    'target_sets' => count($sets),
                    'target_reps' => (string) ($sets[0]['reps'] ?? 10),
                    'rest_seconds' => $item['rest_seconds'],
                    'notes' => $item['notes'] ?? null,
                    'sets' => $sets,
                ]);
            }
        });

        session()->flash('status', 'Шаблон сохранён');

        return response()->json([
            'id' => $routine->id,
            'redirect_url' => route('routines.index'),
            'start_url' => route('workouts.start', $routine),
            'message' => 'Шаблон сохранён',
        ]);
    }
}
