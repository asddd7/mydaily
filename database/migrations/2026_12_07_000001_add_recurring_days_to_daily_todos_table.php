<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_todos', function (Blueprint $table): void {
            $table->string('recurring_days', 20)->nullable()->after('recurring_type');
        });
    }

    public function down(): void
    {
        Schema::table('daily_todos', function (Blueprint $table): void {
            $table->dropColumn('recurring_days');
        });
    }
};
