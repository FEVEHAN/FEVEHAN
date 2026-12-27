<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The part of a return's refund that went back to the gift card the order
 * was paid with (kuruş); the rest of refund_amount went to the payment.
 * The return's page and its e-mail say both.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('returns', function (Blueprint $table) {
            $table->unsignedInteger('gift_card_amount')->default(0)->after('refund_amount');
        });
    }

    public function down(): void
    {
        Schema::table('returns', function (Blueprint $table) {
            $table->dropColumn('gift_card_amount');
        });
    }
};
