<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What visitors search for: the words and how many things they found,
     * nothing about who searched (no user, no address, no session). Feeds
     * "Bu Hafta En Çok Arananlar" and the panel's list of searches that found
     * nothing. Kept 90 days.
     */
    public function up(): void
    {
        Schema::create('search_logs', function (Blueprint $table) {
            $table->id();
            $table->string('phrase', 120)->index();
            $table->string('query', 120);
            $table->unsignedSmallInteger('results_count')->default(0);
            $table->string('locale', 5)->default('tr');
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_logs');
    }
};
