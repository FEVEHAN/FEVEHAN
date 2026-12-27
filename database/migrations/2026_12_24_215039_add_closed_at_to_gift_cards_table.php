<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When a bought gift card was closed for good: the order it came with was
 * cancelled or its price was given back (gift card terms § 8). Such a card
 * is not opened again and its code is not renewed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gift_cards', function (Blueprint $table) {
            $table->timestamp('closed_at')->nullable()->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('gift_cards', function (Blueprint $table) {
            $table->dropColumn('closed_at');
        });
    }
};
