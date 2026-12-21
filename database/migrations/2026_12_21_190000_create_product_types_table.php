<?php

use App\Enums\ProductType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_types', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->nullable()->unique();
            $table->string('behavior');
            $table->json('name');
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        // No foreign key: rebuilding products on SQLite would cascade into its child tables.
        Schema::table('products', function (Blueprint $table): void {
            $table->unsignedBigInteger('product_type_id')->nullable()->index();
        });

        foreach (ProductType::cases() as $position => $case) {
            $id = DB::table('product_types')->insertGetId([
                'key' => $case->value,
                'behavior' => $case->value,
                'name' => json_encode([
                    'tr' => $case->labelKey(),
                    'en' => __($case->labelKey(), [], 'en'),
                ], JSON_UNESCAPED_UNICODE),
                'sort' => $position + 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('products')->where('type', $case->value)->update(['product_type_id' => $id]);
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropIndex(['product_type_id']);
            $table->dropColumn('product_type_id');
        });

        Schema::dropIfExists('product_types');
    }
};
