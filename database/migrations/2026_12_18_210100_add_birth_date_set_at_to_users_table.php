<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When the birth date was written: the birthday points need it on file
     * for 30 days (docs/30-operations/50-loyalty.md § 3), so a date typed
     * the day before cannot collect them.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('birth_date_set_at')->nullable()->after('birth_date');
        });

        DB::table('users')->whereNotNull('birth_date')->update(['birth_date_set_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('birth_date_set_at');
        });
    }
};
