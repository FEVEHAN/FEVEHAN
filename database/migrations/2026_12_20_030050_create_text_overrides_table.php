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
        Schema::create('text_overrides', function (Blueprint $table) {
            $table->id();
            $table->string('locale', 5);
            $table->char('source_hash', 40);
            $table->text('source');
            $table->text('value');
            $table->timestamps();

            $table->unique(['locale', 'source_hash']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('text_overrides');
    }
};
