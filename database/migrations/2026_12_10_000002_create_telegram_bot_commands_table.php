<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_bot_commands', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('command', 32)->unique();
            $table->string('description', 256);
            $table->string('action_key', 32);
            $table->text('custom_reply')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->boolean('is_custom')->default(false);
            $table->timestamps();
            $table->index(['is_enabled', 'command']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_bot_commands');
    }
};
