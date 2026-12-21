<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Who changed what and when in the panel: the person, the event, the
     * record (with a readable label that outlives it) and the changed
     * columns, old and new. Passwords, tokens and keys are never written.
     * Kept two years (model:prune).
     */
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 20)->index();
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->string('subject_label', 190)->nullable();
            $table->json('changes')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
