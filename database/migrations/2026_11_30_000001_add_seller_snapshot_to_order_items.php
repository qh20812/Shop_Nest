<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('seller_id')->nullable()->after('order_id')
                ->constrained('users')->nullOnDelete();
            $table->decimal('commission_rate', 5, 2)->nullable()->after('seller_id');
            $table->decimal('discount_share', 18, 2)->default(0)->after('commission_rate');

            $table->index(['seller_id', 'order_id']);
        });

        // Backfill historical rows. A correlated subquery keeps this working on
        // both MySQL and the SQLite test database (no UPDATE ... JOIN there).
        DB::statement(
            'UPDATE order_items SET seller_id = (
                SELECT products.seller_id
                FROM product_variants
                INNER JOIN products ON products.product_id = product_variants.product_id
                WHERE product_variants.variant_id = order_items.variant_id
            )'
        );
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropIndex(['seller_id', 'order_id']);
            $table->dropConstrainedForeignId('seller_id');
            $table->dropColumn(['commission_rate', 'discount_share']);
        });
    }
};
