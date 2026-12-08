<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_accounts', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->integer('user_id')->unique();
            $table->string('chat_id', 32)->nullable()->unique();
            $table->string('telegram_username', 64)->nullable();
            $table->char('pairing_code_hash', 64)->nullable()->unique();
            $table->dateTime('pairing_expires_at')->nullable();
            $table->dateTime('linked_at')->nullable();
            $table->timestamps();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::create('telegram_inbound_updates', function (Blueprint $table): void {
            $table->unsignedBigInteger('update_id')->primary();
            $table->string('chat_id', 32);
            $table->dateTime('received_at')->useCurrent();
            $table->dateTime('processed_at')->nullable();
            $table->integer('user_id')->nullable()->index();
            $table->text('reply_text')->nullable();
            $table->index(['chat_id', 'received_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_inbound_updates');
        Schema::dropIfExists('telegram_accounts');
    }
};
