<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workouts', function (Blueprint $table) {
            $table->unsignedInteger('version')->default(1)->after('status');
            $table->json('timer_state')->nullable()->after('items');
            $table->json('processed_ops')->nullable()->after('timer_state');
        });
    }

    public function down(): void
    {
        Schema::table('workouts', function (Blueprint $table) {
            $table->dropColumn(['version', 'timer_state', 'processed_ops']);
        });
    }
};
