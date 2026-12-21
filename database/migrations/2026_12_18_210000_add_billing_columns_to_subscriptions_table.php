<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What the recurring run needs: the order item that started the
     * subscription (one subscription per item, never twice), the delivery
     * date already ordered and charged (the run never bills a cycle twice),
     * and the failed charges of the delivery being retried.
     */
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->foreignId('first_order_item_id')->nullable()->unique()->constrained('order_items')->nullOnDelete();
            $table->date('billed_for')->nullable();
            $table->unsignedTinyInteger('payment_attempts')->default(0);
            $table->timestamp('payment_failed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('first_order_item_id');
            $table->dropColumn(['billed_for', 'payment_attempts', 'payment_failed_at']);
        });
    }
};
