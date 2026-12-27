<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The recipient's mobile number (E.164) the gift card form asks for
 * (decision 0123): a short text message says the card is in their e-mail.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gift_cards', function (Blueprint $table) {
            $table->string('recipient_phone', 20)->nullable()->after('recipient_email');
        });
    }

    public function down(): void
    {
        Schema::table('gift_cards', function (Blueprint $table) {
            $table->dropColumn('recipient_phone');
        });
    }
};
