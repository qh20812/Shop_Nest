<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use libphonenumber\PhoneNumberUtil;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone_country', 2)->nullable()->after('phone_number');
        });

        $util = PhoneNumberUtil::getInstance();

        DB::table('users')
            ->whereNotNull('phone_number')
            ->select('id', 'phone_number')
            ->orderBy('id')
            ->chunkById(200, function ($users) use ($util) {
                foreach ($users as $user) {
                    try {
                        $region = str_starts_with((string) $user->phone_number, '+') ? 'ZZ' : 'VN';
                        $number = $util->parse((string) $user->phone_number, $region);

                        if ($util->isValidNumber($number)) {
                            DB::table('users')->where('id', $user->id)->update([
                                'phone_country' => $util->getRegionCodeForNumber($number),
                            ]);
                        }
                    } catch (Throwable) {
                        // Legacy free-text numbers stay unset; the form defaults to VN.
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('phone_country');
        });
    }
};
