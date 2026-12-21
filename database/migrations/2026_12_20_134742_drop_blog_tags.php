<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Blog tags are gone from the shop (the tag pages never went live): the
 * tag table and its link to the posts are dropped, with the addresses and
 * activity lines that named a tag.
 */
return new class extends Migration
{
    private const MODEL = 'App\\Models\\BlogTag';

    public function up(): void
    {
        foreach (['slugs', 'slug_redirects'] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->where('sluggable_type', self::MODEL)->delete();
            }
        }

        if (Schema::hasTable('activity_logs')) {
            DB::table('activity_logs')->where('subject_type', self::MODEL)->delete();
        }

        Schema::dropIfExists('blog_post_tag');
        Schema::dropIfExists('blog_tags');
    }

    public function down(): void
    {
        Schema::create('blog_tags', function (Blueprint $table) {
            $table->id();
            $table->json('name');
            $table->json('slug');
            $table->json('description')->nullable();
            $table->json('seo_description')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('blog_post_tag', function (Blueprint $table) {
            $table->foreignId('blog_post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('blog_tag_id')->constrained()->cascadeOnDelete();

            $table->primary(['blog_post_id', 'blog_tag_id']);
        });
    }
};
