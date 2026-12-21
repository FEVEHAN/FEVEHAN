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
         * The devices a customer signed in from (a long-lived cookie holds
         * the token; only its hash is kept): a sign-in from a device not
         * seen before sends the new-device-login e-mail (NewDeviceLogin).
         */
        Schema::create('user_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64);
            $table->string('name', 120)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('location', 120)->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'token_hash']);
        });

        /*
         * Sign-ins and refused attempts (Hesabım › Güvenlik › Son Girişler):
         * kept 90 days. session_id ties a sign-in to its open session (the
         * device list shows where it was opened).
         */
        Schema::create('login_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('session_id')->nullable()->index();
            $table->string('method', 20);
            $table->boolean('succeeded')->default(true);
            $table->string('device', 120)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('location', 120)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
        });

        /*
         * KVKK data copies (Hesap Bilgilerim › Veri Kopyası İste): the job
         * writes a zip (JSON and CSV) to the private disk; the e-mailed link
         * (signed, token t) opens it for 7 days, only when signed in.
         */
        Schema::create('data_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token', 64)->unique();
            $table->string('path')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('downloaded_at')->nullable();
            $table->timestamps();
        });

        /*
         * Hesabı Sil: the account closes at once and is erased 30 days
         * later; signing in meanwhile cancels the deletion. The reason and
         * the note go with the account.
         */
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('deletion_requested_at')->nullable()->index();
            $table->string('deletion_reason', 30)->nullable();
            $table->string('deletion_note', 500)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['deletion_requested_at']);
            $table->dropColumn(['deletion_requested_at', 'deletion_reason', 'deletion_note']);
        });

        Schema::dropIfExists('data_exports');
        Schema::dropIfExists('login_activities');
        Schema::dropIfExists('user_devices');
    }
};
