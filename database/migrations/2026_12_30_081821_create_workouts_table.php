<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('routine_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('status', 20)->default('in_progress')->index();
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('started_at');
            $table->timestamp('notify_at')->nullable()->index();
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->decimal('total_volume', 10, 2)->default(0);
            $table->unsignedSmallInteger('avg_heart_rate')->nullable();
            $table->unsignedSmallInteger('max_heart_rate')->nullable();
            $table->unsignedSmallInteger('calories')->nullable();
            $table->json('items');
            $table->json('processed_ops')->nullable();
            $table->json('muscle_stats')->nullable();
            $table->json('hr_samples')->nullable();
            $table->string('intervals_activity_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workouts');
    }
};
