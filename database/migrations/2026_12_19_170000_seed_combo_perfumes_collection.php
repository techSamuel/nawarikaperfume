<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private function getPerfumes(): array
    {
        return [
            // Male / Unisex Perfume Collection
            ['name' => 'Bleu de Chanel', 'gender' => 'male', 'notes' => 'Grapefruit, Lemon, Mint, Incense, Cedarwood, Sandalwood'],
            ['name' => 'Dior Sauvage', 'gender' => 'male', 'notes' => 'Calabrian Bergamot, Sichuan Pepper, Lavender, Ambroxan'],
            ['name' => 'Creed Aventus', 'gender' => 'male', 'notes' => 'Pineapple, Blackcurrant, Birch, Oakmoss, Musk'],
            ['name' => 'Acqua Di Gio Profumo', 'gender' => 'male', 'notes' => 'Marine Notes, Bergamot, Rosemary, Incense, Patchouli'],
            ['name' => 'Versace Eros', 'gender' => 'male', 'notes' => 'Mint, Green Apple, Lemon, Tonka Bean, Vanilla'],
            ['name' => 'Hawas Fire', 'gender' => 'male', 'notes' => 'Spicy Cinnamon, Bergamot, Cardamom, Amber, Woody Musk'],
            ['name' => 'Azzaro The Most Wanted', 'gender' => 'male', 'notes' => 'Cardamom, Toffee Caramel, Amberwood'],
            ['name' => 'YSL', 'gender' => 'male', 'notes' => 'Apple, Ginger, Sage, Juniper Berries, Amberwood, Tonka'],
            ['name' => 'Stronger With You', 'gender' => 'male', 'notes' => 'Cardamom, Pink Pepper, Chestnut, Vanilla, Amber'],
            ['name' => 'Vampire Blood', 'gender' => 'unisex', 'notes' => 'Blood Orange, Dark Plum, Wild Berries, Warm Amber'],
            ['name' => 'SRK', 'gender' => 'male', 'notes' => 'Spicy Pepper, Bergamot, Warm Woods, Vetiver, Musk'],
            ['name' => 'Hawas Ice', 'gender' => 'male', 'notes' => 'Frozen Apple, Italian Lemon, Star Anise, Plum, Musk'],
            ['name' => 'Le Male Gaultier', 'gender' => 'male', 'notes' => 'Lavender, Mint, Cardamom, Cinnamon, Vanilla'],
            ['name' => 'Xerjoff Naxos', 'gender' => 'unisex', 'notes' => 'Lavender, Bergamot, Honey, Cinnamon, Tobacco, Vanilla'],
            ['name' => 'Cool Water', 'gender' => 'male', 'notes' => 'Sea Water, Mint, Lavender, Rosemary, Sandalwood'],
            ['name' => 'Imagination', 'gender' => 'unisex', 'notes' => 'Citron, Calabrian Bergamot, Neroli, Ginger, Black Tea'],
            ['name' => 'Lataffa Khamrah', 'gender' => 'unisex', 'notes' => 'Cinnamon, Nutmeg, Dates, Praline, Vanilla, Amberwood'],
            ['name' => 'Stronger with you Absolutely', 'gender' => 'male', 'notes' => 'Rum, Elemi, Lavender, Chestnut, Madagascar Vanilla'],

            // Female Perfume Collection
            ['name' => 'Gucci Flora Gorgeous Gardenia', 'gender' => 'female', 'notes' => 'Pear Blossom, White Gardenia, Jasmine, Brown Sugar'],
            ['name' => 'YSL Black Opium', 'gender' => 'female', 'notes' => 'Black Coffee, White Flowers, Pear, Vanilla, Cedar'],
            ['name' => 'Miss Dior', 'gender' => 'female', 'notes' => 'Peony, Rose, Lily of the Valley, Iris, Soft Musk'],
            ['name' => 'Burberry Her', 'gender' => 'female', 'notes' => 'Strawberry, Raspberry, Blackberry, Jasmine, Amber'],
            ['name' => 'Ariana Grande Cloud', 'gender' => 'female', 'notes' => 'Lavender, Pear, Whipped Cream, Coconut, Praline, Musk'],
            ['name' => "Victoria's Secret Bombshell", 'gender' => 'female', 'notes' => 'Passionfruit, Grapefruit, Peony, Vanilla Orchid'],
            ['name' => 'Carolina Herrera Good Girl', 'gender' => 'female', 'notes' => 'Almond, Coffee, Tuberose, Jasmine, Cocoa, Tonka Bean'],
            ['name' => 'Tommy Girl', 'gender' => 'female', 'notes' => 'Apple Blossom, Tangerine, Honeysuckle, Rose, Cedar'],
            ['name' => 'Baccarat Rouge', 'gender' => 'female', 'notes' => 'Saffron, Jasmine, Amberwood, Ambergris, Fir Resin'],
            ['name' => 'Lataffa Yara Pink', 'gender' => 'female', 'notes' => 'Orchid, Heliotrope, Tangerine, Tropical Fruits, Vanilla, Musk'],
            ['name' => 'Chanel Coco', 'gender' => 'female', 'notes' => 'Orange, Bergamot, Rose, Jasmine, Patchouli, White Musk'],
            ['name' => 'Vampire Blood', 'gender' => 'female', 'notes' => 'Blood Orange, Wild Strawberry, Red Rose, Sweet Musk'],
        ];
    }

    public function up(): void
    {
        $now = now();
        $nextOrder = (int) (DB::table('combo_perfumes')->max('sort_order') ?? 0) + 1;

        foreach ($this->getPerfumes() as $item) {
            $exists = DB::table('combo_perfumes')
                ->where('name', $item['name'])
                ->where('gender', $item['gender'])
                ->exists();

            if (!$exists) {
                DB::table('combo_perfumes')->insert([
                    'name' => $item['name'],
                    'gender' => $item['gender'],
                    'notes' => $item['notes'],
                    'image' => null,
                    'sort_order' => $nextOrder++,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        foreach ($this->getPerfumes() as $item) {
            DB::table('combo_perfumes')
                ->where('name', $item['name'])
                ->where('gender', $item['gender'])
                ->delete();
        }
    }
};
