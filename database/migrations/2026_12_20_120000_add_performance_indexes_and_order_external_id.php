<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function addIndexSafely(string $table, array|string $columns, string $indexName): void
    {
        try {
            Schema::table($table, function (Blueprint $blueprint) use ($columns, $indexName) {
                $blueprint->index($columns, $indexName);
            });
        } catch (\Throwable $e) {
            // Index already exists or driver skipped duplicate index creation.
        }
    }

    private function dropIndexSafely(string $table, string $indexName): void
    {
        try {
            Schema::table($table, function (Blueprint $blueprint) use ($indexName) {
                $blueprint->dropIndex($indexName);
            });
        } catch (\Throwable $e) {
            // Index already removed.
        }
    }

    public function up(): void
    {
        if (!Schema::hasColumn('orders', 'external_id')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->string('external_id', 64)->nullable()->after('fbc');
            });
        }

        $this->addIndexSafely('orders', 'order_number', 'orders_order_number_idx');
        $this->addIndexSafely('orders', 'phone', 'orders_phone_idx');
        $this->addIndexSafely('orders', 'status', 'orders_status_idx');

        $this->addIndexSafely('products', ['is_active', 'sort_order'], 'products_active_sort_idx');
        $this->addIndexSafely('products', ['is_active', 'is_featured', 'featured_order'], 'products_active_featured_idx');
        $this->addIndexSafely('products', ['category_id', 'is_active'], 'products_cat_active_idx');
        $this->addIndexSafely('products', 'stock', 'products_stock_idx');

        $this->addIndexSafely('product_reviews', ['product_id', 'is_approved'], 'product_reviews_prod_approved_idx');
        $this->addIndexSafely('visitor_logs', ['ip_address', 'visited_at'], 'visitor_logs_ip_visited_idx');
    }

    public function down(): void
    {
        $this->dropIndexSafely('orders', 'orders_order_number_idx');
        $this->dropIndexSafely('orders', 'orders_phone_idx');
        $this->dropIndexSafely('orders', 'orders_status_idx');

        $this->dropIndexSafely('products', 'products_active_sort_idx');
        $this->dropIndexSafely('products', 'products_active_featured_idx');
        $this->dropIndexSafely('products', 'products_cat_active_idx');
        $this->dropIndexSafely('products', 'products_stock_idx');

        $this->dropIndexSafely('product_reviews', 'product_reviews_prod_approved_idx');
        $this->dropIndexSafely('visitor_logs', 'visitor_logs_ip_visited_idx');

        if (Schema::hasColumn('orders', 'external_id')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('external_id');
            });
        }
    }
};
