<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_exercises', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('name_en')->nullable();
            $table->string('short_name', 40);
            $table->string('equipment', 50)->default('other')->index();
            $table->string('primary_muscle', 50)->index();
            $table->boolean('is_favorite')->default(false)->index();
            $table->json('secondary_muscles')->nullable();
            $table->json('instructions_ru')->nullable();
            $table->json('images')->nullable();
            $table->string('gif_url', 500)->nullable();
            $table->string('video_url', 500)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_exercises');
    }
};
