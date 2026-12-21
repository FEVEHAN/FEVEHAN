<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The reason the customer gave for each returned line (the return form asks
 * per product; return_requests.reason keeps the first one for the lists).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('return_items', function (Blueprint $table): void {
            $table->string('reason', 32)->nullable()->after('quantity');
        });
    }

    public function down(): void
    {
        Schema::table('return_items', function (Blueprint $table): void {
            $table->dropColumn('reason');
        });
    }
};
