<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('combo_bottle_variations', function (Blueprint $table) {
            $table->decimal('label_x', 5, 2)->nullable()->after('image');
            $table->decimal('label_y', 5, 2)->nullable()->after('label_x');
            $table->decimal('label_w', 5, 2)->nullable()->after('label_y');
            $table->decimal('label_h', 5, 2)->nullable()->after('label_w');
        });

        Schema::create('combo_perfume_stickers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('combo_perfume_id')->constrained('combo_perfumes')->onDelete('cascade');
            $table->foreignId('combo_bottle_variation_id')->constrained('combo_bottle_variations')->onDelete('cascade');
            $table->string('sticker_image');
            $table->string('generated_image')->nullable();
            $table->timestamps();

            $table->unique(['combo_perfume_id', 'combo_bottle_variation_id'], 'perfume_variation_unique');
        });

        if (!DB::table('settings')->where('key', 'regular_product_bottle_mockup_enabled')->exists()) {
            DB::table('settings')->insert([
                'key' => 'regular_product_bottle_mockup_enabled',
                'value' => '0',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('combo_perfume_stickers');

        Schema::table('combo_bottle_variations', function (Blueprint $table) {
            $table->dropColumn(['label_x', 'label_y', 'label_w', 'label_h']);
        });

        DB::table('settings')->where('key', 'regular_product_bottle_mockup_enabled')->delete();
    }
};
