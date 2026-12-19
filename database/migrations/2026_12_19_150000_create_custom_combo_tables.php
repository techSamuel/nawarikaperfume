<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('combo_packs', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('bottle_size', 50);
            $table->unsignedInteger('item_count');
            $table->decimal('price', 10, 2);
            $table->decimal('original_price', 10, 2)->nullable();
            $table->decimal('delivery_charge', 10, 2)->nullable();
            $table->string('image')->nullable();
            $table->string('badge_text', 80)->nullable();
            $table->text('description')->nullable();
            $table->integer('sort_order')->default(0)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('combo_perfumes', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('notes')->nullable();
            $table->string('image')->nullable();
            $table->integer('sort_order')->default(0)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        // Seed starter customizable combo packs if table is empty
        if (DB::table('combo_packs')->count() === 0) {
            $now = now();
            DB::table('combo_packs')->insert([
                [
                    'name' => '8 Pcs 6ml Custom Combo',
                    'bottle_size' => '6ml',
                    'item_count' => 8,
                    'price' => 999.00,
                    'original_price' => 1400.00,
                    'delivery_charge' => null,
                    'badge_text' => 'Most Popular',
                    'description' => 'Pick any 8 fragrances in 6ml pocket atomizers.',
                    'sort_order' => 1,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'name' => '4 Pcs 15ml Custom Combo',
                    'bottle_size' => '15ml',
                    'item_count' => 4,
                    'price' => 1199.00,
                    'original_price' => 1600.00,
                    'delivery_charge' => null,
                    'badge_text' => 'Best Value',
                    'description' => 'Choose any 4 perfumes in 15ml travel bottles.',
                    'sort_order' => 2,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'name' => '2 Pcs 30ml Custom Combo',
                    'bottle_size' => '30ml',
                    'item_count' => 2,
                    'price' => 1399.00,
                    'original_price' => 1800.00,
                    'delivery_charge' => null,
                    'badge_text' => 'Signature Duo',
                    'description' => 'Select any 2 full 30ml signature bottles.',
                    'sort_order' => 3,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('combo_perfumes');
        Schema::dropIfExists('combo_packs');
    }
};
