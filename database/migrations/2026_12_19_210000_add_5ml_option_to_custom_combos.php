<?php

use App\Services\BottleMockupService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $disk = Storage::disk('public');

        $baseBottlePath = 'combos/variations/5ml-base-bottle.jpg';
        $hasBaseBottle = $disk->exists($baseBottlePath);

        $box = ['x' => 40.80, 'y' => 47.80, 'w' => 18.40, 'h' => 38.20];
        if ($hasBaseBottle) {
            $detected = app(BottleMockupService::class)->detectBlackStickerBox($disk->path($baseBottlePath));
            if ($detected) {
                $box = $detected;
            }
        }

        $variation = DB::table('combo_bottle_variations')->where('name', '5ml')->first();
        if ($variation) {
            $update = [
                'description' => $variation->description ?: 'Mini pocket spray 5ml bottle',
                'is_active' => true,
                'updated_at' => $now,
            ];
            if (empty($variation->image) && $hasBaseBottle) {
                $update['image'] = $baseBottlePath;
            }
            if ($variation->label_x === null && $hasBaseBottle) {
                $update['label_x'] = $box['x'];
                $update['label_y'] = $box['y'];
                $update['label_w'] = $box['w'];
                $update['label_h'] = $box['h'];
            }
            DB::table('combo_bottle_variations')->where('id', $variation->id)->update($update);
            $variationId = $variation->id;
        } else {
            $variationId = DB::table('combo_bottle_variations')->insertGetId([
                'name' => '5ml',
                'image' => $hasBaseBottle ? $baseBottlePath : null,
                'label_x' => $hasBaseBottle ? $box['x'] : null,
                'label_y' => $hasBaseBottle ? $box['y'] : null,
                'label_w' => $hasBaseBottle ? $box['w'] : null,
                'label_h' => $hasBaseBottle ? $box['h'] : null,
                'description' => 'Mini pocket spray 5ml bottle',
                'sort_order' => 0,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $packExists = DB::table('combo_packs')
            ->where('bottle_size', '5ml')
            ->where('item_count', 12)
            ->exists();

        if (!$packExists) {
            DB::table('combo_packs')->insert([
                'name' => '12 Pcs 5ml Custom Combo',
                'bottle_size' => '5ml',
                'item_count' => 12,
                'price' => 1050.00,
                'original_price' => null,
                'delivery_charge' => null,
                'badge_text' => '12 Pcs Mini',
                'description' => 'Pick any 12 mini 5ml spray perfumes from our collection.',
                'image' => $hasBaseBottle ? $baseBottlePath : null,
                'sort_order' => 0,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Attach provided SRK 5ml sample sticker & generated bottle mockup
        $srkPerfume = DB::table('combo_perfumes')->where('name', 'SRK')->first();
        $stickerPath = 'combos/stickers/5ml-srk-sample.png';
        $generatedPath = 'combos/generated/5ml-srk-sample.jpg';

        if ($srkPerfume && $disk->exists($stickerPath)) {
            $stickerExists = DB::table('combo_perfume_stickers')
                ->where('combo_perfume_id', $srkPerfume->id)
                ->where('combo_bottle_variation_id', $variationId)
                ->exists();

            if (!$stickerExists) {
                DB::table('combo_perfume_stickers')->insert([
                    'combo_perfume_id' => $srkPerfume->id,
                    'combo_bottle_variation_id' => $variationId,
                    'sticker_image' => $stickerPath,
                    'generated_image' => $disk->exists($generatedPath) ? $generatedPath : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        $variation = DB::table('combo_bottle_variations')->where('name', '5ml')->first();
        if ($variation) {
            DB::table('combo_perfume_stickers')->where('combo_bottle_variation_id', $variation->id)->delete();
            DB::table('combo_bottle_variations')->where('id', $variation->id)->delete();
        }

        DB::table('combo_packs')
            ->where('bottle_size', '5ml')
            ->where('item_count', 12)
            ->delete();
    }
};
