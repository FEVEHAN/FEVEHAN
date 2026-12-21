<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Codes a member added to the account (coupons page › "Kod Ekle"): a
 * public campaign or newsletter code kept with its last day, so it shows
 * among the member's coupons. A personal coupon (coupons.user_id) needs
 * no row here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupon_user', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('coupon_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['coupon_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupon_user');
    }
};
