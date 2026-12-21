<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Services\ProductSeoContentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProductSeoAndViewsTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_renames_single_perfumes_for_seo_with_bangla_descriptions_and_preserves_slugs(): void
    {
        $bleu15 = Product::where('slug', 'bleu-de-chanel-15ml')->firstOrFail();
        $missDior30 = Product::where('slug', 'miss-dior-30ml')->firstOrFail();
        $vampireUnisex = Product::where('slug', 'vampire-blood-unisex-6ml')->firstOrFail();

        // SEO-friendly English titles & Bangla titles
        $this->assertSame('Bleu de Chanel Inspired Perfume for Men – 15ml', $bleu15->name);
        $this->assertStringContainsString('ব্লু দ্য শ্যানেল', (string) $bleu15->name_bn);
        $this->assertSame('Bleu de Chanel', $bleu15->perfume_name);

        $this->assertSame('Miss Dior Inspired Perfume for Women – 30ml', $missDior30->name);
        $this->assertStringContainsString('নারীদের জন্য', (string) $missDior30->name_bn);

        $this->assertSame('Vampire Blood Inspired Unisex Perfume – 6ml', $vampireUnisex->name);
        $this->assertStringContainsString('ইউনিসেক্স', (string) $vampireUnisex->name_bn);

        // Clear structured Bangla descriptions with Bangla notes & usage
        $this->assertStringContainsString('এক নজরে:', $bleu15->description);
        $this->assertStringContainsString('ঘ্রাণের নোটস (Fragrance Notes):', $bleu15->description);
        $this->assertStringContainsString('কেন কিনবেন:', $bleu15->description);
        $this->assertStringContainsString('ব্যবহারবিধি:', $bleu15->description);
        $this->assertStringContainsString('ক্যাশ অন ডেলিভারি', $bleu15->description);
        $this->assertSame($bleu15->description, $bleu15->description_bn);

        // Clean emoji-free meta description helper
        $meta = $bleu15->seo_description;
        $this->assertNotEmpty($meta);
        $this->assertStringNotContainsString('📌', $meta);
        $this->assertStringNotContainsString("\n", $meta);
    }

    public function test_combo_products_get_seo_titles_bangla_descriptions_and_command_supports_dry_run_and_restore(): void
    {
        $cat = Category::firstOrCreate(['slug' => 'perfume-combo'], ['name' => 'Perfume Combo', 'is_active' => true]);
        $dior = Product::where('slug', 'dior-sauvage-30ml')->firstOrFail();
        $hawas = Product::where('slug', 'hawas-fire-30ml')->firstOrFail();

        $combo = Product::create([
            'category_id' => $cat->id,
            'name' => 'Nawarika world best 7 Perfume Combo',
            'slug' => 'nawarika-world-best-7-perfume-combo',
            'description' => 'Old placeholder text',
            'price' => 1299,
            'sale_price' => 999,
            'stock' => 20,
            'is_active' => true,
        ]);

        $linkedCombo = Product::create([
            'category_id' => $cat->id,
            'name' => 'Men Duo 30ml Combo',
            'slug' => 'men-duo-30ml-combo',
            'description' => 'Old duo description',
            'price' => 899,
            'stock' => 15,
            'is_active' => true,
        ]);
        $linkedCombo->comboItems()->attach([
            $dior->id => ['quantity' => 1, 'sort_order' => 1],
            $hawas->id => ['quantity' => 1, 'sort_order' => 2],
        ]);

        // Dry run does not mutate
        $this->artisan('products:seo-rewrite', ['--only' => 'combo', '--dry-run' => true])->assertExitCode(0);
        $this->assertSame('Nawarika world best 7 Perfume Combo', $combo->fresh()->name);

        // Real run rewrites combos while keeping slugs unchanged
        $this->artisan('products:seo-rewrite', ['--only' => 'combo'])->assertExitCode(0);

        $combo->refresh();
        $linkedCombo->refresh();

        $this->assertSame('nawarika-world-best-7-perfume-combo', $combo->slug);
        $this->assertSame('Nawarika World Best Perfume Combo – 7 Pcs Inspired Set', $combo->name);
        $this->assertStringContainsString('৭টি ইন্সপায়ার্ড পারফিউম', $combo->description);
        $this->assertStringContainsString('কম্বোতে যা যা পাচ্ছেন:', $combo->description);

        $this->assertStringContainsString('Dior Sauvage & Hawas Fire Inspired', $linkedCombo->name);
        $this->assertStringContainsString('ডিওর সভাজ (Dior Sauvage)', $linkedCombo->description);
        $this->assertStringContainsString('হাওয়াস ফায়ার (Hawas Fire)', $linkedCombo->description);
        $this->assertStringContainsString('মোট পরিমাণ: ৬০ মি.লি.', $linkedCombo->description);

        // Idempotent on second run
        $firstComboName = $combo->name;
        $this->artisan('products:seo-rewrite', ['--only' => 'combo'])->assertExitCode(0);
        $this->assertSame($firstComboName, $combo->fresh()->name);

        // Restore brings back original title & description from backup table
        $this->artisan('products:seo-rewrite', ['--restore' => true])->assertExitCode(0);
        $this->assertSame('Nawarika world best 7 Perfume Combo', $combo->fresh()->name);
        $this->assertSame('Old placeholder text', $combo->fresh()->description);
    }

    public function test_product_page_size_switcher_and_utf8_xml_feed_work_with_seo_titles(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);

        $bleu15 = Product::where('slug', 'bleu-de-chanel-15ml')->firstOrFail();

        $res = $this->get(route('product.show', $bleu15->slug));
        $res->assertOk();
        $res->assertSee('Bleu de Chanel Inspired Perfume for Men – 15ml');
        $res->assertSee('Choose Bottle Size');
        $res->assertSee('5ml');
        $res->assertSee('6ml');
        $res->assertSee('15ml');
        $res->assertSee('30ml');
        $res->assertSee('Long-Lasting Inspired');
        $res->assertSee('এক নজরে:');

        // Facebook Catalog XML parses cleanly with Bangla UTF-8 descriptions
        $xmlRes = $this->get('/facebook-catalog.xml');
        $xmlRes->assertOk();
        $parsed = @simplexml_load_string($xmlRes->getContent());
        $this->assertNotFalse($parsed, 'Facebook catalog XML must remain valid UTF-8 XML with Bangla descriptions');
        $this->assertStringContainsString('Bleu de Chanel Inspired Perfume for Men', $xmlRes->getContent());
    }

    public function test_home_cart_checkout_combo_and_confirmation_views_render_conversion_upgrades(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);
        Setting::updateOrCreate(['key' => 'free_delivery_threshold'], ['value' => '600']);
        Setting::updateOrCreate(['key' => 'whatsapp_number'], ['value' => '01711223344']);
        Cache::forget('site_settings');

        // Home page shows trust strip, quick-shop pills, and updated perfume replacement FAQ
        $home = $this->get(route('home'));
        $home->assertOk();
        $home->assertSee('Check Before You Pay');
        $home->assertSee("Men's Perfumes", false);
        $home->assertSee('ভাঙা, লিক বা ভুল পারফিউম পেলে রিপ্লেসমেন্ট পলিসি কী?');
        $home->assertDontSee('ইলেক্ট্রনিক পণ্যের ক্ষেত্রে এটি প্রযোজ্য');

        // Custom Combo page renders Auto-Fill Top Picks helper
        $comboPage = $this->get(route('custom-combo.index'));
        $comboPage->assertOk();
        $comboPage->assertSee('Auto-Fill Top Picks');

        // Cart & Full Checkout render dynamic Free Delivery threshold (৳600) and bilingual COD
        $bleu15 = Product::where('slug', 'bleu-de-chanel-15ml')->firstOrFail();
        $this->postJson(route('cart.add', $bleu15->id), ['quantity' => 1])->assertOk();

        $cart = $this->get(route('cart.index'));
        $cart->assertOk();
        $cart->assertSee('Quick Checkout (1 Step)');
        $cart->assertSee('৳251'); // 600 - 349 remaining for FREE Delivery

        $checkout = $this->get(route('checkout.index'));
        $checkout->assertOk();
        $checkout->assertSee('Delivery Details / ডেলিভারি তথ্য');
        $checkout->assertSee('inputmode="tel"', false);
        $checkout->assertSee('FREE Delivery');

        // Confirmation page shows 3-step next actions, Track Order, and WhatsApp Support
        $order = Order::create([
            'order_number' => 'ORD-SEO-9001',
            'name' => 'Tanvir Ahmed',
            'phone' => '01711223344',
            'address' => 'Banani, Dhaka',
            'city' => 'Dhaka',
            'subtotal' => 349,
            'shipping' => 70,
            'total' => 419,
            'status' => 'pending',
            'payment_method' => 'cod',
            'payment_status' => 'pending',
        ]);

        $conf = $this->get(route('order.confirmation', $order->order_number));
        $conf->assertOk();
        $conf->assertSee('What Happens Next');
        $conf->assertSee('Track Order');
        $conf->assertSee('WhatsApp Support');
    }
}
