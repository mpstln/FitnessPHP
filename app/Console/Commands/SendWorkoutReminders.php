<?php

namespace App\Console\Commands;

use App\Models\Workout;
use App\Services\GasMailService;
use Illuminate\Console\Command;

class SendWorkoutReminders extends Command
{
    protected $signature = 'workouts:send-reminders';

    protected $description = 'Отправка напоминаний о запланированных тренировках через GAS';

    public function handle(GasMailService $mailer): int
    {
        $due = Workout::query()
            ->with('user')
            ->where('status', 'scheduled')
            ->whereNull('notified_at')
            ->whereNotNull('notify_at')
            ->where('notify_at', '<=', now())
            ->limit(50)
            ->get();

        foreach ($due as $workout) {
            if (! $workout->user?->email) {
                continue;
            }

            $timeStr = $workout->started_at->format('d.m.Y в H:i');
            $subject = "Напоминание о тренировке: {$workout->title}";
            $html = "<p>Привет, <strong>{$workout->user->name}</strong>!</p>"
                ."<p>Напоминаем, что у вас запланирована тренировка <strong>«{$workout->title}»</strong> на <strong>{$timeStr}</strong>.</p>"
                .'<p><a href="'.route('calendar.index').'">Открыть календарь тренировок</a></p>';

            if ($mailer->send($workout->user->email, $subject, $html)) {
                $workout->update(['notified_at' => now()]);
            }
        }

        $this->info('Отправлено напоминаний: '.$due->count());

        return self::SUCCESS;
    }
}
