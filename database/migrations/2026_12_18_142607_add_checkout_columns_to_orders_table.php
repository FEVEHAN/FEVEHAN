<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What the checkout form asks that the order keeps (pages_checkout.py ›
     * shipping_section, card_panel): the carrier choice (a carrier code or
     * "pickup") and the pick-up point, the gift's delivery day, the digital
     * gift receipt's address and the instalment interest (Vade Farkı).
     * account_created: the order opened the customer's account (decision
     * 0106), so the confirmation offers to set the password and the
     * activation e-mail goes out with the order's own.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('shipping_method', 20)->nullable()->after('carrier');
            $table->string('pickup_point', 60)->nullable()->after('shipping_method');
            $table->date('delivery_date')->nullable()->after('pickup_point');
            $table->string('gift_receipt_email')->nullable()->after('gift_receipt');
            $table->unsignedInteger('installment_fee')->default(0)->after('cod_fee');
            $table->boolean('account_created')->default(false)->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['shipping_method', 'pickup_point', 'delivery_date', 'gift_receipt_email', 'installment_fee', 'account_created']);
        });
    }
};
