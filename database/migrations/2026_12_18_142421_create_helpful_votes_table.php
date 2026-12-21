<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * “Bu sayfa işinize yaradı mı?” answers on content pages (FAQ,
     * shipping and returns, care guide, articles). page is the page name or
     * "blog-post:<id>"; voter a hash of the visitor's session, so one
     * visitor's second vote on the same page is not counted.
     */
    public function up(): void
    {
        Schema::create('helpful_votes', function (Blueprint $table) {
            $table->id();
            $table->string('page', 80);
            $table->string('locale', 5)->default('tr');
            $table->boolean('is_helpful');
            $table->string('voter', 64);
            $table->timestamps();

            $table->unique(['page', 'voter']);
            $table->index(['page', 'is_helpful']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('helpful_votes');
    }
};
