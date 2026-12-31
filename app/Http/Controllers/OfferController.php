<?php

namespace App\Http\Controllers;

use App\Models\Coupon;
use App\Models\Offer;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Support\Facades\Schema;

class OfferController extends Controller
{
    public function index()
    {
        $offers = Schema::hasTable('offers')
            ? Offer::live()->with(['products.category'])->ordered()->get()
            : collect();

        $coupons = Schema::hasTable('coupons')
            ? Coupon::where('is_active', true)
                ->where(function ($q) {
                    $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
                })
                ->latest()
                ->get()
                ->sortBy(fn (Coupon $c) => ($c->usage_limit !== null && $c->used_count >= $c->usage_limit) ? 1 : 0)
                ->values()
            : collect();

        $pickerProducts = Product::with('category')
            ->active()
            ->inStock()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $globalDelivery = (float) Setting::get('global_delivery_charge', 70);

        return view('offers', compact('offers', 'coupons', 'pickerProducts', 'globalDelivery'));
    }
}
