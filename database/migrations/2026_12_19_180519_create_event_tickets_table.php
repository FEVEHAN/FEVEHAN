<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            /* The code on the ticket (XXXX-XXXX): what the door checks. */
            $table->string('code', 16)->unique();
            /* The link of the ticket page; signed, never expiring (the event is the limit). */
            $table->string('token', 64)->unique();
            $table->string('holder_name', 120)->nullable();
            /* Closed until the order is paid; opened (and e-mailed) when it is. */
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('checked_in_at')->nullable();
            $table->foreignId('checked_in_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['product_id', 'issued_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_tickets');
    }
};
