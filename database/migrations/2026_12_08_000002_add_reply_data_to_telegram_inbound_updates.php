<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telegram_inbound_updates', function (Blueprint $table): void {
            if (!Schema::hasColumn('telegram_inbound_updates', 'user_id')) {
                $table->integer('user_id')->nullable()->index();
            }
            if (!Schema::hasColumn('telegram_inbound_updates', 'reply_text')) {
                $table->text('reply_text')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('telegram_inbound_updates', function (Blueprint $table): void {
            if (Schema::hasColumn('telegram_inbound_updates', 'reply_text')) {
                $table->dropColumn('reply_text');
            }
            if (Schema::hasColumn('telegram_inbound_updates', 'user_id')) {
                $table->dropIndex(['user_id']);
                $table->dropColumn('user_id');
            }
        });
    }
};
