<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The most instalments a card may use for the product: null is no
     * limit of its own (the card plans of config/payments.php), 1 is the
     * single payment only. A cart takes the lowest of its products
     * (docs/30-operations/30-payments-shipping.md › Taksit ve MCC).
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedTinyInteger('max_installments')->nullable()->after('is_personalizable');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('max_installments');
        });
    }
};
