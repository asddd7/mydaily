<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_command_sessions', function (Blueprint $table): void {
            $table->integer('user_id')->primary();
            $table->string('chat_id', 32);
            $table->string('flow_key', 32);
            $table->text('data_json')->nullable();
            $table->dateTime('expires_at');
            $table->timestamps();
            $table->index(['chat_id', 'flow_key']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_command_sessions');
    }
};
