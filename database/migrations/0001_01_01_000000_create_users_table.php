<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        /*
         * People: customers (an order opens an account with no password,
         * decision 0106) and the panel team (is_admin, role). Phone is E.164.
         */
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('customer_number', 20)->nullable()->unique();
            $table->string('first_name', 80);
            $table->string('last_name', 80)->nullable();
            $table->string('email')->unique();
            $table->string('phone', 20)->nullable()->index();
            $table->string('phone_country', 2)->nullable();
            $table->string('password')->nullable();
            $table->string('locale', 5)->default('tr');
            $table->date('birth_date')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('phone_verified_at')->nullable();
            $table->boolean('is_admin')->default(false);
            $table->string('role', 20)->default('customer');
            $table->boolean('marketing_email')->default(false);
            $table->boolean('marketing_sms')->default(false);
            $table->boolean('marketing_phone')->default(false);
            $table->timestamp('marketing_consented_at')->nullable();
            $table->string('referral_code', 32)->nullable()->unique();
            $table->foreignId('referred_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('notification_preferences')->nullable();
            $table->json('scent_profile')->nullable();
            $table->timestamp('password_changed_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
