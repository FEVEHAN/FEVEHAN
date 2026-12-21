<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What the panel's order actions record (docs/40-blueprints/orders.md):
     * the e-Arşiv invoice the integrator issued (number, date, PDF link;
     * we never produce the PDF ourselves, admin.html › Baskı ve PDF) and,
     * for a partial shipment, which lines went in the parcel
     * ([{order_item_id, quantity}]; null means every line).
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('invoice_number', 40)->nullable()->after('finalized_at');
            $table->string('invoice_url', 500)->nullable()->after('invoice_number');
            $table->timestamp('invoiced_at')->nullable()->after('invoice_url');
        });

        Schema::table('shipments', function (Blueprint $table) {
            $table->json('items')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['invoice_number', 'invoice_url', 'invoiced_at']);
        });

        Schema::table('shipments', function (Blueprint $table) {
            $table->dropColumn('items');
        });
    }
};
