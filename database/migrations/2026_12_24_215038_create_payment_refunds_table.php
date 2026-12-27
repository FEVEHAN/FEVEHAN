<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Money going back to a payment, one row per refund: a card's refund is
 * asked from its provider and keeps the answer, a transfer or cash at the
 * door is sent by the team and marked when it left. A row that is not
 * done is money the customer still waits for.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            /* The return the money is for: it names the bank account, and its page says when the money left. */
            $table->foreignId('return_id')->nullable()->constrained('returns')->nullOnDelete();
            $table->unsignedInteger('amount');
            $table->string('status', 10)->default('pending');
            $table->string('reference', 100)->nullable();
            /* What the provider gave back of each basket item (its transaction id => kuruş). */
            $table->json('parts')->nullable();
            $table->string('error')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            /* Who marked it as sent by hand. */
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_refunds');
    }
};
