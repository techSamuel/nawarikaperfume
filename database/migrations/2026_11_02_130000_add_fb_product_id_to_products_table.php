<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use App\Models\Product;
use App\Models\Setting;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('products', 'fb_product_id')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('fb_product_id', 50)->nullable()->after('id')->index();
            });
        }

        // Set default catalog base product ID setting if not present
        if (!Setting::where('key', 'catalog_base_product_id')->exists()) {
            Setting::create([
                'key' => 'catalog_base_product_id',
                'value' => '40109574718641534',
            ]);
        }

        // Automatically assign High-to-Low Product IDs based on existing sort order
        $base = 40109574718641534;
        $products = \Illuminate\Support\Facades\DB::table('products')->orderBy('sort_order', 'asc')->orderBy('id', 'asc')->get();
        foreach ($products as $i => $product) {
            if (empty($product->fb_product_id)) {
                \Illuminate\Support\Facades\DB::table('products')->where('id', $product->id)->update([
                    'fb_product_id' => (string) ($base - $i),
                ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('products', 'fb_product_id')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropIndex(['fb_product_id']);
                $table->dropColumn('fb_product_id');
            });
        }

        Setting::where('key', 'catalog_base_product_id')->delete();
    }
};
