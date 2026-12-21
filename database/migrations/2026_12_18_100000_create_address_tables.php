<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Turkish address data (database/data/address: 81 provinces, districts,
     * neighbourhoods with postal codes) and the customers' address book.
     * The ids are the source data's ids (province = plate code).
     */
    public function up(): void
    {
        Schema::create('cities', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();
            $table->string('name', 60);
        });

        Schema::create('districts', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();
            $table->unsignedSmallInteger('city_id');
            $table->string('name', 60);

            $table->foreign('city_id')->references('id')->on('cities')->cascadeOnDelete();
            $table->index(['city_id', 'name']);
        });

        Schema::create('places', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();
            $table->unsignedInteger('district_id');
            $table->string('name', 100);
            $table->string('postal_code', 5)->nullable();

            $table->foreign('district_id')->references('id')->on('districts')->cascadeOnDelete();
            $table->index(['district_id', 'name']);
        });

        Schema::create('addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 40);
            $table->string('first_name', 80);
            $table->string('last_name', 80);
            $table->string('phone', 20);
            $table->string('phone_country', 2)->default('TR');
            $table->unsignedSmallInteger('city_id');
            $table->unsignedInteger('district_id');
            $table->unsignedInteger('place_id')->nullable();
            $table->string('line');
            $table->string('postal_code', 5)->nullable();
            $table->string('delivery_note', 200)->nullable();
            $table->string('billing_type', 12)->default('individual');
            $table->string('national_id', 11)->nullable();
            $table->string('company')->nullable();
            $table->string('tax_office', 80)->nullable();
            $table->string('tax_number', 11)->nullable();
            $table->boolean('e_invoice')->default(false);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_billing_default')->default(false);
            $table->timestamps();

            $table->foreign('city_id')->references('id')->on('cities');
            $table->foreign('district_id')->references('id')->on('districts');
            $table->foreign('place_id')->references('id')->on('places')->nullOnDelete();
            $table->index(['user_id', 'is_default']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('addresses');
        Schema::dropIfExists('places');
        Schema::dropIfExists('districts');
        Schema::dropIfExists('cities');
    }
};
