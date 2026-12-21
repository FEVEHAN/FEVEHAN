<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Around the customer: reviews, favourites, the points ledger
     * (docs/30-operations/50-loyalty.md § 8), invites, occasions and
     * reminders, one-time login codes and the notification log.
     */
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->json('variant_name')->nullable();
            $table->unsignedTinyInteger('rating');
            $table->unsignedTinyInteger('delivery_rating')->nullable();
            $table->unsignedTinyInteger('packaging_rating')->nullable();
            $table->string('title', 120)->nullable();
            $table->text('body');
            $table->json('photos')->nullable();
            $table->string('status', 12)->default('pending');
            $table->string('reject_reason')->nullable();
            $table->text('reply')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->unsignedInteger('rewarded_points')->default(0);
            $table->foreignId('reward_coupon_id')->nullable()->constrained('coupons')->nullOnDelete();
            $table->string('author_name', 80);
            $table->boolean('is_verified')->default(false);
            $table->unsignedInteger('helpful_count')->default(0);
            $table->unsignedInteger('unhelpful_count')->default(0);
            $table->string('locale', 5)->default('tr');
            $table->timestamps();

            $table->unique(['order_id', 'product_id']);
            $table->index(['product_id', 'status', 'published_at']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('wishlists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('share_token', 32)->nullable()->unique();
            $table->timestamp('shared_at')->nullable();
            $table->unsignedInteger('share_opened')->default(0);
            $table->timestamps();
        });

        Schema::create('wishlist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wishlist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('added_price');
            $table->timestamps();

            $table->unique(['wishlist_id', 'product_id']);
        });

        Schema::create('loyalty_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('tier', 10)->default('member');
            $table->date('tier_valid_until')->nullable();
            $table->unsignedInteger('spend_12m')->default(0);
            $table->unsignedInteger('balance_available')->default(0);
            $table->unsignedInteger('balance_pending')->default(0);
            $table->timestamps();
        });

        /* Append-only ledger: only status and remaining change after insert. */
        Schema::create('point_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16);
            $table->string('status', 12);
            $table->integer('points');
            $table->unsignedInteger('remaining')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_line_id')->nullable()->constrained('order_items')->nullOnDelete();
            $table->nullableMorphs('source');
            $table->string('idempotency_key', 120)->unique();
            $table->json('meta')->nullable();
            $table->timestamp('available_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'status', 'expires_at']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('point_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('spend_entry_id')->constrained('point_entries')->cascadeOnDelete();
            $table->foreignId('earn_entry_id')->constrained('point_entries')->cascadeOnDelete();
            $table->unsignedInteger('points');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referrer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('referred_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('referred_name', 80)->nullable();
            $table->string('referred_email')->nullable();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 12)->default('opened');
            $table->unsignedInteger('points')->default(0);
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('ordered_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('rewarded_at')->nullable();
            $table->timestamps();

            $table->index(['referrer_id', 'status']);
        });

        Schema::create('occasions', function (Blueprint $table) {
            $table->id();
            $table->string('key', 30)->unique();
            $table->json('name');
            $table->json('description')->nullable();
            $table->date('next_date')->nullable();
            $table->string('icon', 30)->nullable();
            $table->boolean('default_on')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('occasion_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 12)->default('personal');
            $table->string('title', 120)->nullable();
            $table->string('recipient', 80)->nullable();
            $table->date('remind_on');
            $table->boolean('repeats_yearly')->default(false);
            $table->unsignedSmallInteger('days_before')->default(7);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'remind_on']);
        });

        Schema::create('login_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('code_hash');
            $table->string('purpose', 20)->default('login');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();

            $table->index(['email', 'purpose', 'expires_at']);
        });

        Schema::create('notification_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email')->nullable();
            $table->string('template', 60);
            $table->string('channel', 12)->default('mail');
            $table->string('status', 12)->default('queued');
            $table->string('event_key', 160)->unique();
            $table->json('meta')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'template']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_log');
        Schema::dropIfExists('login_codes');
        Schema::dropIfExists('reminders');
        Schema::dropIfExists('occasions');
        Schema::dropIfExists('referrals');
        Schema::dropIfExists('point_redemptions');
        Schema::dropIfExists('point_entries');
        Schema::dropIfExists('loyalty_accounts');
        Schema::dropIfExists('wishlist_items');
        Schema::dropIfExists('wishlists');
        Schema::dropIfExists('reviews');
    }
};
