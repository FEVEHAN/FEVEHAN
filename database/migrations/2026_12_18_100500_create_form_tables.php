<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Form records: newsletter, contact (TLP-), corporate quotes (KRM-),
     * KVKK applications (KVKK-) and the smaller forms (wholesale, events,
     * space scenting, early access, careers, build-a-set) in one table.
     * Field names follow the forms (docs/20-architecture/15-laravel-build.md § 10).
     */
    public function up(): void
    {
        Schema::create('newsletter_subscribers', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('first_name', 80)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('locale', 5)->default('tr');
            $table->string('source', 30)->nullable();
            $table->json('interests')->nullable();
            $table->string('token', 64)->unique();
            $table->timestamp('consented_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
        });

        Schema::create('contact_requests', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('email');
            $table->string('phone', 20)->nullable();
            $table->string('topic', 20);
            $table->string('order_number', 20)->nullable();
            $table->text('message');
            $table->string('locale', 5)->default('tr');
            $table->string('status', 12)->default('received');
            $table->timestamp('answered_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::create('corporate_quotes', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('company', 160);
            $table->string('name', 120);
            $table->string('email');
            $table->string('phone', 20)->nullable();
            $table->string('phone_country', 2)->nullable();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('budget_per_person')->nullable();
            $table->date('delivery_date')->nullable();
            $table->boolean('logo_print')->default(false);
            $table->json('products')->nullable();
            $table->text('message')->nullable();
            $table->boolean('marketing_consent')->default(false);
            $table->string('locale', 5)->default('tr');
            $table->string('status', 12)->default('received');
            $table->timestamp('answered_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::create('kvkk_requests', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->text('national_id');
            $table->string('email');
            $table->string('phone', 20)->nullable();
            $table->text('address')->nullable();
            $table->string('relation', 30);
            $table->json('requests');
            $table->text('details');
            $table->json('attachments')->nullable();
            $table->string('reply_by', 12)->default('email');
            $table->boolean('declaration')->default(false);
            $table->string('locale', 5)->default('tr');
            $table->string('status', 12)->default('received');
            $table->date('due_at')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['status', 'due_at']);
        });

        Schema::create('form_submissions', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('company', 160)->nullable();
            $table->json('data');
            $table->json('attachments')->nullable();
            $table->string('locale', 5)->default('tr');
            $table->string('status', 12)->default('received');
            $table->timestamp('answered_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['type', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_submissions');
        Schema::dropIfExists('kvkk_requests');
        Schema::dropIfExists('corporate_quotes');
        Schema::dropIfExists('contact_requests');
        Schema::dropIfExists('newsletter_subscribers');
    }
};
