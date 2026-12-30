<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_exercise_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exercise_id')->constrained()->cascadeOnDelete();
            $table->string('name_ru');
            $table->string('name_en')->nullable();
            $table->string('short_name_ru', 40);
            $table->string('equipment', 50)->nullable();
            $table->string('primary_muscle', 50)->nullable();
            $table->json('secondary_muscles')->nullable();
            $table->json('instructions_ru')->nullable();
            $table->json('images')->nullable();
            $table->string('gif_url', 500)->nullable();
            $table->string('video_url', 500)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'exercise_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_exercise_overrides');
    }
};
