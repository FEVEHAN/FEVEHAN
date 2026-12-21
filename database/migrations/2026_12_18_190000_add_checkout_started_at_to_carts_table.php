<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The abandoned-cart automation (docs/30-operations/40-automations.md):
     * when the checkout learnt the cart's e-mail (CheckoutStarted). The
     * reminders count from it; a placed order clears it. reminded_at (the
     * first reminder) is already on the table.
     */
    public function up(): void
    {
        Schema::table('carts', function (Blueprint $table) {
            $table->timestamp('checkout_started_at')->nullable()->after('locale');
            $table->index('checkout_started_at');
        });
    }

    public function down(): void
    {
        Schema::table('carts', function (Blueprint $table) {
            $table->dropIndex(['checkout_started_at']);
            $table->dropColumn('checkout_started_at');
        });
    }
};
