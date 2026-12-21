<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** A scent family has its own page in the root namespace (/odunsu/): the slug column and its rows in "slugs". */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scent_families', fn (Blueprint $table) => $table->text('slug')->nullable());

        foreach (DB::table('scent_families')->get() as $family) {
            $slugs = [];

            foreach ((array) json_decode((string) $family->name, true) as $locale => $name) {
                if (filled($name)) {
                    $slugs[$locale] = Str::slug($name, '-', $locale);
                }
            }

            DB::table('scent_families')->where('id', $family->id)->update(['slug' => json_encode($slugs)]);

            foreach ($slugs as $locale => $slug) {
                DB::table('slugs')->insert(['locale' => $locale, 'slug' => $slug, 'sluggable_type' => 'App\\Models\\ScentFamily', 'sluggable_id' => $family->id, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        DB::table('slugs')->where('sluggable_type', 'App\\Models\\ScentFamily')->delete();
        Schema::table('scent_families', fn (Blueprint $table) => $table->dropColumn('slug'));
    }
};
