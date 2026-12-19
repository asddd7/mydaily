<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_todos', function (Blueprint $table): void {
            $table->integer('task_id')->nullable()->after('user_id');
            $table->foreign('task_id')
                ->references('id')
                ->on('tugas')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('daily_todos', function (Blueprint $table): void {
            $table->dropForeign(['task_id']);
        });

        Schema::table('daily_todos', function (Blueprint $table): void {
            $table->dropColumn('task_id');
        });
    }
};
