<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Editorial content: the blog (posts, categories, tags, authors),
     * campaigns, editable pages (legal texts) and the key–value settings.
     * Section slugs (/blog/<slug>/, /kampanyalar/<slug>/) are JSON per language.
     */
    public function up(): void
    {
        Schema::create('authors', function (Blueprint $table) {
            $table->id();
            $table->json('name');
            $table->json('slug');
            $table->json('role')->nullable();
            $table->json('bio')->nullable();
            $table->json('members')->nullable();
            $table->string('avatar')->nullable();
            $table->string('shape', 20)->nullable();
            $table->string('tone', 20)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->json('seo_title')->nullable();
            $table->json('seo_description')->nullable();
            $table->timestamps();
        });

        Schema::create('blog_categories', function (Blueprint $table) {
            $table->id();
            $table->json('name');
            $table->json('slug');
            $table->json('description')->nullable();
            $table->string('icon', 30)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->json('seo_title')->nullable();
            $table->json('seo_description')->nullable();
            $table->timestamps();
        });

        Schema::create('blog_tags', function (Blueprint $table) {
            $table->id();
            $table->json('name');
            $table->json('slug');
            $table->timestamps();
        });

        Schema::create('blog_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blog_category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('author_id')->nullable()->constrained()->nullOnDelete();
            $table->json('title');
            $table->json('slug');
            $table->json('excerpt')->nullable();
            $table->json('body')->nullable();
            $table->json('summary')->nullable();
            $table->unsignedSmallInteger('reading_minutes')->default(1);
            $table->string('shape', 20)->nullable();
            $table->string('tone', 20)->nullable();
            $table->string('cover_image')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->unsignedInteger('view_count')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('revised_at')->nullable();
            $table->json('seo_title')->nullable();
            $table->json('seo_description')->nullable();
            $table->timestamps();

            $table->index('published_at');
            $table->index(['blog_category_id', 'published_at']);
        });

        Schema::create('blog_post_tag', function (Blueprint $table) {
            $table->foreignId('blog_post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('blog_tag_id')->constrained()->cascadeOnDelete();

            $table->primary(['blog_post_id', 'blog_tag_id']);
        });

        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->json('name');
            $table->json('slug');
            $table->json('lead')->nullable();
            $table->json('body')->nullable();
            $table->json('terms')->nullable();
            $table->json('period_label')->nullable();
            $table->json('cta_label')->nullable();
            $table->json('cta_url')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('coupon_code', 40)->nullable();
            $table->string('shape', 20)->nullable();
            $table->string('tone', 20)->nullable();
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->json('seo_title')->nullable();
            $table->json('seo_description')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'ends_at']);
        });

        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->json('title');
            $table->json('description')->nullable();
            $table->json('lead')->nullable();
            $table->json('summary')->nullable();
            $table->json('body')->nullable();
            $table->json('updated_label')->nullable();
            $table->string('version', 10)->nullable();
            $table->date('effective_at')->nullable();
            $table->json('history')->nullable();
            $table->boolean('is_published')->default(true);
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80)->unique();
            $table->json('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('pages');
        Schema::dropIfExists('campaigns');
        Schema::dropIfExists('blog_post_tag');
        Schema::dropIfExists('blog_posts');
        Schema::dropIfExists('blog_tags');
        Schema::dropIfExists('blog_categories');
        Schema::dropIfExists('authors');
    }
};
