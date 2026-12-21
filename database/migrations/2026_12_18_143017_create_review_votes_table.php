<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * “Faydalı mı?” answers under product reviews. voter is a hash of the
     * signed-in customer or of the visitor's session, ip a keyed hash of the
     * address (never the address itself): one visitor, session or address
     * counts once per review. The counts themselves stay on reviews
     * (helpful_count, unhelpful_count).
     */
    public function up(): void
    {
        Schema::create('review_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_helpful');
            $table->string('voter', 64);
            $table->string('ip', 64);
            $table->timestamps();

            $table->unique(['review_id', 'voter']);
            $table->index(['review_id', 'ip']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_votes');
    }
};
