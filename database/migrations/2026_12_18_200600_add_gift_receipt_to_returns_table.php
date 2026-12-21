<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A return started from a gift receipt (/hediye-fisi/): the recipient has
 * no account and the buyer is not told, so the return keeps the receipt
 * and the recipient's own name and e-mail; its e-mails and the gift card
 * balance go to them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('returns', function (Blueprint $table) {
            $table->foreignId('gift_receipt_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
            $table->string('contact_name', 120)->nullable()->after('gift_receipt_id');
            $table->string('contact_email')->nullable()->after('contact_name');
        });
    }

    public function down(): void
    {
        Schema::table('returns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('gift_receipt_id');
            $table->dropColumn(['contact_name', 'contact_email']);
        });
    }
};
