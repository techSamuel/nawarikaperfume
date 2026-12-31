<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('order_items') && !Schema::hasColumn('order_items', 'share_url')) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->string('share_url', 1000)->nullable()->after('bottle_type');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('order_items') && Schema::hasColumn('order_items', 'share_url')) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->dropColumn('share_url');
            });
        }
    }
};
