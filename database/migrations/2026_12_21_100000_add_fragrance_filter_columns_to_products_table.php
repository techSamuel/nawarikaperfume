<?php

use App\Services\ProductFilterMetadataService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (!Schema::hasColumn('products', 'gender')) {
                $table->string('gender', 20)->nullable()->index()->after('category_id');
            }
            if (!Schema::hasColumn('products', 'bottle_size')) {
                $table->string('bottle_size', 30)->nullable()->index()->after('gender');
            }
            if (!Schema::hasColumn('products', 'scent_notes')) {
                $table->text('scent_notes')->nullable()->after('description_bn');
            }
            if (!Schema::hasColumn('products', 'fragrance_family')) {
                $table->string('fragrance_family', 180)->nullable()->index()->after('scent_notes');
            }
            if (!Schema::hasColumn('products', 'occasion')) {
                $table->string('occasion', 180)->nullable()->after('fragrance_family');
            }
        });

        try {
            app(ProductFilterMetadataService::class)->backfillAllProducts(false);
        } catch (\Throwable $e) {
            // Safe fallback if running in an isolated schema state
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $cols = array_filter(
                ['gender', 'bottle_size', 'scent_notes', 'fragrance_family', 'occasion'],
                fn (string $col) => Schema::hasColumn('products', $col)
            );
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
