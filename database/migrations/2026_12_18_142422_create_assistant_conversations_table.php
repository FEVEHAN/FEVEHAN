<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The shopping assistant's conversations (/asistan/): the visitor's token
 * (kept in the session), the member when signed in, the messages and the
 * contact request a hand-over opened. Kept 30 days after the last message
 * (AssistantConversation is prunable).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_conversations', function (Blueprint $table) {
            $table->id();
            $table->uuid('token')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('contact_request_id')->nullable()->constrained()->nullOnDelete();
            $table->string('locale', 5)->default('tr');
            $table->json('messages');
            $table->timestamps();

            $table->index(['user_id', 'updated_at']);
            $table->index('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_conversations');
    }
};
