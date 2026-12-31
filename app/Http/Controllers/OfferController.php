<?php

namespace App\Http\Controllers;

use App\Models\Coupon;
use App\Models\Offer;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class OfferController extends Controller
{
    public function index()
    {
        $offers = Schema::hasTable('offers')
            ? Offer::live()->with(['products.category', 'shopCategory'])->ordered()->get()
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

    /**
     * Dedicated viewable & shareable single offer page (/offers/{slug}).
     * Supports pre-filled custom slot selections (?s=25:s,28:r) and fixed bottle choices (?fb=25:r)
     * so anyone opening a shared link immediately sees the exact customized setup.
     */
    public function show(Request $request, string $slug)
    {
        if (!Schema::hasTable('offers')) {
            abort(404);
        }

        $offer = Offer::with(['products.category', 'shopCategory'])
            ->where('slug', $slug)
            ->firstOrFail();

        $isAdmin = auth()->check() && method_exists(auth()->user(), 'isAdmin') && auth()->user()->isAdmin();
        if (!$offer->is_live && !$isAdmin) {
            abort(404);
        }

        $pickerProducts = Product::with('category')
            ->active()
            ->inStock()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $pickerById = $pickerProducts->keyBy('id');
        $slots = $offer->normalized_blank_slots;

        // Parse shared custom slot selections: ?s=25:s,28:r,31:s (or ?s=25:spray,28:roll_on)
        $prefilledSlots = [];
        $rawSlotsParam = trim((string) $request->query('s', ''));
        if ($rawSlotsParam !== '' && count($slots) > 0) {
            $tokens = explode(',', $rawSlotsParam);
            foreach ($slots as $slot) {
                $idx = (int) $slot['index'];
                if (!isset($tokens[$idx])) {
                    continue;
                }
                $token = trim((string) $tokens[$idx]);
                if ($token === '') {
                    continue;
                }
                $parts = explode(':', $token, 2);
                $pid = (int) $parts[0];
                if ($pid <= 0 || !$pickerById->has($pid)) {
                    continue;
                }
                /** @var Product $prod */
                $prod = $pickerById->get($pid);
                if (!$offer->productMatchesSlot($prod, $slot)) {
                    continue;
                }

                $rawBottle = strtolower(trim((string) ($parts[1] ?? '')));
                $wantBottle = in_array($rawBottle, ['r', 'roll_on', 'rollon'], true)
                    ? 'roll_on'
                    : (in_array($rawBottle, ['s', 'spray'], true) ? 'spray' : null);

                $bottleOpt = $prod->resolvedBottleTypeOption();
                $resolvedBottle = match ($bottleOpt) {
                    'roll_on' => 'roll_on',
                    'spray' => 'spray',
                    default => $wantBottle ?: $prod->resolvedDefaultBottleType(),
                };

                $prefilledSlots[$idx] = [
                    'product_id' => $prod->id,
                    'bottle_type' => $resolvedBottle,
                    'product_name' => $prod->name,
                ];
            }
        }

        // Parse shared fixed-product bottle type overrides: ?fb=25:r,28:s
        $prefilledFixedBottles = [];
        $rawFbParam = trim((string) $request->query('fb', ''));
        if ($rawFbParam !== '' && $offer->products->isNotEmpty()) {
            $fixedById = $offer->products->keyBy('id');
            foreach (explode(',', $rawFbParam) as $pair) {
                $pair = trim($pair);
                if ($pair === '' || !str_contains($pair, ':')) {
                    continue;
                }
                [$pidRaw, $bRaw] = explode(':', $pair, 2);
                $pid = (int) $pidRaw;
                if (!$fixedById->has($pid)) {
                    continue;
                }
                /** @var Product $fp */
                $fp = $fixedById->get($pid);
                $opt = $fp->resolvedBottleTypeOption();
                $bNorm = strtolower(trim($bRaw));
                $want = in_array($bNorm, ['r', 'roll_on', 'rollon'], true) ? 'roll_on' : 'spray';
                $prefilledFixedBottles[$pid] = match ($opt) {
                    'roll_on' => 'roll_on',
                    'spray' => 'spray',
                    default => $want,
                };
            }
        }

        $isSharedCustomization = !empty($prefilledSlots) || !empty($prefilledFixedBottles);

        // Build clean OG description (includes shared custom picks when present!)
        $shareMetaDesc = '';
        if (!empty($prefilledSlots)) {
            $pickedNames = collect($prefilledSlots)->map(function ($row) {
                $bt = $row['bottle_type'] === 'roll_on' ? 'Roll-on' : 'Spray';
                return $row['product_name'] . ' (' . $bt . ')';
            })->implode(', ');
            $shareMetaDesc = 'Custom selection: ' . $pickedNames . ' — Only ৳' . number_format((float) $offer->offer_price, 0) . '!';
        } elseif (!empty($offer->description)) {
            $shareMetaDesc = \Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', trim(strip_tags((string) $offer->description))), 160);
        } else {
            $shareMetaDesc = $offer->title . ' — Special Offer at ৳' . number_format((float) $offer->offer_price, 0) . '. Cash on Delivery across Bangladesh.';
        }

        $otherOffers = Offer::live()
            ->where('id', '!=', $offer->id)
            ->with('products')
            ->ordered()
            ->take(4)
            ->get();

        $globalDelivery = (float) Setting::get('global_delivery_charge', 70);

        return view('offer_show', compact(
            'offer',
            'pickerProducts',
            'prefilledSlots',
            'prefilledFixedBottles',
            'isSharedCustomization',
            'shareMetaDesc',
            'otherOffers',
            'globalDelivery'
        ));
    }
}
