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
                ->where(function ($q) {
                    $q->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit');
                })
                ->latest()
                ->get()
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
