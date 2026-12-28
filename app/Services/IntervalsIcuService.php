<?php

namespace App\Services;

use App\Models\Exercise;
use App\Models\Workout;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class IntervalsIcuService
{
    public function uploadWorkout(Workout $workout): ?string
    {
        $user = $workout->user;

        if (! $user || empty($user->intervals_athlete_id) || empty($user->intervals_api_key)) {
            return null;
        }

        $athleteId = trim($user->intervals_athlete_id);
        $apiKey = trim($user->intervals_api_key);
        $tcxXml = $this->buildTcx($workout);
        $description = $this->buildDescription($workout);
        $rpe = $this->calculateRpe($workout);

        $endpoint = 'https://intervals.icu'.'/api/v1/athlete/'.$athleteId.'/activities';

        $fields = [
            'name' => $workout->title,
            'type' => 'WeightTraining',
            'description' => $description,
        ];

        if ($rpe !== null) {
            $fields['icu_rpe'] = $rpe;
        }

        $response = Http::timeout(20)
            ->withOptions([
                'verify' => ! app()->isLocal(),
            ])
            ->withBasicAuth('API_KEY', $apiKey)
            ->attach('file', $tcxXml, "workout_{$workout->id}.tcx", ['Content-Type' => 'application/vnd.garmin.tcx+xml'])
            ->post($endpoint, $fields);

        if (! $response->successful()) {
            throw new RuntimeException(
                "Intervals.icu API error ({$response->status()}): ".mb_substr($response->body(), 0, 300)
            );
        }

        $activityId = (string) ($response->json('id') ?? '');

        if ($activityId !== '') {
            $workout->update(['intervals_activity_id' => $activityId]);

            $updateFields = [
                'name' => $workout->title,
                'type' => 'WeightTraining',
                'description' => $description,
            ];
            if ($rpe !== null) {
                $updateFields['icu_rpe'] = $rpe;
            }

            $activityUrl = 'https://intervals.icu'.'/api/v1/activity/'.$activityId;

            Http::timeout(15)
                ->withOptions(['verify' => ! app()->isLocal()])
                ->withBasicAuth('API_KEY', $apiKey)
                ->put($activityUrl, $updateFields);
        }

        return $activityId !== '' ? $activityId : null;
    }

    public function buildDescription(Workout $workout): string
    {
        $muscleLabels = Exercise::muscleLabels();
        $feelingLabels = [
            'easy' => 'Легко',
            'normal' => 'Нормально',
            'hard' => 'Тяжело',
        ];

        $totalSets = 0;
        $totalReps = 0;
        $exerciseLines = [];

        foreach ($workout->items ?? [] as $item) {
            $doneSets = collect($item['sets'] ?? [])->filter(fn (array $s) => ! empty($s['completed']));
            if ($doneSets->isEmpty()) {
                continue;
            }

            $totalSets += $doneSets->count();
            $metric = $item['metric_type'] ?? 'weight_reps';

            $setsFormatted = $doneSets->map(function (array $s) use ($metric, &$totalReps) {
                if ($metric === 'weight_reps' || $metric === 'reps_only') {
                    $totalReps += (int) ($s['reps'] ?? 0);
                }

                return match ($metric) {
                    'reps_only' => ($s['reps'] ?? 0).' повт.',
                    'time_distance' => ($s['duration'] ?? '00:00').' / '.($s['distance'] ?? 0).' км',
                    'duration' => (string) ($s['duration'] ?? '00:00'),
                    default => ($s['weight'] ?? 0).' кг × '.($s['reps'] ?? 0),
                };
            })->join(', ');

            $line = "• {$item['name']}: {$setsFormatted}";

            $meta = [];
            if (! empty($item['feeling']) && isset($feelingLabels[$item['feeling']])) {
                $meta[] = $feelingLabels[$item['feeling']];
            }
            if (! empty($item['notes'])) {
                $meta[] = trim((string) $item['notes']);
            }
            if (! empty($meta)) {
                $line .= ' ('.implode(' — ', $meta).')';
            }

            $exerciseLines[] = $line;
        }

        $volume = number_format((float) $workout->total_volume, 0, '.', ' ');
        $lines = [
            "Общий объём: {$volume} кг | Подходов: {$totalSets} | Повторений: {$totalReps}",
        ];

        if (! empty($workout->muscle_stats)) {
            $musclesText = collect($workout->muscle_stats)
                ->map(fn ($sets, $mKey) => ($muscleLabels[$mKey] ?? $mKey)." ({$sets})")
                ->join(', ');
            $lines[] = "Мышцы: {$musclesText}";
        }

        $lines[] = '';
        $lines[] = 'Упражнения:';
        array_push($lines, ...$exerciseLines);

        return trim(implode("\n", $lines));
    }

    public function buildTcx(Workout $workout): string
    {
        $startUtc = $workout->started_at->copy()->utc();
        $startIso = $startUtc->format('Y-m-d\TH:i:s\Z');
        $totalDuration = max(5, (int) $workout->duration_seconds);
        $calories = max(0, (int) ($workout->calories ?? 0));

        $ns = 'http://www.garmin.com'.'/xmlschemas/TrainingCenterDatabase/v2';
        $xsi = 'http://www.w3.org'.'/2001/XMLSchema-instance';
        $xsd = 'http://www.garmin.com'.'/xmlschemas/TrainingCenterDatabase/v2.xsd';

        $xml = new \SimpleXMLElement(
            '<?xml version="1.0" encoding="UTF-8"?>'
                .'<TrainingCenterDatabase xmlns="'.$ns.'" '
                .'xmlns:xsi="'.$xsi.'" '
                .'xsi:schemaLocation="'.$ns.' '.$xsd.'"/>'
        );

        $activities = $xml->addChild('Activities');
        $activity = $activities->addChild('Activity');
        $activity->addAttribute('Sport', 'Other');
        $activity->addChild('Id', $startIso);

        // Собираем выполненные упражнения как отдельные этапы (Lap) для раздела «Интервалы»
        $completedExercises = collect($workout->items ?? [])
            ->map(function (array $item) {
                $doneSets = collect($item['sets'] ?? [])->filter(fn (array $s) => ! empty($s['completed']))->values();

                return $doneSets->isEmpty() ? null : [
                    'name' => $item['name'] ?? 'Упражнение',
                    'metric_type' => $item['metric_type'] ?? 'weight_reps',
                    'sets' => $doneSets,
                ];
            })
            ->filter()
            ->values();

        if ($completedExercises->isEmpty()) {
            $completedExercises = collect([[
                'name' => $workout->title,
                'metric_type' => 'weight_reps',
                'sets' => collect([['weight' => 0, 'reps' => 0]]),
            ]]);
        }

        $totalSetsCount = max(1, $completedExercises->sum(fn ($ex) => $ex['sets']->count()));
        $samples = is_array($workout->hr_samples) ? array_values($workout->hr_samples) : [];
        $samplesCount = count($samples);

        $cursorSec = 0;

        foreach ($completedExercises as $exIdx => $exData) {
            $isLast = $exIdx === $completedExercises->count() - 1;
            $lapDuration = $isLast
                ? max(5, $totalDuration - $cursorSec)
                : max(5, (int) round($totalDuration * ($exData['sets']->count() / $totalSetsCount)));

            $lapStartUtc = $startUtc->copy()->addSeconds($cursorSec);
            $lapStartIso = $lapStartUtc->format('Y-m-d\TH:i:s\Z');

            $lap = $activity->addChild('Lap');
            $lap->addAttribute('StartTime', $lapStartIso);
            $lap->addChild('TotalTimeSeconds', (string) $lapDuration);
            $lap->addChild('DistanceMeters', '0');
            $lap->addChild('Calories', (string) ($exIdx === 0 ? $calories : 0));

            if ($workout->avg_heart_rate) {
                $avgBpm = $lap->addChild('AverageHeartRateBpm');
                $avgBpm->addChild('Value', (string) $workout->avg_heart_rate);
            }
            if ($workout->max_heart_rate) {
                $maxBpm = $lap->addChild('MaximumHeartRateBpm');
                $maxBpm->addChild('Value', (string) $workout->max_heart_rate);
            }

            $lap->addChild('Intensity', 'Active');
            $lap->addChild('TriggerMethod', 'Manual');

            $track = $lap->addChild('Track');
            $step = 5;

            for ($t = 0; $t <= $lapDuration; $t += $step) {
                $absSec = min($totalDuration, $cursorSec + $t);
                $pointTime = $startUtc->copy()->addSeconds($absSec)->format('Y-m-d\TH:i:s\Z');
                $tp = $track->addChild('Trackpoint');
                $tp->addChild('Time', $pointTime);

                if ($samplesCount > 0) {
                    $sampleIdx = min($samplesCount - 1, (int) floor(($absSec / $totalDuration) * ($samplesCount - 1)));
                    $hrNode = $tp->addChild('HeartRateBpm');
                    $hrNode->addChild('Value', (string) ((int) $samples[$sampleIdx]));
                }
            }

            $lap->addChild('Notes', htmlspecialchars($exData['name'], ENT_XML1 | ENT_QUOTES, 'UTF-8'));
            $cursorSec += $lapDuration;
        }

        $notes = "WeightTraining\n".$this->buildDescription($workout);
        $activity->addChild('Notes', htmlspecialchars($notes, ENT_XML1 | ENT_QUOTES, 'UTF-8'));

        return (string) $xml->asXML();
    }

    private function calculateRpe(Workout $workout): ?int
    {
        $map = ['easy' => 4, 'normal' => 7, 'hard' => 9];
        $values = [];

        foreach ($workout->items ?? [] as $item) {
            $feeling = $item['feeling'] ?? '';
            if (isset($map[$feeling])) {
                $values[] = $map[$feeling];
            }
        }

        return empty($values) ? null : (int) round(array_sum($values) / count($values));
    }
}
