<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_activities', function (Blueprint $table): void {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_general_ci';
            $table->integer('id', true);
            $table->integer('user_id');
            $table->string('game_key', 50);
            $table->enum('type', ['event', 'mission']);
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->dateTime('due_at')->nullable();
            $table->boolean('is_completed')->default(false);
            $table->dateTime('created_at')->nullable()->useCurrent();
            $table->dateTime('updated_at')->nullable()->useCurrent();
            $table->primary('id');
            $table->index(['user_id', 'game_key', 'is_completed'], 'game_activities_owner_game_done_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_activities');
    }
};
