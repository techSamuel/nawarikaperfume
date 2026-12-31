<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('order_items') && !Schema::hasColumn('order_items', 'bottle_type')) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->string('bottle_type', 20)->nullable()->after('product_name');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('order_items') && Schema::hasColumn('order_items', 'bottle_type')) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->dropColumn('bottle_type');
            });
        }
    }
};
