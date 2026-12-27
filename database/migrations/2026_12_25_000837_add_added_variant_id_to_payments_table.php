<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The product a payment adds to an order that was already paid (decision
 * 0163): the confirmation page offers it until the parcel is closed.
 * Empty: the payment is the order's own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('added_variant_id')->nullable()->after('payment_method_id')->constrained('product_variants')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('added_variant_id');
        });
    }
};
