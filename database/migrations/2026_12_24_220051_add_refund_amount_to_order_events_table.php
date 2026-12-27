<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Money given back without a return while the order's totals stay as they
 * are (a goodwill refund, a gift card taken back, a line cancelled after
 * the invoice), kuruş: the sales report takes it off the revenue. A
 * return's own amount is on the return.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_events', function (Blueprint $table) {
            $table->unsignedInteger('refund_amount')->nullable()->after('note');
        });
    }

    public function down(): void
    {
        Schema::table('order_events', function (Blueprint $table) {
            $table->dropColumn('refund_amount');
        });
    }
};
