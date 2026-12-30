<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exercises', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name_en');
            $table->string('name_ru');
            $table->string('short_name_ru', 40);
            $table->string('equipment', 50)->index();
            $table->string('primary_muscle', 50)->index();
            $table->json('secondary_muscles')->nullable();
            $table->json('instructions_ru')->nullable();
            $table->json('images')->nullable();
            $table->string('gif_url', 500)->nullable();
            $table->string('video_url', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exercises');
    }
};
