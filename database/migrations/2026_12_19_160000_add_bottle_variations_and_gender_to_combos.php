<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('combo_bottle_variations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->string('image')->nullable();
            $table->string('description')->nullable();
            $table->integer('sort_order')->default(0)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::table('combo_perfumes', function (Blueprint $table) {
            $table->string('gender', 20)->default('unisex')->after('name')->index();
        });

        // Seed default bottle variations (6ml, 15ml, 30ml)
        if (DB::table('combo_bottle_variations')->count() === 0) {
            $now = now();
            DB::table('combo_bottle_variations')->insert([
                [
                    'name' => '6ml',
                    'image' => null,
                    'description' => 'Pocket roll-on / atomizer 6ml bottle',
                    'sort_order' => 1,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'name' => '15ml',
                    'image' => null,
                    'description' => 'Compact travel spray 15ml bottle',
                    'sort_order' => 2,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'name' => '30ml',
                    'image' => null,
                    'description' => 'Signature full 30ml spray bottle',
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
        Schema::table('combo_perfumes', function (Blueprint $table) {
            $table->dropIndex(['gender']);
            $table->dropColumn('gender');
        });

        Schema::dropIfExists('combo_bottle_variations');
    }
};
