<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The catalogue: families, notes, categories, scents, products with
     * their variants, images and notes, the root-namespace slugs and the
     * shopper signals around a product (views, questions, stock alerts).
     * JSON columns marked "translatable" hold {"tr": …, "en": …}.
     */
    public function up(): void
    {
        Schema::create('scent_families', function (Blueprint $table) {
            $table->id();
            $table->string('key', 20)->unique();
            $table->json('name');
            $table->json('description')->nullable();
            $table->json('notes')->nullable();
            $table->json('neighbours')->nullable();
            $table->string('shape', 20)->nullable();
            $table->string('tone', 20)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('scent_notes', function (Blueprint $table) {
            $table->id();
            $table->json('name');
            $table->json('slug');
            $table->foreignId('scent_family_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('tier')->default(1);
            $table->json('lead')->nullable();
            $table->json('content')->nullable();
            $table->string('shape', 20)->nullable();
            $table->string('tone', 20)->nullable();
            $table->boolean('is_published')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->json('seo_title')->nullable();
            $table->json('seo_description')->nullable();
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->json('name');
            $table->json('slug');
            $table->json('lead')->nullable();
            $table->json('description')->nullable();
            $table->json('guide')->nullable();
            $table->json('faq')->nullable();
            $table->string('shape', 20)->nullable();
            $table->string('tone', 20)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->json('seo_title')->nullable();
            $table->json('seo_description')->nullable();
            $table->timestamps();

            $table->index(['parent_id', 'is_active', 'sort']);
        });

        Schema::create('scents', function (Blueprint $table) {
            $table->id();
            $table->json('name');
            $table->json('slug');
            $table->json('lead')->nullable();
            $table->json('content')->nullable();
            $table->foreignId('scent_family_id')->nullable()->constrained()->nullOnDelete();
            $table->string('shape', 20)->nullable();
            $table->string('tone', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->json('seo_title')->nullable();
            $table->json('seo_description')->nullable();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('scent_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('scent_family_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20)->index();
            $table->json('kind_name')->nullable();
            $table->json('name');
            $table->json('slug');
            $table->json('notes_summary')->nullable();
            $table->json('summary')->nullable();
            $table->json('description')->nullable();
            $table->json('details')->nullable();
            $table->string('status', 12)->default('active');
            $table->string('availability', 16)->default('available');
            $table->date('available_at')->nullable();
            $table->string('badge', 16)->nullable();
            $table->json('burn_time')->nullable();
            $table->unsignedTinyInteger('intensity')->nullable();
            $table->unsignedTinyInteger('warmth')->nullable();
            $table->unsignedTinyInteger('spread')->nullable();
            $table->json('rooms')->nullable();
            $table->string('shape', 20)->nullable();
            $table->string('tone', 20)->nullable();
            $table->string('alt_tone', 20)->nullable();
            $table->decimal('rating_avg', 2, 1)->nullable();
            $table->unsignedInteger('rating_count')->default(0);
            $table->unsignedInteger('sales_90d')->default(0);
            $table->boolean('is_subscribable')->default(false);
            $table->boolean('is_personalizable')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->json('seo_title')->nullable();
            $table->json('seo_description')->nullable();
            $table->text('search_text')->nullable();
            $table->timestamps();

            $table->index(['status', 'availability']);
            $table->index(['category_id', 'status', 'sort']);
            $table->index('published_at');
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('sku', 40)->unique();
            $table->json('name');
            $table->string('size_code', 20)->nullable();
            $table->unsignedInteger('price');
            $table->unsignedInteger('compare_at_price')->nullable();
            $table->integer('stock')->nullable();
            $table->unsignedInteger('low_stock_threshold')->nullable();
            $table->unsignedInteger('weight_grams')->nullable();
            $table->json('burn_time')->nullable();
            $table->boolean('is_default')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['product_id', 'sort']);
        });

        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->json('alt')->nullable();
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['product_id', 'sort']);
        });

        Schema::create('product_scent_note', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('scent_note_id')->constrained()->cascadeOnDelete();
            $table->string('tier', 8)->default('heart');
            $table->unsignedSmallInteger('sort')->default(0);

            $table->unique(['product_id', 'scent_note_id']);
            $table->index(['scent_note_id', 'tier']);
        });

        /* Root namespace (decision 0058): one slug per language for each product, category and scent. */
        Schema::create('slugs', function (Blueprint $table) {
            $table->id();
            $table->string('locale', 5);
            $table->string('slug', 160);
            $table->morphs('sluggable');
            $table->timestamps();

            $table->unique(['locale', 'slug']);
            $table->unique(['sluggable_type', 'sluggable_id', 'locale']);
        });

        Schema::create('slug_redirects', function (Blueprint $table) {
            $table->id();
            $table->string('locale', 5);
            $table->string('slug', 160);
            $table->morphs('sluggable');
            $table->timestamps();

            $table->unique(['locale', 'slug']);
        });

        Schema::create('product_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('session_id', 100)->nullable()->index();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->timestamp('viewed_at')->useCurrent();

            $table->index(['user_id', 'viewed_at']);
            $table->index(['product_id', 'viewed_at']);
        });

        Schema::create('product_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('author_name', 80)->nullable();
            $table->string('email')->nullable();
            $table->string('locale', 5)->default('tr');
            $table->text('question');
            $table->text('answer')->nullable();
            $table->string('status', 12)->default('pending');
            $table->unsignedInteger('helpful_count')->default(0);
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();

            $table->index(['product_id', 'status', 'answered_at']);
        });

        Schema::create('stock_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('email');
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('alternative_product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('locale', 5)->default('tr');
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();

            $table->index(['product_id', 'notified_at']);
            $table->index(['email', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_alerts');
        Schema::dropIfExists('product_questions');
        Schema::dropIfExists('product_views');
        Schema::dropIfExists('slug_redirects');
        Schema::dropIfExists('slugs');
        Schema::dropIfExists('product_scent_note');
        Schema::dropIfExists('product_images');
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('products');
        Schema::dropIfExists('scents');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('scent_notes');
        Schema::dropIfExists('scent_families');
    }
};
