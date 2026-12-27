<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the favourites' e-mail (automations:favourites) remembers of each
 * one: since when it cannot be bought (told once it can), and the price
 * the customer was last told (told again only below it).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wishlist_items', function (Blueprint $table) {
            $table->timestamp('unavailable_at')->nullable()->after('added_price');
            $table->unsignedInteger('alerted_price')->nullable()->after('unavailable_at');
        });
    }

    public function down(): void
    {
        Schema::table('wishlist_items', function (Blueprint $table) {
            $table->dropColumn(['unavailable_at', 'alerted_price']);
        });
    }
};
