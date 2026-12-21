<?php

use App\Services\ProductSeoContentService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('products', 'perfume_name')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('perfume_name', 150)->nullable()->index()->after('bottle_size');
            });
        }

        if (!Schema::hasTable('product_seo_backups')) {
            Schema::create('product_seo_backups', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('product_id')->unique();
                $table->string('name')->nullable();
                $table->string('name_bn')->nullable();
                $table->longText('description')->nullable();
                $table->longText('description_bn')->nullable();
                $table->timestamps();
            });
        }

        // Rewrite titles + Bangla descriptions. Slugs are never changed (ads / indexed URLs stay valid).
        // Originals are saved in product_seo_backups; restore with: php artisan products:seo-rewrite --restore
        try {
            app(ProductSeoContentService::class)->rewriteAll(false);
        } catch (\Throwable $e) {
            Log::warning('Product SEO rewrite skipped: ' . $e->getMessage());
        }
    }

    public function down(): void
    {
        try {
            app(ProductSeoContentService::class)->restoreAll();
        } catch (\Throwable $e) {
            // ignore
        }

        Schema::dropIfExists('product_seo_backups');

        if (Schema::hasColumn('products', 'perfume_name')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('perfume_name');
            });
        }
    }
};
