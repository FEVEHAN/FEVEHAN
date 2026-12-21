<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var list<string> */
    private const TABLES = ['coupons', 'blog_posts', 'pages', 'campaigns', 'categories', 'scents', 'authors'];

    /**
     * Deleting in the panel moves a coupon, an article, a page, a campaign,
     * a category, a scent or an author to the trash instead of erasing it:
     * the new column is empty for every existing row, so nothing changes
     * for the records already there, and the administrator can restore.
     */
    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropSoftDeletes();
            });
        }
    }
};
