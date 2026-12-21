<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StorefrontLanguageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);
    }

    private function createAdmin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_admin_can_configure_default_storefront_language_and_admin_panel_stays_english(): void
    {
        $admin = $this->createAdmin();

        // Admin General settings page renders the Default Storefront Language selector in English
        $settingsPage = $this->actingAs($admin)->get(route('admin.settings.index', ['tab' => 'general']));
        $settingsPage->assertOk();
        $settingsPage->assertSee('name="default_language"', false);
        $settingsPage->assertSee('Default Storefront Language');
        $settingsPage->assertSee('Admin Panel always stays in English');

        // Save Bangla as default storefront language
        $saveRes = $this->actingAs($admin)->post(route('admin.settings.store'), [
            'current_tab' => 'general',
            'site_name' => 'Nawarika',
            'default_language' => 'bn',
        ]);
        $saveRes->assertRedirect(route('admin.settings.index', ['tab' => 'general']));
        $this->assertSame('bn', Setting::get('default_language'));

        // Even with default_language=bn AND session/cookie set to bn, Admin Panel stays English
        $adminInBnSession = $this->actingAs($admin)
            ->withSession(['app_locale' => 'bn'])
            ->withCookie('app_locale', 'bn')
            ->get(route('admin.settings.index', ['tab' => 'general']));

        $adminInBnSession->assertOk();
        $this->assertSame('en', app()->getLocale());
        $adminInBnSession->assertSee('General Settings');
        $adminInBnSession->assertSee('Default Storefront Language');

        $adminOrders = $this->actingAs($admin)
            ->withSession(['app_locale' => 'bn'])
            ->get(route('admin.orders.index'));
        $adminOrders->assertOk();
        $this->assertSame('en', app()->getLocale());
    }

    public function test_guest_inherits_admin_default_bangla_and_can_switch_language_from_navbar(): void
    {
        Setting::updateOrCreate(['key' => 'default_language'], ['value' => 'bn']);
        Cache::forget('site_settings');

        // Fresh guest gets Bangla storefront automatically + visible navbar EN/বাং switcher
        $homeBn = $this->get(route('home'));
        $homeBn->assertOk();
        $homeBn->assertSee('<html lang="bn"', false);
        $homeBn->assertSee(route('language.switch', 'en'), false);
        $homeBn->assertSee(route('language.switch', 'bn'), false);
        $homeBn->assertSee('শপ');
        $homeBn->assertSee('অর্ডার ট্র্যাক');
        $homeBn->assertSee('কাস্টম কম্বো');

        // Switching to English via navbar link sets session + cookie and overrides default_language=bn
        $switchToEn = $this->from(route('home'))->get(route('language.switch', 'en'));
        $switchToEn->assertRedirect(route('home'));
        $switchToEn->assertSessionHas('app_locale', 'en');
        $switchToEn->assertCookie('app_locale', 'en');

        $homeEn = $this->withSession(['app_locale' => 'en'])->get(route('home'));
        $homeEn->assertOk();
        $homeEn->assertSee('<html lang="en"', false);
        $homeEn->assertSee('Track Order');
        $homeEn->assertSee('Cash on Delivery');

        // Switching back to Bangla via navbar link works
        $switchToBn = $this->from(route('shop'))->get(route('language.switch', 'bn'));
        $switchToBn->assertRedirect(route('shop'));
        $switchToBn->assertSessionHas('app_locale', 'bn');
        $switchToBn->assertCookie('app_locale', 'bn');

        // Invalid locale does not overwrite session
        $this->withSession(['app_locale' => 'bn'])->get('/language/fr');
        $this->assertSame('bn', session('app_locale'));
    }

    public function test_bangla_mode_translates_storefront_ui_without_touching_product_name_or_description(): void
    {
        $category = Category::firstOrCreate(
            ['slug' => 'test-perfume-cat'],
            ['name' => 'Test Perfume', 'is_active' => true]
        );

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Exact Untouched Perfume Title 30ml',
            'name_bn' => 'SHOULD NEVER OVERRIDE TITLE',
            'slug' => 'exact-untouched-perfume-30ml',
            'description' => 'Exact untouched product description body text.',
            'description_bn' => 'SHOULD NEVER OVERRIDE DESCRIPTION',
            'price' => 499,
            'stock' => 25,
            'is_active' => true,
            'is_featured' => true,
        ]);

        // Product page in Bangla mode: UI is Bangla, product title & description are untouched
        $productBn = $this->withSession(['app_locale' => 'bn'])
            ->get(route('product.show', $product->slug));
        $productBn->assertOk();
        $productBn->assertSee('<html lang="bn"', false);
        $productBn->assertSee('Exact Untouched Perfume Title 30ml');
        $productBn->assertSee('Exact untouched product description body text.');
        $productBn->assertDontSee('SHOULD NEVER OVERRIDE TITLE');
        $productBn->assertDontSee('SHOULD NEVER OVERRIDE DESCRIPTION');
        $productBn->assertSee('এখনই অর্ডার করুন — ক্যাশ অন ডেলিভারি');
        $productBn->assertSee('স্ক্রিনশট রিভিউ');
        $productBn->assertSee('স্পেসিফিকেশন');

        // Shop page in Bangla mode: filter UI is Bangla, product title untouched
        $shopBn = $this->withSession(['app_locale' => 'bn'])->get(route('shop'));
        $shopBn->assertOk();
        $shopBn->assertSee('Exact Untouched Perfume Title 30ml');
        $shopBn->assertDontSee('SHOULD NEVER OVERRIDE TITLE');
        $shopBn->assertSee('পারফিউম ফিল্টার করুন');
        $shopBn->assertSee('ফিল্টার');

        // Other storefront pages render cleanly in Bangla
        $this->withSession(['app_locale' => 'bn'])->get(route('custom-combo.index'))
            ->assertOk()
            ->assertSee('কাস্টম কম্বো');

        $this->withSession(['app_locale' => 'bn'])->get(route('cart.index'))
            ->assertOk()
            ->assertSee('শপিং কার্ট');

        $this->withSession(['app_locale' => 'bn'])->get(route('order.track.page'))
            ->assertOk()
            ->assertSee('আপনার অর্ডার ট্র্যাক করুন');

        $this->withSession(['app_locale' => 'bn'])->get(route('contact'))
            ->assertOk()
            ->assertSee('যোগাযোগ করুন');

        $this->withSession(['app_locale' => 'bn'])->get(route('faq'))
            ->assertOk()
            ->assertSee('সচরাচর জিজ্ঞাসা');

        $this->withSession(['app_locale' => 'bn'])->get(route('login'))
            ->assertOk()
            ->assertSee('<html lang="bn"', false)
            ->assertSee('আবারও স্বাগতম')
            ->assertSee(route('language.switch', 'en'), false);

        $this->withSession(['app_locale' => 'bn'])->get(route('register'))
            ->assertOk()
            ->assertSee('<html lang="bn"', false)
            ->assertSee('নতুন অ্যাকাউন্ট তৈরি করুন');
    }

    public function test_track_order_api_localizes_status_and_payment_method(): void
    {
        $order = Order::create([
            'order_number' => 'ORD-LANG-1001',
            'name' => 'Karim Uddin',
            'phone' => '01799887766',
            'address' => 'Dhanmondi, Dhaka',
            'city' => 'Dhaka',
            'subtotal' => 499,
            'shipping' => 70,
            'total' => 569,
            'status' => 'pending',
            'payment_method' => 'cod',
            'payment_status' => 'pending',
        ]);

        $bnRes = $this->withSession(['app_locale' => 'bn'])
            ->getJson(route('order.track', ['query' => $order->order_number]));
        $bnRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('orders.0.status_label', 'পেন্ডিং')
            ->assertJsonPath('orders.0.payment_method', 'ক্যাশ অন ডেলিভারি');

        $enRes = $this->withSession(['app_locale' => 'en'])
            ->getJson(route('order.track', ['query' => $order->order_number]));
        $enRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('orders.0.status_label', 'Pending')
            ->assertJsonPath('orders.0.payment_method', 'Cash on Delivery');
    }
}
