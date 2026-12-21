<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What an article page shows beyond its text (pages_content.py ›
     * article, blog_tag): the cover's alternative text, the how-to video
     * and where it sits in the text, the team member who checked the
     * article, the products it talks about (one of them shown inside the
     * text), a topic page's lead, and a tag's own lead and search texts.
     */
    public function up(): void
    {
        Schema::table('blog_posts', function (Blueprint $table) {
            $table->json('cover_alt')->nullable()->after('cover_image');
            $table->json('video')->nullable()->after('cover_alt');
            $table->unsignedSmallInteger('media_after')->nullable()->after('video');
            $table->string('reviewer', 120)->nullable()->after('author_id');
        });

        Schema::table('blog_categories', function (Blueprint $table) {
            $table->json('lead')->nullable()->after('description');
        });

        Schema::table('blog_tags', function (Blueprint $table) {
            $table->json('description')->nullable()->after('slug');
            $table->json('seo_title')->nullable()->after('description');
            $table->json('seo_description')->nullable()->after('seo_title');
            $table->unsignedSmallInteger('sort')->default(0)->after('seo_description');
        });

        Schema::create('blog_post_product', function (Blueprint $table) {
            $table->foreignId('blog_post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_inline')->default(false);

            $table->primary(['blog_post_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_post_product');

        Schema::table('blog_tags', function (Blueprint $table) {
            $table->dropColumn(['description', 'seo_title', 'seo_description', 'sort']);
        });

        Schema::table('blog_categories', function (Blueprint $table) {
            $table->dropColumn('lead');
        });

        Schema::table('blog_posts', function (Blueprint $table) {
            $table->dropColumn(['cover_alt', 'video', 'media_after', 'reviewer']);
        });
    }
};
