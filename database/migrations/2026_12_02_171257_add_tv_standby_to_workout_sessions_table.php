<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('workout_sessions', function (Blueprint $table) {
            $table->boolean('tv_standby')->nullable();
            $table->unique(['box_id', 'tv_standby'], 'workout_sessions_box_standby_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('workout_sessions', function (Blueprint $table) {
            $table->dropUnique('workout_sessions_box_standby_unique');
            $table->dropColumn('tv_standby');
        });
    }
};
