<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Money flow: saved cards, refill subscriptions, carts, orders with
     * their line snapshots, events, payments and shipments, returns,
     * coupons, gift cards and gift receipts. Amounts are kuruş.
     */
    public function up(): void
    {
        Schema::create('record_counters', function (Blueprint $table) {
            $table->id();
            $table->string('prefix', 8);
            $table->unsignedSmallInteger('year')->default(0);
            $table->unsignedInteger('value')->default(0);
            $table->timestamps();

            $table->unique(['prefix', 'year']);
        });

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20);
            $table->text('token');
            $table->string('brand', 20);
            $table->string('last4', 4);
            $table->unsignedTinyInteger('exp_month');
            $table->unsignedSmallInteger('exp_year');
            $table->string('holder', 120)->nullable();
            $table->string('issuer', 80)->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'is_default']);
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->unsignedTinyInteger('interval_months');
            $table->date('next_delivery_at')->nullable();
            $table->string('status', 12)->default('active');
            $table->unsignedTinyInteger('discount')->default(0);
            $table->foreignId('address_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_method_id')->nullable()->constrained()->nullOnDelete();
            $table->date('started_at')->nullable();
            $table->date('paused_until')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['status', 'next_delivery_at']);
        });

        Schema::create('carts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('session_id', 100)->nullable()->index();
            $table->string('email')->nullable();
            $table->string('coupon_code', 40)->nullable();
            $table->unsignedInteger('points')->default(0);
            $table->boolean('gift_wrap')->default(false);
            $table->string('gift_message', 300)->nullable();
            $table->boolean('gift_receipt')->default(false);
            $table->string('gift_card_code', 20)->nullable();
            $table->string('locale', 5)->default('tr');
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'updated_at']);
        });

        Schema::create('cart_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cart_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->json('options')->nullable();
            $table->unsignedInteger('added_price')->nullable();
            $table->timestamps();

            $table->index(['cart_id', 'product_variant_id']);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('pending_payment');
            $table->string('payment_method', 20);
            $table->string('payment_status', 20)->default('pending');
            $table->unsignedInteger('subtotal')->default(0);
            $table->unsignedInteger('discount_total')->default(0);
            $table->unsignedInteger('shipping_total')->default(0);
            $table->unsignedInteger('cod_fee')->default(0);
            $table->unsignedInteger('gift_wrap_total')->default(0);
            $table->unsignedInteger('transfer_discount')->default(0);
            $table->unsignedInteger('points_used')->default(0);
            $table->unsignedInteger('points_value')->default(0);
            $table->unsignedInteger('gift_card_total')->default(0);
            $table->unsignedInteger('tax_total')->default(0);
            $table->unsignedInteger('grand_total')->default(0);
            $table->string('email');
            $table->string('phone', 20)->nullable();
            $table->string('locale', 5)->default('tr');
            $table->json('shipping_address');
            $table->json('billing_address')->nullable();
            $table->string('coupon_code', 40)->nullable();
            $table->boolean('gift_wrap')->default(false);
            $table->string('gift_message', 300)->nullable();
            $table->boolean('gift_receipt')->default(false);
            $table->string('customer_note', 300)->nullable();
            $table->string('carrier', 20)->nullable();
            $table->string('tracking_number', 40)->nullable();
            $table->decimal('points_rate', 3, 1)->nullable();
            $table->timestamp('placed_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->date('estimated_delivery_from')->nullable();
            $table->date('estimated_delivery_to')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->string('delivery_note', 200)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamp('transfer_due_at')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'placed_at']);
            $table->index(['status', 'placed_at']);
            $table->index('email');
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->json('name');
            $table->json('variant_name')->nullable();
            $table->string('sku', 40)->nullable();
            $table->unsignedInteger('unit_price');
            $table->unsignedInteger('compare_at_price')->nullable();
            $table->unsignedSmallInteger('quantity');
            $table->unsignedInteger('line_total');
            $table->json('options')->nullable();
            $table->unsignedSmallInteger('returned_quantity')->default(0);
            $table->timestamps();
        });

        Schema::create('order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('status', 30);
            $table->json('note')->nullable();
            $table->string('location', 120)->nullable();
            $table->boolean('is_estimate')->default(false);
            $table->boolean('notify_customer')->default(false);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('happened_at')->useCurrent();
            $table->timestamps();

            $table->index(['order_id', 'happened_at']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_method_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 20);
            $table->string('method', 20);
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('amount');
            $table->unsignedInteger('refunded_amount')->default(0);
            $table->string('reference', 100)->nullable()->index();
            $table->unsignedTinyInteger('installments')->default(1);
            $table->string('card_brand', 20)->nullable();
            $table->string('card_last4', 4)->nullable();
            $table->json('raw')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('carrier', 20);
            $table->string('tracking_number', 40)->nullable()->index();
            $table->string('status', 20)->default('pending');
            $table->json('events')->nullable();
            $table->string('label')->nullable();
            $table->string('delivered_to', 120)->nullable();
            $table->string('proof_photo')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
        });

        Schema::create('returns', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('requested');
            $table->string('resolution', 12)->default('refund');
            $table->string('reason', 40);
            $table->text('reason_note')->nullable();
            $table->unsignedInteger('refund_amount')->default(0);
            $table->string('refund_to', 40)->nullable();
            $table->string('return_method', 20)->default('drop_off');
            $table->string('return_code', 30)->nullable();
            $table->date('return_code_expires_at')->nullable();
            $table->string('carrier', 20)->nullable();
            $table->string('tracking_number', 40)->nullable();
            $table->string('reject_reason')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('inspect_by')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'status']);
        });

        Schema::create('return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('return_id')->constrained('returns')->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('quantity');
            $table->foreignId('exchange_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->unsignedInteger('refund_amount')->default(0);
            $table->timestamps();
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('type', 16);
            $table->unsignedInteger('value')->default(0);
            $table->unsignedInteger('min_basket')->default(0);
            $table->unsignedInteger('max_discount')->nullable();
            $table->json('product_types')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('per_user_limit')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->boolean('single_use')->default(false);
            $table->boolean('is_combinable')->default(false);
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 16)->default('campaign');
            $table->json('source_label')->nullable();
            $table->json('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['user_id', 'is_active', 'expires_at']);
        });

        Schema::create('coupon_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('amount');
            $table->timestamp('reverted_at')->nullable();
            $table->timestamps();

            $table->unique(['coupon_id', 'order_id']);
        });

        Schema::create('gift_cards', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->unsignedInteger('initial_amount');
            $table->unsignedInteger('balance');
            $table->date('expires_at');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('recipient_name', 120)->nullable();
            $table->string('recipient_email')->nullable();
            $table->string('sender_name', 120)->nullable();
            $table->string('message', 300)->nullable();
            $table->timestamp('deliver_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->string('token', 64)->unique();
            $table->foreignId('order_item_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('gift_card_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gift_card_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->integer('amount');
            $table->unsignedInteger('balance_after');
            $table->json('note')->nullable();
            $table->timestamps();
        });

        Schema::create('gift_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('token', 64)->unique();
            $table->string('recipient_name', 120)->nullable();
            $table->string('sender_name', 120)->nullable();
            $table->string('message', 300)->nullable();
            $table->json('items')->nullable();
            $table->date('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_receipts');
        Schema::dropIfExists('gift_card_transactions');
        Schema::dropIfExists('gift_cards');
        Schema::dropIfExists('coupon_redemptions');
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('return_items');
        Schema::dropIfExists('returns');
        Schema::dropIfExists('shipments');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('order_events');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('cart_items');
        Schema::dropIfExists('carts');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('payment_methods');
        Schema::dropIfExists('record_counters');
    }
};
