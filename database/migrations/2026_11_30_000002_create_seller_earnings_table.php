<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_earnings', function (Blueprint $table) {
            $table->bigIncrements('earning_id');
            $table->foreignId('order_id')->constrained('orders', 'order_id')->cascadeOnDelete();
            $table->foreignId('seller_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('wallet_id')->constrained('wallets', 'wallet_id')->cascadeOnDelete();

            $table->decimal('gross_amount', 18, 2);
            $table->decimal('discount_amount', 18, 2)->default(0);
            $table->decimal('commission_rate', 5, 2)->default(0);
            $table->decimal('commission_amount', 18, 2)->default(0);
            $table->decimal('net_amount', 18, 2);
            $table->decimal('reversed_amount', 18, 2)->default(0);

            $table->enum('status', ['available', 'reversed'])->default('available');
            $table->foreignId('wallet_transaction_id')->nullable()
                ->constrained('wallet_transactions', 'transaction_id')->nullOnDelete();
            $table->json('metadata')->nullable();
            $table->timestamps();

            // One earning row per seller per order: the natural idempotency key.
            $table->unique(['order_id', 'seller_id']);
            $table->index(['seller_id', 'created_at']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_earnings');
    }
};
