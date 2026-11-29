<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('shipping_details', 'provider_name')) {
            Schema::table('shipping_details', function (Blueprint $table) {
                $table->string('provider_name', 100)->nullable()->after('shipping_provider');
            });
        }

        // The old tinyint used 1..5; keep the meaning while moving to named states.
        if (Schema::getColumnType('shipping_details', 'status') !== 'string') {
            if (DB::getDriverName() === 'mysql') {
                DB::statement("ALTER TABLE shipping_details MODIFY status VARCHAR(20) NOT NULL DEFAULT 'pending'");
            } else {
                Schema::table('shipping_details', function (Blueprint $table) {
                    $table->string('status', 20)->default('pending')->change();
                });
            }
        }

        foreach ([
            '1' => 'pending',
            '2' => 'in_transit',
            '3' => 'out_for_delivery',
            '4' => 'delivered',
            '5' => 'cancelled',
        ] as $old => $new) {
            DB::table('shipping_details')->whereRaw("status = '{$old}'")->update(['status' => $new]);
        }

        DB::table('shipping_details')
            ->whereNotIn('status', ['pending', 'in_transit', 'out_for_delivery', 'delivered', 'cancelled'])
            ->update(['status' => 'pending']);
    }

    public function down(): void
    {
        foreach ([
            'pending' => '1',
            'in_transit' => '2',
            'out_for_delivery' => '3',
            'delivered' => '4',
            'cancelled' => '5',
        ] as $old => $new) {
            DB::table('shipping_details')->where('status', $old)->update(['status' => $new]);
        }

        Schema::table('shipping_details', function (Blueprint $table) {
            $table->unsignedTinyInteger('status')->default(1)->change();
            $table->dropColumn('provider_name');
        });
    }
};
