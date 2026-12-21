<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_alerts', function (Blueprint $table): void {
            $table->boolean('awaits_launch')->default(false);
        });

        /* The alerts already waiting for a product that has not gone on sale. */
        DB::table('stock_alerts')
            ->whereNull('notified_at')
            ->whereIn('product_id', DB::table('products')->where('availability', 'upcoming')->select('id'))
            ->update(['awaits_launch' => true]);
    }

    public function down(): void
    {
        Schema::table('stock_alerts', function (Blueprint $table): void {
            $table->dropColumn('awaits_launch');
        });
    }
};
