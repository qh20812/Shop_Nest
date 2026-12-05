<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('bank_bin', 20)->nullable()->after('bank_name');
        });

        Schema::table('wallet_withdrawals', function (Blueprint $table) {
            $table->string('bank_bin', 20)->nullable()->after('bank_name');
        });
    }

    public function down(): void
    {
        Schema::table('wallet_withdrawals', function (Blueprint $table) {
            $table->dropColumn('bank_bin');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('bank_bin');
        });
    }
};
