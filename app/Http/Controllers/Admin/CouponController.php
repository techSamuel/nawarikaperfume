<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use Illuminate\Http\Request;

class CouponController extends Controller
{
    public function index()
    {
        $coupons = Coupon::latest()->paginate(20);
        return view('admin.coupons.index', compact('coupons'));
    }

    public function store(Request $request)
    {
        $request->merge([
            'code' => strtoupper(trim((string) $request->input('code', ''))),
        ]);

        $validated = $request->validate([
            'code' => 'required|string|max:50|alpha_dash|unique:coupons,code',
            'type' => 'required|in:fixed,percent',
            'value' => 'required|numeric|min:1',
            'min_order_amount' => 'nullable|numeric|min:0',
            'max_discount' => 'nullable|numeric|min:0',
            'usage_limit' => 'nullable|integer|min:1',
            'expires_at' => 'nullable|date',
            'is_active' => 'nullable|boolean',
        ]);

        if ($validated['type'] === 'percent' && (float) $validated['value'] > 90) {
            return back()->withInput()->withErrors(['value' => 'Percentage discount cannot exceed 90%.']);
        }

        Coupon::create([
            'code' => strtoupper(trim($validated['code'])),
            'type' => $validated['type'],
            'value' => $validated['value'],
            'min_order_amount' => ($validated['min_order_amount'] ?? null) ?: null,
            'max_discount' => ($validated['max_discount'] ?? null) ?: null,
            'usage_limit' => ($validated['usage_limit'] ?? null) ?: null,
            'expires_at' => ($validated['expires_at'] ?? null) ?: null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return back()->with('success', 'Promo code "' . strtoupper(trim($validated['code'])) . '" created successfully.');
    }

    public function update(Request $request, Coupon $coupon)
    {
        $request->merge([
            'code' => strtoupper(trim((string) $request->input('code', $coupon->code))),
        ]);

        $validated = $request->validate([
            'code' => 'required|string|max:50|alpha_dash|unique:coupons,code,' . $coupon->id,
            'type' => 'required|in:fixed,percent',
            'value' => 'required|numeric|min:1',
            'min_order_amount' => 'nullable|numeric|min:0',
            'max_discount' => 'nullable|numeric|min:0',
            'usage_limit' => 'nullable|integer|min:1',
            'expires_at' => 'nullable|date',
            'is_active' => 'nullable|boolean',
            'reset_usage' => 'nullable|boolean',
        ]);

        if ($validated['type'] === 'percent' && (float) $validated['value'] > 90) {
            return back()->withInput()->withErrors(['value' => 'Percentage discount cannot exceed 90%.']);
        }

        $updateData = [
            'code' => strtoupper(trim($validated['code'])),
            'type' => $validated['type'],
            'value' => $validated['value'],
            'min_order_amount' => ($validated['min_order_amount'] ?? null) !== null && $validated['min_order_amount'] !== '' ? $validated['min_order_amount'] : null,
            'max_discount' => ($validated['max_discount'] ?? null) !== null && $validated['max_discount'] !== '' ? $validated['max_discount'] : null,
            'usage_limit' => ($validated['usage_limit'] ?? null) !== null && $validated['usage_limit'] !== '' ? (int) $validated['usage_limit'] : null,
            'expires_at' => ($validated['expires_at'] ?? null) ?: null,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $coupon->is_active,
        ];

        if ($request->boolean('reset_usage')) {
            $updateData['used_count'] = 0;
        }

        $coupon->update($updateData);
        \Illuminate\Support\Facades\Cache::forget('popup_banner_coupon_' . $coupon->id);
        \Illuminate\Support\Facades\Cache::forget('active_popup_banners_v1');

        return back()->with('success', "Promo code \"{$coupon->code}\" updated successfully.");
    }

    public function toggle(Coupon $coupon)
    {
        $coupon->update(['is_active' => !$coupon->is_active]);
        \Illuminate\Support\Facades\Cache::forget('popup_banner_coupon_' . $coupon->id);
        \Illuminate\Support\Facades\Cache::forget('active_popup_banners_v1');
        return back()->with('success', "Promo code {$coupon->code} " . ($coupon->is_active ? 'activated.' : 'paused.'));
    }

    public function destroy(Coupon $coupon)
    {
        $code = $coupon->code;
        \Illuminate\Support\Facades\Cache::forget('popup_banner_coupon_' . $coupon->id);
        \Illuminate\Support\Facades\Cache::forget('active_popup_banners_v1');
        $coupon->delete();
        return back()->with('success', "Promo code {$code} deleted.");
    }
}
