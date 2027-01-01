<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('offers') && !Schema::hasColumn('offers', 'product_image')) {
            Schema::table('offers', function (Blueprint $table) {
                $table->string('product_image')->nullable()->after('image');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('offers') && Schema::hasColumn('offers', 'product_image')) {
            Schema::table('offers', function (Blueprint $table) {
                $table->dropColumn('product_image');
            });
        }
    }
};
