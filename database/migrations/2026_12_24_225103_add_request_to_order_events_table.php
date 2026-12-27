<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a customer's cancellation request asks for: units (order_item_id =>
 * units, empty for the whole order) and the reason code. The panel opens
 * its answer with them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_events', function (Blueprint $table) {
            $table->json('request')->nullable()->after('note');
        });
    }

    public function down(): void
    {
        Schema::table('order_events', function (Blueprint $table) {
            $table->dropColumn('request');
        });
    }
};
