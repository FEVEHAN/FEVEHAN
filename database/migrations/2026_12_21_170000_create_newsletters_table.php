<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('newsletters', function (Blueprint $table): void {
            $table->id();
            $table->string('subject');
            $table->string('preheader')->nullable();
            $table->string('heading')->nullable();
            $table->string('image')->nullable();
            $table->string('image_alt')->nullable();
            $table->text('body');
            $table->json('product_ids')->nullable();
            $table->string('coupon_code')->nullable();
            $table->string('button_label')->nullable();
            $table->string('button_url')->nullable();
            $table->string('locale', 8)->default('tr');
            $table->json('audiences');
            $table->string('status')->default('draft')->index();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('recipients_total')->default(0);
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('notification_log', function (Blueprint $table): void {
            $table->foreignId('newsletter_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('notification_log', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('newsletter_id');
        });

        Schema::dropIfExists('newsletters');
    }
};
