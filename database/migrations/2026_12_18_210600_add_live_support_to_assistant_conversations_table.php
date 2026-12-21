<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Live support: who answers the conversation now, since when it waits and which agent has it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_conversations', function (Blueprint $table) {
            $table->string('state', 20)->default('ai')->after('locale')->index();
            $table->foreignId('agent_id')->nullable()->after('contact_request_id')->constrained('users')->nullOnDelete();
            $table->timestamp('queued_at')->nullable()->after('state');
        });
    }

    public function down(): void
    {
        Schema::table('assistant_conversations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('agent_id');
            $table->dropIndex(['state']);
            $table->dropColumn(['state', 'queued_at']);
        });
    }
};
