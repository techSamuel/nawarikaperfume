<?php

namespace App\Http\Controllers;

use App\Models\ComboBottleVariation;
use App\Models\ComboPack;
use App\Models\ComboPerfume;
use App\Models\Product;
use App\Models\Category;
use App\Models\Order;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function index()
    {
        $homeData = \Illuminate\Support\Facades\Cache::remember('home_page_data_v1', 300, function () {
            $featuredProducts = Product::active()
                ->featured()
                ->inStock()
                ->with('category')
                ->withAvg(['reviews as approved_reviews_avg_rating' => fn($q) => $q->where('is_approved', true)], 'rating')
                ->withCount(['reviews as approved_reviews_count' => fn($q) => $q->where('is_approved', true)])
                ->orderBy('featured_order', 'asc')
                ->orderBy('id', 'asc')
                ->take(8)
                ->get();

            $categories = Category::active()
                ->withCount(['products' => fn($q) => $q->active()->inStock()])
                ->get();

            $newArrivals = Product::active()
                ->inStock()
                ->with('category')
                ->withAvg(['reviews as approved_reviews_avg_rating' => fn($q) => $q->where('is_approved', true)], 'rating')
                ->withCount(['reviews as approved_reviews_count' => fn($q) => $q->where('is_approved', true)])
                ->orderBy('sort_order', 'asc')
                ->orderBy('id', 'asc')
                ->take(4)
                ->get();

            return compact('featuredProducts', 'categories', 'newArrivals');
        });

        // Personalized per-visitor behavioral recommendations (Tier 1 + cached Tier 2, zero DB writes)
        $homeData['personalizedProducts'] = app(\App\Services\BehavioralRecommendationService::class)
            ->recommendForVisitor(request(), [], 4, true);

        return view('home', $homeData);
    }

    public function customCombo(Request $request)
    {
        $comboVariations = ComboBottleVariation::active()->ordered()->get();
        $comboPacks = ComboPack::active()->ordered()->get();
        $comboPerfumes = ComboPerfume::active()->with('stickers')->ordered()->get();

        // Parse optional shared custom combo link params: ?pack=2&b=r&p=5:2,8:1
        $sharedComboData = [
            'is_shared' => false,
            'pack_id' => null,
            'bottle_type' => null,
            'perfumes' => [],
            'meta_description' => null,
        ];

        $packsById = $comboPacks->keyBy('id');
        $perfumesById = $comboPerfumes->keyBy('id');

        $reqPackId = (int) $request->query('pack', 0);
        $targetPack = ($reqPackId > 0 && $packsById->has($reqPackId))
            ? $packsById->get($reqPackId)
            : $comboPacks->first();

        $rawPerfumes = trim((string) $request->query('p', ''));
        $rawBottle = strtolower(trim((string) $request->query('b', '')));

        if ($targetPack && ($reqPackId > 0 || $rawPerfumes !== '' || $rawBottle !== '')) {
            $prefilledPerfumes = [];
            $runningQty = 0;
            $limit = max(1, (int) $targetPack->item_count);

            if ($rawPerfumes !== '') {
                foreach (explode(',', $rawPerfumes) as $tok) {
                    $tok = trim($tok);
                    if ($tok === '') {
                        continue;
                    }
                    $parts = explode(':', $tok, 2);
                    $pid = (int) $parts[0];
                    $qty = isset($parts[1]) ? max(1, (int) $parts[1]) : 1;
                    if ($pid <= 0 || !$perfumesById->has($pid)) {
                        continue;
                    }
                    $remaining = $limit - $runningQty;
                    if ($remaining <= 0) {
                        break;
                    }
                    $take = min($qty, $remaining);
                    if (isset($prefilledPerfumes[$pid])) {
                        $prefilledPerfumes[$pid]['qty'] += $take;
                    } else {
                        $perfObj = $perfumesById->get($pid);
                        $prefilledPerfumes[$pid] = [
                            'id' => $perfObj->id,
                            'name' => $perfObj->name,
                            'qty' => $take,
                        ];
                    }
                    $runningQty += $take;
                }
            }

            $resolvedBottle = null;
            if ($targetPack->supportsRollOn()) {
                $resolvedBottle = in_array($rawBottle, ['r', 'roll_on', 'rollon'], true) ? 'roll_on' : 'spray';
            }

            $hasSharedSignal = !empty($prefilledPerfumes)
                || ($reqPackId > 0 && $packsById->has($reqPackId))
                || ($resolvedBottle === 'roll_on');

            if ($hasSharedSignal) {
                $pickedText = collect($prefilledPerfumes)
                    ->map(fn ($row) => $row['name'] . ($row['qty'] > 1 ? " ×{$row['qty']}" : ''))
                    ->implode(', ');
                $btLabel = $resolvedBottle === 'roll_on' ? 'Roll-on' : 'Spray';
                $metaDesc = $pickedText !== ''
                    ? "{$targetPack->name} ({$targetPack->bottle_size}, {$btLabel}) — {$pickedText} — Only ৳" . number_format((float) $targetPack->price, 0) . '!'
                    : "{$targetPack->name} ({$targetPack->item_count} × {$targetPack->bottle_size}) — Only ৳" . number_format((float) $targetPack->price, 0) . '!';

                $sharedComboData = [
                    'is_shared' => true,
                    'pack_id' => $targetPack->id,
                    'bottle_type' => $resolvedBottle,
                    'perfumes' => array_values($prefilledPerfumes),
                    'meta_description' => $metaDesc,
                ];
            }
        }

        $comboEventId = null;
        $firstPack = $targetPack ?: $comboPacks->first();
        if ($firstPack) {
            $comboEventId = 'vc_combo_' . bin2hex(random_bytes(6));
            \App\Jobs\SendFacebookCapiEvent::send('ViewContent', [
                'content_name' => 'Customise Perfume Combo Builder',
                'content_category' => 'Custom Perfume Combo',
                'content_ids' => $comboPacks->map(fn($p) => 'combo_' . $p->id)->values()->all(),
                'contents' => $comboPacks->map(fn($p) => [
                    'id' => 'combo_' . $p->id,
                    'quantity' => 1,
                    'item_price' => (float) $p->price,
                ])->values()->all(),
                'content_type' => 'product',
                'value' => (float) $firstPack->price,
                'currency' => 'BDT',
            ], [], $comboEventId);
        }

        return view('custom-combo', compact('comboVariations', 'comboPacks', 'comboPerfumes', 'comboEventId', 'sharedComboData'));
    }

    public function trackPage()
    {
        return view('track');
    }

    public function trackOrder(Request $request)
    {
        $query = trim($request->input('query', ''));

        if (empty($query)) {
            if (!$request->expectsJson() && !$request->ajax()) {
                return redirect()->route('order.track.page')
                    ->header('X-Robots-Tag', 'noindex, nofollow');
            }
            return response()->json([
                'success' => false,
                'message' => 'Please enter your Order Number or Phone Number.'
            ], 400, ['X-Robots-Tag' => 'noindex, nofollow']);
        }

        $cleanQuery = preg_replace('/[^\w\-]/', '', $query);

        $orders = Order::with('items.product')
            ->where(function ($q) use ($query, $cleanQuery) {
                $q->where('order_number', 'like', "%{$query}%")
                  ->orWhere('phone', 'like', "%{$query}%")
                  ->orWhere('phone', 'like', "%{$cleanQuery}%");
            })
            ->latest()
            ->take(5)
            ->get();

        if ($orders->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'No order found for "' . e($query) . '". Please check your Phone Number or Order Number.'
            ]);
        }

        $formattedOrders = $orders->map(function ($order) {
            $resp = is_array($order->courier_response) ? $order->courier_response : [];
            $courierStatusLabel = $order->courier_provider === 'steadfast' && !empty($order->courier_status)
                ? \App\Services\SteadfastService::formatStatusLabel($order->courier_status)
                : $order->courier_status;

            $statusKey = 'messages.status_' . $order->status;
            return [
                'order_number' => $order->order_number,
                'status' => $order->status,
                'status_badge' => $order->status_badge,
                'status_label' => \Illuminate\Support\Facades\Lang::has($statusKey) ? __($statusKey) : ucfirst($order->status),
                'date' => $order->created_at->format('M d, Y h:i A'),
                'customer_name' => $order->name,
                'phone' => strlen($order->phone) > 6 ? substr($order->phone, 0, 4) . '***' . substr($order->phone, -3) : $order->phone,
                'total' => '৳' . number_format($order->total, 2),
                'payment_method' => __('messages.cash_on_delivery'),
                'courier_provider' => $order->courier_provider ? ucfirst((string) $order->courier_provider) : null,
                'courier_consignment_id' => $order->courier_consignment_id,
                'courier_tracking_code' => $order->courier_tracking_code,
                'courier_status' => $order->courier_status,
                'courier_status_label' => $courierStatusLabel,
                'courier_latest_message' => $resp['latest_tracking_message'] ?? null,
                'courier_tracking_updates' => is_array($resp['tracking_updates'] ?? null) ? array_slice($resp['tracking_updates'], 0, 6) : [],
                'courier_tracking_url' => $order->courier_tracking_url,
                'items_count' => $order->items->count(),
                'items' => $order->items->map(function ($item) {
                    return [
                        'name' => $item->product_name,
                        'qty' => $item->quantity,
                        'price' => '৳' . number_format($item->price, 2),
                        'total' => '৳' . number_format($item->price * $item->quantity, 2),
                        'share_url' => $item->resolved_share_url,
                    ];
                }),
                'step' => match($order->status) {
                    'pending' => 1,
                    'processing', 'confirm' => 2,
                    'shipped' => 3,
                    'delivered' => 4,
                    'cancelled' => 0,
                    default => 1,
                }
            ];
        });

        return response()->json([
            'success' => true,
            'orders' => $formattedOrders,
        ], 200, ['X-Robots-Tag' => 'noindex, nofollow']);
    }

    public function switchLanguage($locale)
    {
        if (in_array($locale, ['en', 'bn'])) {
            session()->put('app_locale', $locale);
            cookie()->queue('app_locale', $locale, 60 * 24 * 365);
        }
        return back()->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function contact()
    {
        return view('pages.contact');
    }

    public function submitContact(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:50',
            'subject' => 'required|string|max:255',
            'message' => 'required|string',
        ]);

        \App\Models\ContactMessage::create($validated);

        $contactMatch = array_merge(
            \App\Jobs\SendFacebookCapiEvent::getCookieCustomerData(),
            (array) session('meta_customer_data', []),
            \App\Jobs\SendFacebookCapiEvent::buildHashedCustomerData([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
            ])
        );
        session(['meta_customer_data' => $contactMatch]);
        cookie()->queue(cookie('_meta_ud', json_encode($contactMatch), 60 * 24 * 180, '/', null, $request->isSecure(), true, false, 'Lax'));

        $eventId = 'cnt_' . bin2hex(random_bytes(6));

        \App\Jobs\SendFacebookCapiEvent::send('Contact', [
            'content_name' => $validated['subject'],
        ], [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
        ], $eventId);

        return redirect()->back()
            ->with('success', 'Your message has been sent successfully. We will get back to you soon.')
            ->with('contact_event_id', $eventId);
    }

    public function faq()
    {
        return view('pages.faq');
    }

    public function shippingPolicy()
    {
        return view('pages.shipping_policy');
    }

    public function returnPolicy()
    {
        return view('pages.return_policy');
    }

    public function privacyPolicy()
    {
        return view('pages.privacy_policy');
    }

    public function subscribe(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email|max:255',
        ]);

        \App\Models\NewsletterSubscriber::firstOrCreate(
            ['email' => strtolower(trim($validated['email']))],
            ['ip_address' => $request->ip()]
        );

        $subMatch = array_merge(
            \App\Jobs\SendFacebookCapiEvent::getCookieCustomerData(),
            (array) session('meta_customer_data', []),
            \App\Jobs\SendFacebookCapiEvent::buildHashedCustomerData([
                'email' => $validated['email'],
            ])
        );
        session(['meta_customer_data' => $subMatch]);
        cookie()->queue(cookie('_meta_ud', json_encode($subMatch), 60 * 24 * 180, '/', null, $request->isSecure(), true, false, 'Lax'));

        $eventId = 'sub_' . bin2hex(random_bytes(6));

        // Dispatch Meta CAPI Subscribe event
        \App\Jobs\SendFacebookCapiEvent::send('Subscribe', [
            'content_name' => 'Newsletter Subscription',
            'status' => 'success',
            'currency' => 'BDT',
            'value' => 0,
        ], [
            'email' => $validated['email'],
        ], $eventId);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Thank you for subscribing to our newsletter!',
                'event_id' => $eventId,
            ]);
        }

        return redirect()->back()->with('success', 'Thank you for subscribing to our newsletter!');
    }
}
