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
                if (!Schema::hasColumn('products', 'embedding_vector')) {
                    $table->longText('embedding_vector')->nullable()->after('featured_order');
                }
                if (!Schema::hasColumn('products', 'embedding_hash')) {
                    $table->string('embedding_hash', 32)->nullable()->after('embedding_vector');
                }
                if (!Schema::hasColumn('products', 'embedding_updated_at')) {
                    $table->timestamp('embedding_updated_at')->nullable()->after('embedding_hash');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table) {
                $cols = [];
                foreach (['embedding_updated_at', 'embedding_hash', 'embedding_vector'] as $c) {
                    if (Schema::hasColumn('products', $c)) {
                        $cols[] = $c;
                    }
                }
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
