<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class FloatingChatWidgetTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_admin_can_view_and_save_floating_chat_settings(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->get(route('admin.settings.index', ['tab' => 'chat']))
            ->assertStatus(200)
            ->assertSee('Floating WhatsApp & Messenger Chat Buttons', false);

        $response = $this->actingAs($admin)->post(route('admin.settings.store'), [
            'current_tab' => 'chat',
            'floating_chat_enabled' => '1',
            'whatsapp_enabled' => '1',
            'whatsapp_number' => '01884031111',
            'whatsapp_label' => 'WhatsApp Support',
            'whatsapp_prefill_message' => 'Hi! Checking {page_title}',
            'whatsapp_bg_color' => '#128C7E',
            'whatsapp_text_color' => '#ffffff',
            'messenger_enabled' => '1',
            'messenger_username' => 'nawarikastore',
            'messenger_label' => 'Chat on Messenger',
            'messenger_bg_color' => '#006AFF',
            'messenger_text_color' => '#ffffff',
            'floating_chat_display_mode' => 'icon_and_text',
            'floating_chat_layout' => 'stacked',
            'floating_chat_size' => 'large',
            'floating_chat_shape' => 'rounded',
            'floating_chat_animation' => 'float',
            'floating_chat_visibility' => 'all',
            'floating_chat_bottom_offset' => '30',
            'floating_chat_right_offset' => '20',
            'floating_chat_gap' => '12',
            'floating_chat_hide_mobile_labels' => '1',
        ]);

        $response->assertRedirect(route('admin.settings.index', ['tab' => 'chat']));
        $this->assertEquals('WhatsApp Support', Setting::where('key', 'whatsapp_label')->value('value'));
        $this->assertEquals('nawarikastore', Setting::where('key', 'messenger_username')->value('value'));
        $this->assertEquals('rounded', Setting::where('key', 'floating_chat_shape')->value('value'));
    }

    public function test_storefront_renders_customized_whatsapp_and_messenger_buttons(): void
    {
        $category = Category::create([
            'name' => 'Perfumes',
            'slug' => 'perfumes',
            'is_active' => true,
        ]);

        $product = Product::create([
            'name' => 'Dior Sauvage',
            'category_id' => $category->id,
            'price' => 1500,
            'stock' => 10,
            'is_active' => true,
        ]);

        $pairs = [
            'floating_chat_enabled' => '1',
            'whatsapp_enabled' => '1',
            'whatsapp_number' => '01884031111',
            'whatsapp_label' => 'Order via WhatsApp',
            'whatsapp_prefill_message' => 'Hello about {page_title} at {page_url}',
            'whatsapp_bg_color' => '#128C7E',
            'whatsapp_text_color' => '#ffffff',
            'messenger_enabled' => '1',
            'messenger_username' => 'nawarikastore',
            'messenger_label' => 'Message Us',
            'messenger_bg_color' => '#006AFF',
            'messenger_text_color' => '#ffffff',
            'floating_chat_display_mode' => 'icon_and_text',
            'floating_chat_layout' => 'launcher',
            'floating_chat_size' => 'large',
            'floating_chat_shape' => 'pill',
            'floating_chat_animation' => 'pulse',
            'floating_chat_visibility' => 'all',
            'floating_chat_bottom_offset' => '28',
            'floating_chat_right_offset' => '22',
            'floating_chat_gap' => '12',
            'floating_chat_launcher_label' => 'Need Help?',
            'floating_chat_launcher_color' => '#7c3aed',
        ];

        foreach ($pairs as $k => $v) {
            Setting::updateOrCreate(['key' => $k], ['value' => $v]);
        }
        Cache::forget('site_settings');

        $response = $this->get(route('product.show', $product->slug));

        $response->assertStatus(200);
        $response->assertSee('id="floatingChatWidget"', false);
        $response->assertSee('fc-layout-launcher', false);
        $response->assertSee('fc-size-large', false);
        $response->assertSee('https://wa.me/8801884031111?text=', false);
        $response->assertSee('https://m.me/nawarikastore', false);
        $response->assertSee('Order via WhatsApp');
        $response->assertSee('Message Us');
        $response->assertSee('Need Help?');
        $response->assertSee('--fc-bottom: 28px; --fc-right: 22px; --fc-gap: 12px;', false);
    }

    public function test_floating_chat_widget_can_be_disabled_and_supports_icon_only_mode(): void
    {
        Setting::updateOrCreate(['key' => 'floating_chat_enabled'], ['value' => '1']);
        Setting::updateOrCreate(['key' => 'whatsapp_enabled'], ['value' => '1']);
        Setting::updateOrCreate(['key' => 'whatsapp_number'], ['value' => '8801884031111']);
        Setting::updateOrCreate(['key' => 'whatsapp_label'], ['value' => 'Hidden Label']);
        Setting::updateOrCreate(['key' => 'messenger_enabled'], ['value' => '0']);
        Setting::updateOrCreate(['key' => 'floating_chat_display_mode'], ['value' => 'icon_only']);
        Cache::forget('site_settings');

        $response = $this->get(route('home'));
        $response->assertStatus(200);
        $response->assertSee('fc-mode-icon_only', false);
        $response->assertSee('floating-chat-whatsapp', false);
        $response->assertDontSee('floating-chat-messenger', false);
        $response->assertDontSee('<span class="fc-label">Hidden Label</span>', false);

        // Disable widget globally
        Setting::updateOrCreate(['key' => 'floating_chat_enabled'], ['value' => '0']);
        Cache::forget('site_settings');

        $this->get(route('home'))
            ->assertStatus(200)
            ->assertDontSee('id="floatingChatWidget"', false);
    }
}
