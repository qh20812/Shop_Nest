<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Per-user settings used by the role-specific settings area:
     * the default payout bank account and the seller notification switches.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('bank_name', 120)->nullable()->after('shop_description');
            $table->string('bank_account_number', 40)->nullable()->after('bank_name');
            $table->string('bank_account_name', 120)->nullable()->after('bank_account_number');
            $table->json('notification_preferences')->nullable()->after('bank_account_name');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'bank_name',
                'bank_account_number',
                'bank_account_name',
                'notification_preferences',
            ]);
        });
    }
};
