<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The line's own share of the order's coupon (kuruş). A code does not
 * apply to every line (a reduced price, a set, a subscription, a gift
 * card), so a returned product gives back what was really paid for it
 * only when each line keeps its share. Null: an order placed before the
 * column, whose coupon is shared in proportion to the subtotal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedInteger('discount_total')->nullable()->after('line_total');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('discount_total');
        });
    }
};
