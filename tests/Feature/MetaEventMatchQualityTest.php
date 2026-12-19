<?php

namespace Tests\Feature;

use App\Jobs\SendFacebookCapiEvent;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MetaEventMatchQualityTest extends TestCase
{
    use RefreshDatabase;

    private function configureMeta(): void
    {
        Setting::updateOrCreate(['key' => 'fb_pixel_id'], ['value' => '1769412337419122']);
        Setting::updateOrCreate(['key' => 'capi_token'], ['value' => 'EAATESTTOKEN12345']);
        Cache::forget('site_settings');
    }

    public function test_first_time_ad_landing_sets_fbp_fbc_ext_id_and_sends_rich_viewcontent_capi(): void
    {
        $this->configureMeta();
        Http::fake(['https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);

        $category = Category::create(['name' => 'Perfume', 'slug' => 'perfume', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Bleu de Chanel 15ml',
            'slug' => 'bleu-de-chanel-15ml-emq-test',
            'price' => 349,
            'stock' => 10,
            'is_active' => true,
        ]);

        $response = $this->withHeaders([
            'User-Agent' => 'Mozilla/5.0 EMQTestBrowser',
        ])->get('/product/' . $product->slug . '?fbclid=IwAR_TEST_CLICK_123');

        $response->assertStatus(200);
        $response->assertCookie('_fbp');
        $response->assertCookie('_fbc');
        $response->assertCookie('_ext_id');

        // Verify browser Pixel init includes Manual Advanced Matching (country + external_id)
        $response->assertSee("fbq('init', '1769412337419122', {", false);
        $response->assertSee('"external_id":', false);
        $response->assertSee('"country":', false);

        // Verify CAPI ViewContent request carried fbp, fbc, external_id, country, IP, UA
        Http::assertSent(function ($request) {
            if (!str_contains($request->url(), '1769412337419122/events')) {
                return false;
            }
            $event = $request->data()['data'][0] ?? [];
            $userData = $event['user_data'] ?? [];

            return ($event['event_name'] ?? null) === 'ViewContent'
                && !empty($event['event_id'])
                && !empty($userData['fbp'])
                && str_starts_with($userData['fbp'], 'fb.1.')
                && !empty($userData['fbc'])
                && str_contains($userData['fbc'], 'IwAR_TEST_CLICK_123')
                && !empty($userData['external_id'][0])
                && !empty($userData['country'][0])
                && !empty($userData['client_ip_address'])
                && ($userData['client_user_agent'] ?? null) === 'Mozilla/5.0 EMQTestBrowser';
        });
    }

    public function test_authenticated_user_sends_full_hashed_em_ph_fn_ln_external_id_on_pixel_and_capi(): void
    {
        $this->configureMeta();
        Http::fake(['https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);

        $user = User::factory()->create([
            'name' => 'Samuel Hasan',
            'email' => 'Samuel@Example.com',
            'phone' => '01711223344',
        ]);

        $category = Category::create(['name' => 'Perfume', 'slug' => 'perfume', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Dior Sauvage 30ml',
            'slug' => 'dior-sauvage-30ml-emq-test',
            'price' => 499,
            'stock' => 10,
            'is_active' => true,
        ]);

        $res = $this->actingAs($user)->get(route('product.show', $product->slug));
        $res->assertStatus(200);

        $expectedEm = hash('sha256', 'samuel@example.com');
        $expectedPh = hash('sha256', '8801711223344');
        $expectedFn = hash('sha256', 'samuel');
        $expectedLn = hash('sha256', 'hasan');
        $expectedExt = hash('sha256', 'user_' . $user->id);

        $res->assertSee($expectedEm, false);
        $res->assertSee($expectedPh, false);
        $res->assertSee($expectedFn, false);
        $res->assertSee($expectedLn, false);
        $res->assertSee($expectedExt, false);

        Http::assertSent(function ($request) use ($expectedEm, $expectedPh, $expectedFn, $expectedLn, $expectedExt) {
            $userData = $request->data()['data'][0]['user_data'] ?? [];
            return ($userData['em'][0] ?? null) === $expectedEm
                && ($userData['ph'][0] ?? null) === $expectedPh
                && ($userData['fn'][0] ?? null) === $expectedFn
                && ($userData['ln'][0] ?? null) === $expectedLn
                && ($userData['external_id'][0] ?? null) === $expectedExt;
        });
    }

    public function test_checkout_extracts_city_and_sends_high_emq_order_submitted_capi(): void
    {
        $this->configureMeta();
        Http::fake(['https://graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);

        $category = Category::create(['name' => 'Perfume', 'slug' => 'perfume', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Hawas Fire 15ml',
            'slug' => 'hawas-fire-15ml-emq-test',
            'price' => 349,
            'stock' => 15,
            'is_active' => true,
        ]);

        // Add to cart
        $this->post(route('cart.add', $product->id), ['quantity' => 1]);

        // Submit checkout order
        $this->post(route('checkout.store'), [
            'name' => 'Rahim Uddin',
            'phone' => '01812345678',
            'email' => 'rahim@example.com',
            'address' => 'House 12, Road 5, Dhanmondi, Dhaka',
        ])->assertRedirect();

        $order = Order::latest()->first();
        $this->assertNotNull($order);
        $this->assertEquals('dhaka', $order->city);

        Http::assertSent(function ($request) use ($order) {
            $event = $request->data()['data'][0] ?? [];
            $userData = $event['user_data'] ?? [];

            return ($event['event_name'] ?? null) === 'OrderSubmitted'
                && ($event['event_id'] ?? null) === $order->order_number
                && ($userData['ph'][0] ?? null) === hash('sha256', '8801812345678')
                && ($userData['em'][0] ?? null) === hash('sha256', 'rahim@example.com')
                && ($userData['fn'][0] ?? null) === hash('sha256', 'rahim')
                && ($userData['ln'][0] ?? null) === hash('sha256', 'uddin')
                && ($userData['ct'][0] ?? null) === hash('sha256', 'dhaka')
                && !empty($userData['external_id'][0])
                && !empty($userData['fbp']);
        });
    }
}
