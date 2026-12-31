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

    public function toggle(Coupon $coupon)
    {
        $coupon->update(['is_active' => !$coupon->is_active]);
        \Illuminate\Support\Facades\Cache::forget('popup_banner_coupon_' . $coupon->id);
        return back()->with('success', "Promo code {$coupon->code} " . ($coupon->is_active ? 'activated.' : 'paused.'));
    }

    public function destroy(Coupon $coupon)
    {
        $code = $coupon->code;
        \Illuminate\Support\Facades\Cache::forget('popup_banner_coupon_' . $coupon->id);
        $coupon->delete();
        return back()->with('success', "Promo code {$code} deleted.");
    }
}
