<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where a return's money goes when the order was paid by transfer or at
 * the door: the customer's IBAN and the account holder, both encrypted
 * (text columns). And the customer's statement on a room spray line that
 * its packaging was not opened (an opened spray is outside the right of
 * withdrawal).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('returns', function (Blueprint $table) {
            $table->text('refund_iban')->nullable()->after('refund_to');
            $table->text('refund_account_holder')->nullable()->after('refund_iban');
        });

        Schema::table('return_items', function (Blueprint $table) {
            $table->boolean('unopened')->default(false)->after('quantity');
        });
    }

    public function down(): void
    {
        Schema::table('returns', function (Blueprint $table) {
            $table->dropColumn(['refund_iban', 'refund_account_holder']);
        });

        Schema::table('return_items', function (Blueprint $table) {
            $table->dropColumn('unopened');
        });
    }
};
