<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The GA4 client id the browser gave when the customer had consented to
     * analytics (never otherwise): the server's purchase and refund events
     * (Measurement Protocol) belong to that visitor. ga_purchase_sent_at keeps
     * a purchase from being sent twice.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('ga_client_id', 64)->nullable();
            $table->timestamp('ga_purchase_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['ga_client_id', 'ga_purchase_sent_at']);
        });
    }
};
