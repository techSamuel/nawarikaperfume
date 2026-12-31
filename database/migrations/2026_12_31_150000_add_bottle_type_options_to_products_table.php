<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table) {
                if (!Schema::hasColumn('products', 'bottle_type_option')) {
                    $table->string('bottle_type_option', 20)->nullable()->after('bottle_size');
                }
                if (!Schema::hasColumn('products', 'default_bottle_type')) {
                    $table->string('default_bottle_type', 20)->nullable()->after('bottle_type_option');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table) {
                $cols = [];
                if (Schema::hasColumn('products', 'bottle_type_option')) {
                    $cols[] = 'bottle_type_option';
                }
                if (Schema::hasColumn('products', 'default_bottle_type')) {
                    $cols[] = 'default_bottle_type';
                }
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
