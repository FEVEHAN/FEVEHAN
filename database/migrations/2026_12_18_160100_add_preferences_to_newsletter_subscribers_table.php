<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The e-mail preferences of a subscriber without an account
     * (pages_system.py › unsubscribe): how often the campaign e-mails come
     * (marketing_frequency: twice | once) and the reminder switches
     * (back_in_stock, price_drop, refill, abandoned_cart). A customer's own
     * preferences live in users.notification_preferences under the same keys.
     */
    public function up(): void
    {
        Schema::table('newsletter_subscribers', function (Blueprint $table) {
            $table->json('preferences')->nullable()->after('interests');
        });
    }

    public function down(): void
    {
        Schema::table('newsletter_subscribers', function (Blueprint $table) {
            $table->dropColumn('preferences');
        });
    }
};
