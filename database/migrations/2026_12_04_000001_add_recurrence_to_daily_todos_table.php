<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_todos', function (Blueprint $table): void {
            $table->string('recurring_type', 20)->default('none')->after('title');
            $table->integer('recurring_source_id')->nullable()->after('recurring_type');
            $table->boolean('is_deleted')->default(false)->after('recurring_source_id');
            $table->unique(['recurring_source_id', 'todo_date'], 'daily_todos_recurrence_unique');
        });
    }

    public function down(): void
    {
        Schema::table('daily_todos', function (Blueprint $table): void {
            $table->dropUnique('daily_todos_recurrence_unique');
            $table->dropColumn(['recurring_type', 'recurring_source_id', 'is_deleted']);
        });
    }
};
