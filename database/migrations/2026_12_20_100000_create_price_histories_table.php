<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            /* The sales channel the price applied in; the struck-through price is the lowest of the same channel. */
            $table->string('channel', 20)->default('web');
            /* The price in kuruş from recorded_at on. */
            $table->unsignedInteger('price');
            $table->timestamp('recorded_at');
            $table->index(['product_variant_id', 'channel', 'recorded_at'], 'price_histories_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_histories');
    }
};
