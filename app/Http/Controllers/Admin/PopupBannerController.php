<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PopupBanner;
use App\Services\ImageOptimizationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class PopupBannerController extends Controller
{
    public function store(Request $request)
    {
        $validated = $this->validateBanner($request);

        $imagePath = null;
        if ($request->hasFile('image')) {
            $imagePath = app(ImageOptimizationService::class)->storeOptimized($request->file('image'), 'settings', 1200, 82);
        }

        $aiPath = trim((string) ($validated['ai_image_path'] ?? ''));
        if (!in_array($aiPath, [PopupBanner::AI_IMAGE_STOREFRONT_OFFERS, PopupBanner::AI_IMAGE_OFFERS_PAGE], true)) {
            $aiPath = ($validated['pages'] ?? '') === 'offers_only'
                ? PopupBanner::AI_IMAGE_OFFERS_PAGE
                : PopupBanner::AI_IMAGE_STOREFRONT_OFFERS;
        }

        PopupBanner::create([
            'name' => trim((string) $validated['name']),
            'is_active' => $request->boolean('is_active', true),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'image' => $imagePath,
            'use_ai_image' => $request->boolean('use_ai_image', true),
            'ai_image_path' => $aiPath,
            'coupon_id' => !empty($validated['coupon_id']) ? (int) $validated['coupon_id'] : null,
            'badge' => trim((string) ($validated['badge'] ?? '')) ?: null,
            'title' => trim((string) ($validated['title'] ?? '')) ?: null,
            'text' => trim((string) ($validated['text'] ?? '')) ?: null,
            'show_button' => $request->boolean('show_button', true),
            'button_text' => trim((string) ($validated['button_text'] ?? '')) ?: null,
            'button_url' => trim((string) ($validated['button_url'] ?? '')) ?: null,
            'show_secondary_button' => $request->boolean('show_secondary_button', true),
            'secondary_button_text' => trim((string) ($validated['secondary_button_text'] ?? '')) ?: null,
            'secondary_button_url' => trim((string) ($validated['secondary_button_url'] ?? '')) ?: null,
            'delay_seconds' => max(0, min(30, (int) ($validated['delay_seconds'] ?? 3))),
            'frequency' => (string) ($validated['frequency'] ?? 'once_session'),
            'pages' => (string) ($validated['pages'] ?? 'all_except_offers'),
            'close_only_cross' => $request->boolean('close_only_cross', true),
            'version' => (string) time(),
        ]);

        Cache::forget('active_popup_banners_v1');

        return redirect()->route('admin.settings.index', ['tab' => 'popup'])
            ->with('success', 'Popup banner "' . trim((string) $validated['name']) . '" created successfully.');
    }

    public function update(Request $request, PopupBanner $popupBanner)
    {
        $validated = $this->validateBanner($request);

        $imagePath = $popupBanner->image;
        if ($request->boolean('remove_image') && $imagePath) {
            Storage::disk('public')->delete($imagePath);
            $imagePath = null;
        }
        if ($request->hasFile('image')) {
            if ($imagePath) {
                Storage::disk('public')->delete($imagePath);
            }
            $imagePath = app(ImageOptimizationService::class)->storeOptimized($request->file('image'), 'settings', 1200, 82);
        }

        $aiPath = trim((string) ($validated['ai_image_path'] ?? ''));
        if (!in_array($aiPath, [PopupBanner::AI_IMAGE_STOREFRONT_OFFERS, PopupBanner::AI_IMAGE_OFFERS_PAGE], true)) {
            $aiPath = ($validated['pages'] ?? '') === 'offers_only'
                ? PopupBanner::AI_IMAGE_OFFERS_PAGE
                : PopupBanner::AI_IMAGE_STOREFRONT_OFFERS;
        }

        $popupBanner->update([
            'name' => trim((string) $validated['name']),
            'is_active' => $request->boolean('is_active'),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'image' => $imagePath,
            'use_ai_image' => $request->boolean('use_ai_image'),
            'ai_image_path' => $aiPath,
            'coupon_id' => !empty($validated['coupon_id']) ? (int) $validated['coupon_id'] : null,
            'badge' => trim((string) ($validated['badge'] ?? '')) ?: null,
            'title' => trim((string) ($validated['title'] ?? '')) ?: null,
            'text' => trim((string) ($validated['text'] ?? '')) ?: null,
            'show_button' => $request->boolean('show_button'),
            'button_text' => trim((string) ($validated['button_text'] ?? '')) ?: null,
            'button_url' => trim((string) ($validated['button_url'] ?? '')) ?: null,
            'show_secondary_button' => $request->boolean('show_secondary_button'),
            'secondary_button_text' => trim((string) ($validated['secondary_button_text'] ?? '')) ?: null,
            'secondary_button_url' => trim((string) ($validated['secondary_button_url'] ?? '')) ?: null,
            'delay_seconds' => max(0, min(30, (int) ($validated['delay_seconds'] ?? 3))),
            'frequency' => (string) ($validated['frequency'] ?? 'once_session'),
            'pages' => (string) ($validated['pages'] ?? 'all_except_offers'),
            'close_only_cross' => $request->boolean('close_only_cross'),
            'version' => (string) time(),
        ]);

        Cache::forget('active_popup_banners_v1');

        return redirect()->route('admin.settings.index', ['tab' => 'popup'])
            ->with('success', 'Popup banner "' . $popupBanner->name . '" updated successfully.');
    }

    public function toggle(PopupBanner $popupBanner)
    {
        $popupBanner->update([
            'is_active' => !$popupBanner->is_active,
            'version' => (string) time(),
        ]);

        Cache::forget('active_popup_banners_v1');

        return redirect()->route('admin.settings.index', ['tab' => 'popup'])
            ->with('success', 'Popup banner "' . $popupBanner->name . '" is now ' . ($popupBanner->is_active ? 'Active' : 'Inactive') . '.');
    }

    public function destroy(PopupBanner $popupBanner)
    {
        $name = $popupBanner->name;
        if ($popupBanner->image && Storage::disk('public')->exists($popupBanner->image)) {
            Storage::disk('public')->delete($popupBanner->image);
        }
        $popupBanner->delete();

        Cache::forget('active_popup_banners_v1');

        return redirect()->route('admin.settings.index', ['tab' => 'popup'])
            ->with('success', 'Popup banner "' . $name . '" deleted.');
    }

    private function validateBanner(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:150',
            'is_active' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:-999|max:9999',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,avif|max:10240',
            'remove_image' => 'nullable|boolean',
            'use_ai_image' => 'nullable|boolean',
            'ai_image_path' => 'nullable|string|max:255',
            'coupon_id' => 'nullable|integer|exists:coupons,id',
            'badge' => 'nullable|string|max:120',
            'title' => 'nullable|string|max:200',
            'text' => 'nullable|string|max:2000',
            'show_button' => 'nullable|boolean',
            'button_text' => 'nullable|string|max:120',
            'button_url' => 'nullable|string|max:255',
            'show_secondary_button' => 'nullable|boolean',
            'secondary_button_text' => 'nullable|string|max:120',
            'secondary_button_url' => 'nullable|string|max:255',
            'delay_seconds' => 'nullable|integer|min:0|max:30',
            'frequency' => 'nullable|in:once_session,once_day,always',
            'pages' => 'nullable|in:all_except_offers,all,offers_only,home_only,home_and_shop',
            'close_only_cross' => 'nullable|boolean',
        ]);
    }
}
