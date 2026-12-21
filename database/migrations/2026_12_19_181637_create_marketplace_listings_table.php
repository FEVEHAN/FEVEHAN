<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_listings', function (Blueprint $table) {
            $table->id();
            /* A key of config marketplace.channels: trendyol, hepsiburada, n11, amazon. */
            $table->string('channel', 30);
            $table->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            /* The barcode or merchant SKU the marketplace knows the listing by. */
            $table->string('external_sku', 100);
            /* Kuruş; null sends the shop's own price. */
            $table->unsignedInteger('price_override')->nullable();
            /* Units kept back from the marketplace (the shop's own sales come first). */
            $table->unsignedInteger('stock_buffer')->default(0);
            $table->boolean('is_active')->default(true);
            /* What the marketplace was last told, to push only what changed. */
            $table->integer('synced_stock')->nullable();
            $table->unsignedInteger('synced_price')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_status', 10)->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->unique(['channel', 'product_variant_id']);
            $table->unique(['channel', 'external_sku']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_listings');
    }
};
