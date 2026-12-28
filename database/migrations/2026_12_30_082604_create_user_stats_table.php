<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('period', 20); // 'all_time', '2026', '2026-12'
            $table->unsignedInteger('workouts_count')->default(0);
            $table->unsignedInteger('total_duration_seconds')->default(0);
            $table->unsignedInteger('total_sets')->default(0);
            $table->decimal('total_volume', 12, 2)->default(0);
            $table->json('muscle_stats')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_stats');
    }
};
