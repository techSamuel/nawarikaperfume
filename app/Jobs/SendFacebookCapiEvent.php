<?php

namespace App\Jobs;

use App\Models\Setting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Request;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SendFacebookCapiEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $eventName;
    public $customData;
    public $eventSourceUrl;
    public $clientIp;
    public $userAgent;
    public $userEmailHash;
    public $userPhoneHash;
    public $userNameHash;
    public $userLastNameHash;
    public $cityHash;
    public $stateHash;
    public $zipHash;
    public $externalIdHash;
    public $fbp;
    public $fbc;
    public $eventId;
    public $eventTime;
    public string $actionSource = 'website';
    public int $timeoutSeconds = 3;
    public bool $lastSucceeded = false;
    public ?string $lastError = null;
    public array $lastMatchedSignals = [];

    /**
     * Create a new job instance.
     *
     * @param string $eventName
     * @param array $customData
     * @param array $userData Optional customer-specific data (pass '_offline' => true for admin/delayed events)
     * @param string|null $eventId
     * @param int|null $eventTime
     */
    public function __construct(string $eventName, array $customData = [], array $userData = [], ?string $eventId = null, ?int $eventTime = null)
    {
        $this->eventName = $eventName;
        $this->customData = $customData;
        $this->eventId = $eventId ?? ($customData['event_id'] ?? ($customData['order_id'] ?? null));
        $this->eventTime = $eventTime ?? time();

        $isOffline = !empty($userData['_offline']);
        $allowedSources = ['website', 'app', 'phone_call', 'chat', 'email', 'physical_store', 'system_generated', 'other'];
        if (!empty($userData['_action_source']) && in_array(strtolower((string) $userData['_action_source']), $allowedSources, true)) {
            $this->actionSource = strtolower((string) $userData['_action_source']);
        }
        $resolvedCity = null;

        // 1. Apply any explicit customer data passed by caller
        if (!empty($userData['ip_address'])) {
            $this->clientIp = $userData['ip_address'];
        }
        if (!empty($userData['user_agent'])) {
            $this->userAgent = $userData['user_agent'];
        }
        if (!empty($userData['event_source_url'])) {
            $this->eventSourceUrl = $userData['event_source_url'];
        }
        if (!empty($userData['email'])) {
            $this->userEmailHash = self::hashEmail($userData['email']);
        }
        if (!empty($userData['phone'])) {
            $this->userPhoneHash = self::hashPhone($userData['phone']);
        }
        if (!empty($userData['name'])) {
            [$fn, $ln] = self::splitAndHashName($userData['name']);
            $this->userNameHash = $fn;
            $this->userLastNameHash = $ln;
        }
        $resolvedCity = $userData['city'] ?? self::extractCityFromAddress($userData['address'] ?? null);
        if (!empty($resolvedCity)) {
            $this->cityHash = self::hashCity($resolvedCity);
        }
        if (!empty($userData['state'])) {
            $this->stateHash = self::hashCity($userData['state']);
        }
        $resolvedZip = $userData['zip'] ?? self::extractZipFromAddress($userData['address'] ?? null);
        if (!empty($resolvedZip)) {
            $this->zipHash = self::hashZip($resolvedZip);
        }
        if (!empty($userData['external_id'])) {
            $this->externalIdHash = self::hashExternalId($userData['external_id']);
        }
        if (!empty($userData['fbp'])) {
            $this->fbp = $this->resolveFbp($userData['fbp']);
        }
        if (!empty($userData['fbc'])) {
            $this->fbc = $this->resolveFbc($userData['fbc']);
        }

        // 2. For live visitor requests, merge any still-missing fields from auth user, session, cookies, and request
        if (!$isOffline) {
            if (!$this->clientIp) {
                $this->clientIp = request() ? self::resolveClientIp(request()) : null;
            }
            if (!$this->userAgent) {
                $this->userAgent = request() ? request()->userAgent() : null;
            }
            if (!$this->eventSourceUrl) {
                $this->eventSourceUrl = request() ? request()->fullUrl() : config('app.url');
            }

            if (auth()->check()) {
                $user = auth()->user();
                if (!$this->userEmailHash && $user->email) {
                    $this->userEmailHash = self::hashEmail($user->email);
                }
                if (!$this->userPhoneHash && $user->phone) {
                    $this->userPhoneHash = self::hashPhone($user->phone);
                }
                if (!$this->userNameHash && $user->name) {
                    [$fn, $ln] = self::splitAndHashName($user->name);
                    $this->userNameHash = $fn;
                    if (!$this->userLastNameHash) {
                        $this->userLastNameHash = $ln;
                    }
                }
            }

            $sessionCustomer = self::getSessionCustomerData();
            $cookieCustomer = self::getCookieCustomerData();
            $mergedCustomer = array_merge($cookieCustomer, array_filter($sessionCustomer));

            if (!$this->userEmailHash && !empty($mergedCustomer['em'])) {
                $this->userEmailHash = $mergedCustomer['em'];
            }
            if (!$this->userPhoneHash && !empty($mergedCustomer['ph'])) {
                $this->userPhoneHash = $mergedCustomer['ph'];
            }
            if (!$this->userNameHash && !empty($mergedCustomer['fn'])) {
                $this->userNameHash = $mergedCustomer['fn'];
            }
            if (!$this->userLastNameHash && !empty($mergedCustomer['ln'])) {
                $this->userLastNameHash = $mergedCustomer['ln'];
            }
            if (!$this->cityHash && !empty($mergedCustomer['ct'])) {
                $this->cityHash = $mergedCustomer['ct'];
            }
            if (!$this->stateHash && !empty($mergedCustomer['st'])) {
                $this->stateHash = $mergedCustomer['st'];
            }
            if (!$this->zipHash && !empty($mergedCustomer['zp'])) {
                $this->zipHash = $mergedCustomer['zp'];
            }

            if (!$this->externalIdHash) {
                $this->externalIdHash = self::hashExternalId($this->resolveExternalId());
            }
            if (!$this->fbp) {
                $this->fbp = $this->resolveFbp();
            }
            if (!$this->fbc) {
                $this->fbc = $this->resolveFbc();
            }
        }

        // Derive state/division hash from city when still missing
        if (!$this->stateHash && !empty($resolvedCity)) {
            $division = self::deriveDivisionFromCity($resolvedCity);
            if ($division) {
                $this->stateHash = self::hashCity($division);
            }
        }
    }

    /**
     * Resolve the visitor's real client IP behind Cloudflare/proxies.
     */
    public static function resolveClientIp(?Request $request = null): ?string
    {
        $request = $request ?? (app()->bound('request') ? request() : null);
        if (!$request) {
            return null;
        }

        $candidates = [];
        if ($cfIp = $request->header('CF-Connecting-IP')) {
            $candidates[] = trim($cfIp);
        }
        if ($xff = $request->header('X-Forwarded-For')) {
            foreach (explode(',', $xff) as $part) {
                $candidates[] = trim($part);
            }
        }
        if ($realIp = $request->header('X-Real-IP')) {
            $candidates[] = trim($realIp);
        }
        if ($remoteIp = $request->ip()) {
            $candidates[] = trim($remoteIp);
        }

        foreach ($candidates as $ip) {
            if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }

        return $request->ip();
    }

    public static function getSessionCustomerData(): array
    {
        try {
            if (function_exists('session') && session()) {
                return (array) session('meta_customer_data', []);
            }
        } catch (\Throwable $e) {
            // No active session store.
        }
        return [];
    }

    public static function getCookieCustomerData(): array
    {
        try {
            if (app()->bound('request') && request()) {
                $raw = request()->cookie('_meta_ud');
                if (is_string($raw) && $raw !== '') {
                    $decoded = json_decode($raw, true);
                    if (is_array($decoded)) {
                        $allowed = ['em', 'ph', 'fn', 'ln', 'ct', 'st', 'zp'];
                        $clean = [];
                        foreach ($allowed as $key) {
                            if (!empty($decoded[$key]) && is_string($decoded[$key]) && preg_match('/^[a-f0-9]{64}$/', $decoded[$key])) {
                                $clean[$key] = $decoded[$key];
                            }
                        }
                        return $clean;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Invalid cookie ignored safely.
        }
        return [];
    }

    /**
     * Build a normalized array of SHA-256 hashed customer PII fields for session + _meta_ud cookie.
     */
    public static function buildHashedCustomerData(array $input): array
    {
        $data = [];
        if (!empty($input['email'])) {
            $data['em'] = self::hashEmail((string) $input['email']);
        }
        if (!empty($input['phone'])) {
            $data['ph'] = self::hashPhone((string) $input['phone']);
        }
        if (!empty($input['name'])) {
            [$fn, $ln] = self::splitAndHashName((string) $input['name']);
            if ($fn) {
                $data['fn'] = $fn;
            }
            if ($ln) {
                $data['ln'] = $ln;
            }
        }

        $city = $input['city'] ?? self::extractCityFromAddress($input['address'] ?? null);
        if (!empty($city)) {
            $data['ct'] = self::hashCity((string) $city);
            $division = self::deriveDivisionFromCity((string) $city);
            if ($division) {
                $data['st'] = self::hashCity($division);
            }
        }
        if (!empty($input['state'])) {
            $data['st'] = self::hashCity((string) $input['state']);
        }

        $zip = $input['zip'] ?? self::extractZipFromAddress($input['address'] ?? null);
        if (!empty($zip)) {
            $data['zp'] = self::hashZip((string) $zip);
        }

        return array_filter($data);
    }

    public static function hashEmail(string $email): ?string
    {
        $clean = strtolower(trim($email));
        return $clean !== '' ? hash('sha256', $clean) : null;
    }

    public static function normalizeBengaliDigits(string $value): string
    {
        return str_replace(
            ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'],
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
            $value
        );
    }

    /**
     * Normalize a Bangladesh (or international) phone number to canonical digits (e.g. 8801XXXXXXXXX).
     */
    public static function normalizePhoneDigits(?string $phone): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }
        $raw = preg_replace('/[^0-9]/', '', self::normalizeBengaliDigits($phone));
        if ($raw === '') {
            return null;
        }
        if (str_starts_with($raw, '008801') && strlen($raw) === 15) {
            $raw = substr($raw, 2); // 8801XXXXXXXXX
        } elseif (str_starts_with($raw, '01') && strlen($raw) === 11) {
            $raw = '88' . $raw;
        } elseif (str_starts_with($raw, '1') && strlen($raw) === 10) {
            $raw = '880' . $raw;
        }
        return $raw;
    }

    public static function hashPhone(string $phone): ?string
    {
        $raw = self::normalizePhoneDigits($phone);
        return $raw ? hash('sha256', $raw) : null;
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    public static function splitAndHashName(string $name): array
    {
        $clean = preg_replace('/\s+/u', ' ', trim($name));
        if ($clean === '') {
            return [null, null];
        }
        $parts = explode(' ', $clean, 2);
        $first = mb_strtolower(trim($parts[0]), 'UTF-8');
        $last = !empty($parts[1]) ? mb_strtolower(trim($parts[1]), 'UTF-8') : '';
        $fn = $first !== '' ? hash('sha256', $first) : null;
        $ln = $last !== '' ? hash('sha256', $last) : null;
        return [$fn, $ln];
    }

    public static function hashCity(string $city): ?string
    {
        $clean = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', trim($city)));
        return $clean !== '' ? hash('sha256', $clean) : null;
    }

    public static function hashZip(string $zip): ?string
    {
        $clean = preg_replace('/[^0-9]/', '', self::normalizeBengaliDigits(trim($zip)));
        return $clean !== '' ? hash('sha256', $clean) : null;
    }

    public static function hashExternalId(?string $externalId): ?string
    {
        if (empty($externalId)) {
            return null;
        }
        $clean = trim($externalId);
        // If already a 64-char lowercase hex SHA-256 hash, reuse as-is
        if (preg_match('/^[a-f0-9]{64}$/', $clean)) {
            return $clean;
        }
        return hash('sha256', $clean);
    }

    public static function extractCityFromAddress(?string $address): ?string
    {
        if (empty($address)) {
            return null;
        }
        $lower = mb_strtolower($address, 'UTF-8');

        // 1. Explicit English city / district names
        $cities = [
            'dhaka' => 'dhaka',
            'chattogram' => 'chattogram',
            'chittagong' => 'chattogram',
            'sylhet' => 'sylhet',
            'rajshahi' => 'rajshahi',
            'khulna' => 'khulna',
            'barishal' => 'barishal',
            'barisal' => 'barishal',
            'rangpur' => 'rangpur',
            'mymensingh' => 'mymensingh',
            'cumilla' => 'cumilla',
            'comilla' => 'cumilla',
            'gazipur' => 'gazipur',
            'tongi' => 'gazipur',
            'narayanganj' => 'narayanganj',
            'savar' => 'savar',
            'ashulia' => 'savar',
            'bogura' => 'bogura',
            'bogra' => 'bogura',
            'jashore' => 'jashore',
            'jessore' => 'jashore',
            "cox's bazar" => 'coxsbazar',
            'coxs bazar' => 'coxsbazar',
            'coxsbazar' => 'coxsbazar',
            'noakhali' => 'noakhali',
            'feni' => 'feni',
            'dinajpur' => 'dinajpur',
            'tangail' => 'tangail',
            'brahmanbaria' => 'brahmanbaria',
            'narsingdi' => 'narsingdi',
            'kushtia' => 'kushtia',
            'pabna' => 'pabna',
            'sirajganj' => 'sirajganj',
            'faridpur' => 'faridpur',
            'manikganj' => 'manikganj',
            'munshiganj' => 'munshiganj',
            'gopalganj' => 'gopalganj',
            'madaripur' => 'madaripur',
            'kishoreganj' => 'kishoreganj',
            'jamalpur' => 'jamalpur',
            'sherpur' => 'sherpur',
            'netrokona' => 'netrokona',
            'habiganj' => 'habiganj',
            'moulvibazar' => 'moulvibazar',
            'sunamganj' => 'sunamganj',
            'chandpur' => 'chandpur',
            'lakshmipur' => 'lakshmipur',
            'laxmipur' => 'lakshmipur',
            'satkhira' => 'satkhira',
            'bagerhat' => 'bagerhat',
            'patuakhali' => 'patuakhali',
            'bhola' => 'bhola',
            'thakurgaon' => 'thakurgaon',
            'nilphamari' => 'nilphamari',
            'kurigram' => 'kurigram',
            'gaibandha' => 'gaibandha',
            'natore' => 'natore',
            'naogaon' => 'naogaon',
            'chapainawabganj' => 'chapainawabganj',
            'rangamati' => 'rangamati',
            'bandarban' => 'bandarban',
            'khagrachari' => 'khagrachari',
        ];
        foreach ($cities as $needle => $canonical) {
            if (str_contains($lower, $needle)) {
                return $canonical;
            }
        }

        // 2. Bangla city / district names (maps to normalized English city for Meta EMQ)
        $banglaCities = [
            'ঢাকা' => 'dhaka',
            'সাভার' => 'savar',
            'আশুলিয়া' => 'savar',
            'আশুলিয়া' => 'savar',
            'গাজীপুর' => 'gazipur',
            'টঙ্গী' => 'gazipur',
            'নারায়ণগঞ্জ' => 'narayanganj',
            'নারায়ণগঞ্জ' => 'narayanganj',
            'চট্টগ্রাম' => 'chattogram',
            'চিটাগং' => 'chattogram',
            'সিলেট' => 'sylhet',
            'রাজশাহী' => 'rajshahi',
            'খুলনা' => 'khulna',
            'বরিশাল' => 'barishal',
            'রংপুর' => 'rangpur',
            'ময়মনসিংহ' => 'mymensingh',
            'ময়মনসিংহ' => 'mymensingh',
            'কুমিল্লা' => 'cumilla',
            'বগুড়া' => 'bogura',
            'বগুড়া' => 'bogura',
            'যশোর' => 'jashore',
            'কক্সবাজার' => 'coxsbazar',
            'নোয়াখালী' => 'noakhali',
            'নোয়াখালী' => 'noakhali',
            'ফেনী' => 'feni',
            'দিনাজপুর' => 'dinajpur',
            'টাঙ্গাইল' => 'tangail',
            'ব্রাহ্মণবাড়িয়া' => 'brahmanbaria',
            'ব্রাহ্মণবাড়িয়া' => 'brahmanbaria',
            'নরসিংদী' => 'narsingdi',
            'কুষ্টিয়া' => 'kushtia',
            'কুষ্টিয়া' => 'kushtia',
            'পাবনা' => 'pabna',
            'সিরাজগঞ্জ' => 'sirajganj',
            'ফরিদপুর' => 'faridpur',
            'মানিকগঞ্জ' => 'manikganj',
            'মুন্সীগঞ্জ' => 'munshiganj',
            'গোপালগঞ্জ' => 'gopalganj',
            'মাদারীপুর' => 'madaripur',
            'কিশোরগঞ্জ' => 'kishoreganj',
            'জামালপুর' => 'jamalpur',
            'শেরপুর' => 'sherpur',
            'নেত্রকোনা' => 'netrokona',
            'নেত্রকোণা' => 'netrokona',
            'হবিগঞ্জ' => 'habiganj',
            'মৌলভীবাজার' => 'moulvibazar',
            'সুনামগঞ্জ' => 'sunamganj',
            'চাঁদপুর' => 'chandpur',
            'লক্ষ্মীপুর' => 'lakshmipur',
            'সাতক্ষীরা' => 'satkhira',
            'বাগেরহাট' => 'bagerhat',
            'পটুয়াখালী' => 'patuakhali',
            'পটুয়াখালী' => 'patuakhali',
            'ভোলা' => 'bhola',
            'ঠাকুরগাঁও' => 'thakurgaon',
            'নীলফামারী' => 'nilphamari',
            'কুড়িগ্রাম' => 'kurigram',
            'কুড়িগ্রাম' => 'kurigram',
            'গাইবান্ধা' => 'gaibandha',
            'নাটোর' => 'natore',
            'নওগাঁ' => 'naogaon',
            'চাঁপাইনবাবগঞ্জ' => 'chapainawabganj',
            'রাঙ্গামাটি' => 'rangamati',
            'বান্দরবান' => 'bandarban',
            'খাগড়াছড়ি' => 'khagrachari',
        ];
        foreach ($banglaCities as $needle => $canonical) {
            if (mb_strpos($lower, $needle) !== false) {
                return $canonical;
            }
        }

        // 3. Major Dhaka & Chattogram neighborhoods when customer omits the city word
        $dhakaAreas = [
            'mirpur', 'uttara', 'dhanmondi', 'gulshan', 'banani', 'mohammadpur',
            'badda', 'rampura', 'bashundhara', 'motijheel', 'jatrabari', 'khilgaon',
            'farmgate', 'tejgaon', 'shyamoli', 'adabor', 'banasree', 'aftabnagar',
            'keraniganj', 'lalbagh', 'wari', 'demra', 'malibagh', 'moghbazar', 'uttarkhan',
            'মিরপুর', 'উত্তরা', 'ধানমন্ডি', 'গুলশান', 'বনানী', 'মোহাম্মদপুর',
            'বাড্ডা', 'রামপুরা', 'বসুন্ধরা', 'মতিঝিল', 'যাত্রাবাড়ী', 'যাত্রাবাড়ী',
            'খিলগাঁও', 'ফার্মগেট', 'তেজগাঁও', 'শ্যামলী', 'আদাবর', 'বনশ্রী',
            'আফতাবনগর', 'কেরানীগঞ্জ', 'লালবাগ', 'ওয়ারী', 'মালিবাগ', 'মগবাজার',
        ];
        foreach ($dhakaAreas as $area) {
            if (mb_strpos($lower, $area) !== false) {
                return 'dhaka';
            }
        }

        $ctgAreas = ['agrabad', 'nasirabad', 'halishahar', 'patenga', 'panchlaish', 'আগ্রাবাদ', 'নাসিরাবাদ', 'হালিশহর', 'পতেঙ্গা'];
        foreach ($ctgAreas as $area) {
            if (mb_strpos($lower, $area) !== false) {
                return 'chattogram';
            }
        }

        return null;
    }

    public static function deriveDivisionFromCity(?string $city): ?string
    {
        if (empty($city)) {
            return null;
        }
        $normalized = strtolower(preg_replace('/[^a-z]/', '', trim($city)));
        return match ($normalized) {
            'dhaka', 'gazipur', 'narayanganj', 'savar', 'tangail', 'narsingdi',
            'faridpur', 'manikganj', 'munshiganj', 'gopalganj', 'madaripur', 'kishoreganj' => 'dhaka',
            'chattogram', 'chittagong', 'cumilla', 'comilla', 'coxsbazar', 'noakhali',
            'feni', 'brahmanbaria', 'chandpur', 'lakshmipur', 'rangamati', 'bandarban', 'khagrachari' => 'chattogram',
            'sylhet', 'habiganj', 'moulvibazar', 'sunamganj' => 'sylhet',
            'rajshahi', 'bogura', 'bogra', 'pabna', 'sirajganj', 'natore', 'naogaon', 'chapainawabganj' => 'rajshahi',
            'khulna', 'jashore', 'jessore', 'kushtia', 'satkhira', 'bagerhat' => 'khulna',
            'barishal', 'barisal', 'patuakhali', 'bhola' => 'barishal',
            'rangpur', 'dinajpur', 'thakurgaon', 'nilphamari', 'kurigram', 'gaibandha' => 'rangpur',
            'mymensingh', 'jamalpur', 'sherpur', 'netrokona' => 'mymensingh',
            default => null,
        };
    }

    public static function extractZipFromAddress(?string $address): ?string
    {
        if (empty($address)) {
            return null;
        }
        $normalized = self::normalizeBengaliDigits($address);
        if (preg_match('/(?:dhaka|chattogram|chittagong|sylhet|rajshahi|khulna|barishal|barisal|rangpur|mymensingh|ঢাকা|চট্টগ্রাম|সিলেট|রাজশাহী|খুলনা|বরিশাল|রংপুর|ময়মনসিংহ|ময়মনসিংহ|zip|postal|post)[\s:-]*(\d{4})\b/iu', $normalized, $m)) {
            return $m[1];
        }
        return null;
    }

    /**
     * Build standardized high-EMQ custom_data and user_data payloads for any Order event
     * (Purchase, OrderSubmitted, CancelOrder) so Checkout, Admin, and Courier Webhooks stay 100% consistent.
     *
     * @return array{custom_data: array, user_data: array}
     */
    public static function buildOrderPayload(\App\Models\Order $order, array $extraCustom = [], bool $isOffline = true, bool $includeDeliveryCategory = true): array
    {
        $order->loadMissing('items.product.category', 'user');

        $contents = [];
        $contentIds = [];
        $itemNames = [];
        $primaryCategory = null;

        foreach ($order->items as $idx => $item) {
            $cid = $item->product_id ? (string) $item->product_id : ('custom_combo_' . ($item->id ?: ($idx + 1)));
            $contentIds[] = $cid;
            $contents[] = [
                'id' => $cid,
                'quantity' => (int) $item->quantity,
                'item_price' => (float) $item->price,
            ];
            if (!empty($item->product_name)) {
                $itemNames[] = $item->product_name;
            }
            if ($primaryCategory === null && $item->product && $item->product->category) {
                $primaryCategory = $item->product->category->name;
            }
        }

        $orderSource = strtolower((string) ($order->order_source ?: 'website'));
        $actionSource = method_exists($order, 'resolveCapiActionSource')
            ? $order->resolveCapiActionSource()
            : 'website';

        $customData = array_filter(array_merge([
            'value' => (float) $order->total,
            'currency' => 'BDT',
            'content_ids' => $contentIds,
            'contents' => $contents,
            'content_type' => 'product',
            'content_name' => !empty($itemNames) ? mb_substr(implode(', ', $itemNames), 0, 250) : null,
            'content_category' => $primaryCategory,
            'num_items' => (int) $order->items->sum('quantity'),
            'order_id' => $order->order_number,
            'delivery_category' => $includeDeliveryCategory ? 'home_delivery' : null,
            'order_channel' => $orderSource !== 'website' ? $orderSource : null,
        ], $extraCustom), fn($v) => $v !== null && $v !== '');

        $resolvedCity = $order->city ?: self::extractCityFromAddress($order->address);
        $resolvedState = $order->state ?: self::deriveDivisionFromCity($resolvedCity);
        $resolvedZip = $order->zip ?: self::extractZipFromAddress($order->address);

        $fallbackExternalId = $order->external_id ?: ($order->user_id ? ('user_' . $order->user_id) : null);
        if (!$fallbackExternalId && $orderSource !== 'website') {
            $normPhone = self::normalizePhoneDigits($order->phone);
            if ($normPhone) {
                $fallbackExternalId = 'cust_' . $normPhone;
            }
        }

        $userData = [
            '_offline' => $isOffline,
            '_action_source' => $actionSource,
            'phone' => $order->phone,
            'email' => $order->email,
            'name' => $order->name,
            'city' => $resolvedCity,
            'state' => $resolvedState,
            'zip' => $resolvedZip,
            'address' => $order->address,
            'external_id' => $fallbackExternalId,
            'ip_address' => $order->ip_address,
            'user_agent' => $order->user_agent,
            'fbp' => $order->fbp,
            'fbc' => $order->fbc,
            'event_source_url' => $actionSource === 'website' ? route('order.confirmation', $order->order_number) : null,
        ];

        return [
            'custom_data' => $customData,
            'user_data' => $userData,
        ];
    }

    protected function resolveExternalId(): ?string
    {
        if (auth()->check()) {
            return 'user_' . auth()->id();
        }

        if (request()) {
            $attrExtId = request()->attributes->get('meta_ext_id');
            if (!empty($attrExtId)) {
                return (string) $attrExtId;
            }
            $cookieExtId = request()->cookie('_ext_id');
            if (!empty($cookieExtId)) {
                return (string) $cookieExtId;
            }
        }

        if (function_exists('session') && session() && session()->getId()) {
            return 'sess_' . session()->getId();
        }

        return null;
    }

    /**
     * Resolve valid Meta Click ID (_fbc).
     * Format: fb.1.{creation_time_ms}.{fbclid}
     * Must be unhashed.
     */
    protected function resolveFbc(?string $explicit = null): ?string
    {
        if (!empty($explicit)) {
            $trimmed = trim($explicit);
            if (str_starts_with($trimmed, 'fb.')) {
                return $trimmed;
            }
            return 'fb.1.' . ((int) round(microtime(true) * 1000)) . '.' . $trimmed;
        }

        if (request()) {
            $attrFbc = request()->attributes->get('meta_fbc');
            if (!empty($attrFbc) && str_starts_with($attrFbc, 'fb.')) {
                return $attrFbc;
            }
            $cookieFbc = request()->cookie('_fbc');
            if (!empty($cookieFbc) && str_starts_with($cookieFbc, 'fb.')) {
                return $cookieFbc;
            }
            $inputFbc = request()->input('fbc') ?? request()->header('X-FBC');
            if (!empty($inputFbc) && str_starts_with($inputFbc, 'fb.')) {
                return $inputFbc;
            }
        }

        if (function_exists('session') && session() && session()->has('fbc')) {
            $sessionFbc = session('fbc');
            if (!empty($sessionFbc) && str_starts_with($sessionFbc, 'fb.')) {
                return $sessionFbc;
            }
        }

        $fbclid = null;
        if (request()) {
            $fbclid = request()->input('fbclid') ?? request()->query('fbclid');
        }
        if (empty($fbclid) && function_exists('session') && session()) {
            $fbclid = session('fbclid');
        }

        if (!empty($fbclid)) {
            $formattedFbc = 'fb.1.' . ((int) round(microtime(true) * 1000)) . '.' . trim($fbclid);
            if (function_exists('session') && session()) {
                session(['fbc' => $formattedFbc]);
            }
            return $formattedFbc;
        }

        return null;
    }

    /**
     * Resolve valid Meta Browser ID (_fbp).
     * Must be unhashed.
     */
    protected function resolveFbp(?string $explicit = null): ?string
    {
        if (!empty($explicit)) {
            return trim($explicit);
        }

        if (request()) {
            $attrFbp = request()->attributes->get('meta_fbp');
            if (!empty($attrFbp)) {
                return (string) $attrFbp;
            }
            $cookieFbp = request()->cookie('_fbp');
            if (!empty($cookieFbp)) {
                return $cookieFbp;
            }
            $inputFbp = request()->input('fbp') ?? request()->header('X-FBP');
            if (!empty($inputFbp)) {
                return $inputFbp;
            }
        }

        if (function_exists('session') && session() && session()->has('fbp')) {
            return session('fbp');
        }

        return null;
    }

    /**
     * Build the normalized user_data payload for Meta CAPI.
     */
    public function buildUserDataPayload(): array
    {
        $userDataPayload = [];
        if ($this->clientIp) {
            $userDataPayload['client_ip_address'] = $this->clientIp;
        }
        if ($this->userAgent) {
            $userDataPayload['client_user_agent'] = $this->userAgent;
        }
        if ($this->userEmailHash) {
            $userDataPayload['em'] = [$this->userEmailHash];
        }
        if ($this->userPhoneHash) {
            $userDataPayload['ph'] = [$this->userPhoneHash];
        }
        if ($this->userNameHash) {
            $userDataPayload['fn'] = [$this->userNameHash];
        }
        if ($this->userLastNameHash) {
            $userDataPayload['ln'] = [$this->userLastNameHash];
        }
        if ($this->cityHash) {
            $userDataPayload['ct'] = [$this->cityHash];
        }
        if ($this->stateHash) {
            $userDataPayload['st'] = [$this->stateHash];
        }
        if ($this->zipHash) {
            $userDataPayload['zp'] = [$this->zipHash];
        }
        if ($this->externalIdHash) {
            $userDataPayload['external_id'] = [$this->externalIdHash];
        }
        $userDataPayload['country'] = [hash('sha256', 'bd')];

        if ($this->fbp) {
            $userDataPayload['fbp'] = $this->fbp;
        }
        if ($this->fbc) {
            $userDataPayload['fbc'] = $this->fbc;
        }

        return $userDataPayload;
    }

    /**
     * Send event non-blocking after the HTTP response is flushed (with exception safety).
     */
    public static function send(string $eventName, array $customData = [], array $userData = [], ?string $eventId = null, ?int $eventTime = null)
    {
        try {
            if (app()->bound('request') && !(app()->runningInConsole() && !app()->runningUnitTests())) {
                return self::dispatchAfterResponse($eventName, $customData, $userData, $eventId, $eventTime);
            }
            return self::dispatchSync($eventName, $customData, $userData, $eventId, $eventTime);
        } catch (\Throwable $e) {
            Log::error('SendFacebookCapiEvent error: ' . $e->getMessage());
        }
    }

    /**
     * Send a high-priority conversion event (e.g. Purchase) synchronously with a generous timeout
     * and return true ONLY when Meta Graph API actually accepts the event (HTTP 2xx).
     */
    public static function sendReliable(string $eventName, array $customData = [], array $userData = [], ?string $eventId = null, ?int $eventTime = null): bool
    {
        return self::sendReliableWithDetails($eventName, $customData, $userData, $eventId, $eventTime)['ok'];
    }

    /**
     * Send a high-priority conversion event synchronously and return full delivery diagnostics.
     *
     * @return array{ok: bool, error: ?string, action_source: string, signals: array}
     */
    public static function sendReliableWithDetails(string $eventName, array $customData = [], array $userData = [], ?string $eventId = null, ?int $eventTime = null): array
    {
        try {
            $job = new self($eventName, $customData, $userData, $eventId, $eventTime);
            $job->timeoutSeconds = 8;
            $job->handle();
            return [
                'ok' => $job->lastSucceeded,
                'error' => $job->lastError,
                'action_source' => $job->actionSource,
                'signals' => $job->lastMatchedSignals,
            ];
        } catch (\Throwable $e) {
            Log::error("SendFacebookCapiEvent::sendReliable({$eventName}) error: " . $e->getMessage());
            return [
                'ok' => false,
                'error' => $e->getMessage(),
                'action_source' => (string) ($userData['_action_source'] ?? 'website'),
                'signals' => [],
            ];
        }
    }

    /**
     * Store compact recent CAPI delivery telemetry in cache for Admin → Settings → Tracking & API diagnostics.
     */
    protected function recordTelemetry(bool $ok, int $httpStatus, array $userDataPayload, ?string $error = null): void
    {
        try {
            $signalMap = [
                'fbp' => 'fbp',
                'fbc' => 'fbc',
                'ph' => 'ph',
                'em' => 'em',
                'fn' => 'fn',
                'ln' => 'ln',
                'ct' => 'ct',
                'st' => 'st',
                'zp' => 'zp',
                'external_id' => 'ext_id',
                'client_ip_address' => 'ip',
                'client_user_agent' => 'ua',
            ];
            $presentSignals = [];
            foreach ($signalMap as $payloadKey => $shortLabel) {
                if (!empty($userDataPayload[$payloadKey])) {
                    $presentSignals[] = $shortLabel;
                }
            }

            $this->lastMatchedSignals = $presentSignals;

            $entry = [
                'event_name' => $this->eventName,
                'event_id' => $this->eventId,
                'action_source' => $this->actionSource,
                'ok' => $ok,
                'http_status' => $httpStatus,
                'signal_count' => count($presentSignals),
                'signals' => $presentSignals,
                'value' => isset($this->customData['value']) ? (float) $this->customData['value'] : null,
                'error' => $error ? mb_substr($error, 0, 180) : null,
                'sent_at' => now('Asia/Dhaka')->format('M d, h:i:s A'),
            ];

            $recent = Cache::get('meta_capi_recent_events', []);
            if (!is_array($recent)) {
                $recent = [];
            }
            array_unshift($recent, $entry);
            Cache::put('meta_capi_recent_events', array_slice($recent, 0, 20), now()->addDays(7));
        } catch (\Throwable $e) {
            // Diagnostics must never interrupt event delivery
        }
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $this->lastSucceeded = false;
        $this->lastError = null;

        try {
            $settings = Cache::remember('site_settings', 60 * 24, function () {
                return Setting::pluck('value', 'key')->toArray();
            });

            $pixelId = $settings['fb_pixel_id'] ?? null;
            $accessToken = $settings['capi_token'] ?? null;

            if (empty($pixelId) || empty($accessToken)) {
                $this->lastError = 'fb_pixel_id or capi_token is missing';
                Log::warning('Facebook CAPI Skipped: fb_pixel_id or capi_token is missing in site settings.');
                return;
            }

            $userDataPayload = $this->buildUserDataPayload();

            $eventData = [
                'event_name' => $this->eventName,
                'event_time' => $this->eventTime,
                'action_source' => $this->actionSource,
                'user_data' => $userDataPayload,
            ];

            if ($this->eventId) {
                $eventData['event_id'] = $this->eventId;
            }

            if (!empty($this->customData)) {
                $customPayload = $this->customData;
                unset($customPayload['event_id']);
                if (!empty($customPayload)) {
                    $eventData['custom_data'] = $customPayload;
                }
            }

            if ($this->actionSource === 'website' && $this->eventSourceUrl) {
                $eventData['event_source_url'] = $this->eventSourceUrl;
            }

            $postPayload = [
                'data' => [$eventData],
                'access_token' => $accessToken,
            ];

            if (!empty($settings['capi_test_code'])) {
                $postPayload['test_event_code'] = trim($settings['capi_test_code']);
            }

            $response = Http::timeout(max(3, $this->timeoutSeconds))
                ->connectTimeout(min(4, max(2, $this->timeoutSeconds)))
                ->post("https://graph.facebook.com/v21.0/{$pixelId}/events", $postPayload);

            if ($response->failed()) {
                $json = $response->json();
                $errMsg = is_array($json) ? ($json['error']['message'] ?? ('HTTP ' . $response->status())) : ('HTTP ' . $response->status());
                $this->lastError = $errMsg;
                $this->recordTelemetry(false, $response->status(), $userDataPayload, $errMsg);
                Log::error('Facebook CAPI Error', [
                    'response' => $json,
                    'event' => $this->eventName,
                    'event_id' => $this->eventId
                ]);
            } else {
                $this->lastSucceeded = true;
                $this->recordTelemetry(true, $response->status(), $userDataPayload);
                Log::info('Facebook CAPI Event Sent Successfully', [
                    'event' => $this->eventName,
                    'event_id' => $this->eventId,
                    'response' => $response->json()
                ]);
            }
        } catch (\Exception $e) {
            $this->lastError = $e->getMessage();
            $this->recordTelemetry(false, 0, $this->buildUserDataPayload(), $e->getMessage());
            Log::error('Facebook CAPI Exception: ' . $e->getMessage());
        }
    }
}
