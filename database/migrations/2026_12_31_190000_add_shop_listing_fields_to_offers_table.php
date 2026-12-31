<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('offers')) {
            Schema::table('offers', function (Blueprint $table) {
                if (!Schema::hasColumn('offers', 'show_in_shop')) {
                    $table->boolean('show_in_shop')->default(false)->after('is_active');
                    $table->index(['show_in_shop', 'is_active', 'sort_order'], 'offers_shop_active_sort_idx');
                }
                if (!Schema::hasColumn('offers', 'shop_category_id')) {
                    $table->foreignId('shop_category_id')
                        ->nullable()
                        ->after('show_in_shop')
                        ->constrained('categories')
                        ->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('offers')) {
            Schema::table('offers', function (Blueprint $table) {
                if (Schema::hasColumn('offers', 'shop_category_id')) {
                    $table->dropConstrainedForeignId('shop_category_id');
                }
                if (Schema::hasColumn('offers', 'show_in_shop')) {
                    $table->dropIndex('offers_shop_active_sort_idx');
                    $table->dropColumn('show_in_shop');
                }
            });
        }
    }
};
