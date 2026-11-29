<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->timestamp('user_last_read_at')->nullable()->after('receiver_id');
            $table->timestamp('receiver_last_read_at')->nullable()->after('user_last_read_at');
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropColumn(['user_last_read_at', 'receiver_last_read_at']);
        });
    }
};
