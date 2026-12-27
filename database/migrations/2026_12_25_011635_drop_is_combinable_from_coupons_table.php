<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One coupon goes on an order, whatever the coupon (decision 0165, the
 * published campaign terms § 2): the switch was never read.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            $table->dropColumn('is_combinable');
        });
    }

    public function down(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            $table->boolean('is_combinable')->default(false)->after('single_use');
        });
    }
};
