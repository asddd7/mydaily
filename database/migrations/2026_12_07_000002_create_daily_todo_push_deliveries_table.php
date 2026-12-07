<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_todo_push_deliveries', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('push_subscription_id');
            $table->integer('daily_todo_id');
            $table->date('todo_date');
            $table->timestamp('sent_at');
            $table->unique(
                ['push_subscription_id', 'daily_todo_id', 'todo_date'],
                'daily_todo_push_delivery_unique'
            );
            $table->foreign('push_subscription_id')
                ->references('id')
                ->on('push_subscriptions')
                ->cascadeOnDelete();
            $table->index('daily_todo_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_todo_push_deliveries');
    }
};
