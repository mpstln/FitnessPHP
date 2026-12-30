<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('routines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('routine_exercises', function (Blueprint $table) {
            $table->id();
            $table->foreignId('routine_id')->constrained()->cascadeOnDelete();
            $table->morphs('exerciseable');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('metric_type', 30)->default('weight_reps');
            $table->string('feeling', 20)->nullable();
            $table->unsignedTinyInteger('target_sets')->default(3);
            $table->string('target_reps', 20)->default('8-12');
            $table->unsignedSmallInteger('rest_seconds')->default(90);
            $table->text('notes')->nullable();
            $table->json('sets')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('routine_exercises');
        Schema::dropIfExists('routines');
    }
};
