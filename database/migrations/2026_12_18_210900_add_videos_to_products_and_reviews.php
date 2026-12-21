<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** products.video: {src, poster, captions}, the gallery's last slide; reviews.video: a customer's video. Paths on the public disk. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->json('video')->nullable()->after('alt_tone');
        });
        Schema::table('reviews', function (Blueprint $table): void {
            $table->string('video')->nullable()->after('photos');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('video');
        });
        Schema::table('reviews', function (Blueprint $table): void {
            $table->dropColumn('video');
        });
    }
};
