<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_activities', function (Blueprint $table): void {
            $table->string('routine_key', 32)->nullable()->after('game_key');
            $table->string('reset_period', 16)->nullable()->after('is_completed');
            $table->unique(['user_id', 'game_key', 'routine_key'], 'game_activities_routine_unique');
        });
    }

    public function down(): void
    {
        Schema::table('game_activities', function (Blueprint $table): void {
            $table->dropUnique('game_activities_routine_unique');
            $table->dropColumn(['routine_key', 'reset_period']);
        });
    }
};
