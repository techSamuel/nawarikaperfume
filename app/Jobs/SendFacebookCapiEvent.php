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

    public static function hashPhone(string $phone): ?string
    {
        $raw = preg_replace('/[^0-9]/', '', $phone);
        if ($raw === '') {
            return null;
        }
        if (str_starts_with($raw, '01') && strlen($raw) === 11) {
            $raw = '88' . $raw;
        } elseif (str_starts_with($raw, '1') && strlen($raw) === 10) {
            $raw = '880' . $raw;
        }
        return hash('sha256', $raw);
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    public static function splitAndHashName(string $name): array
    {
        $clean = preg_replace('/\s+/', ' ', trim($name));
        if ($clean === '') {
            return [null, null];
        }
        $parts = explode(' ', $clean, 2);
        $fn = hash('sha256', strtolower(trim($parts[0])));
        $ln = !empty($parts[1]) ? hash('sha256', strtolower(trim($parts[1]))) : null;
        return [$fn, $ln];
    }

    public static function hashCity(string $city): ?string
    {
        $clean = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', trim($city)));
        return $clean !== '' ? hash('sha256', $clean) : null;
    }

    public static function hashZip(string $zip): ?string
    {
        $clean = preg_replace('/[^0-9]/', '', trim($zip));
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
        $lower = strtolower($address);
        $cities = [
            'dhaka', 'chattogram', 'chittagong', 'sylhet', 'rajshahi', 'khulna',
            'barishal', 'barisal', 'rangpur', 'mymensingh', 'cumilla', 'comilla',
            'gazipur', 'narayanganj', 'savar', 'bogura', 'bogra', 'jashore', 'jessore',
            'coxs bazar', "cox's bazar", 'coxsbazar', 'noakhali', 'feni', 'dinajpur',
            'tangail', 'brahmanbaria', 'narsingdi', 'kushtia', 'pabna', 'sirajganj',
            'faridpur', 'manikganj', 'munshiganj', 'gopalganj', 'madaripur', 'kishoreganj',
            'jamalpur', 'sherpur', 'netrokona', 'habiganj', 'moulvibazar', 'sunamganj',
        ];
        foreach ($cities as $city) {
            if (str_contains($lower, $city)) {
                return match ($city) {
                    'chittagong' => 'chattogram',
                    'comilla' => 'cumilla',
                    'barisal' => 'barishal',
                    'bogra' => 'bogura',
                    'jessore' => 'jashore',
                    "cox's bazar", 'coxs bazar' => 'coxsbazar',
                    default => $city,
                };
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
            'feni', 'brahmanbaria' => 'chattogram',
            'sylhet', 'habiganj', 'moulvibazar', 'sunamganj' => 'sylhet',
            'rajshahi', 'bogura', 'bogra', 'pabna', 'sirajganj' => 'rajshahi',
            'khulna', 'jashore', 'jessore', 'kushtia' => 'khulna',
            'barishal', 'barisal' => 'barishal',
            'rangpur', 'dinajpur' => 'rangpur',
            'mymensingh', 'jamalpur', 'sherpur', 'netrokona' => 'mymensingh',
            default => null,
        };
    }

    public static function extractZipFromAddress(?string $address): ?string
    {
        if (empty($address)) {
            return null;
        }
        if (preg_match('/(?:dhaka|chattogram|chittagong|sylhet|rajshahi|khulna|barishal|barisal|rangpur|mymensingh|zip|postal|post)[\s:-]*(\d{4})\b/i', $address, $m)) {
            return $m[1];
        }
        return null;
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
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            $settings = Cache::remember('site_settings', 60 * 24, function () {
                return Setting::pluck('value', 'key')->toArray();
            });

            $pixelId = $settings['fb_pixel_id'] ?? null;
            $accessToken = $settings['capi_token'] ?? null;

            if (empty($pixelId) || empty($accessToken)) {
                Log::warning('Facebook CAPI Skipped: fb_pixel_id or capi_token is missing in site settings.');
                return;
            }

            $eventData = [
                'event_name' => $this->eventName,
                'event_time' => $this->eventTime,
                'action_source' => 'website',
                'user_data' => $this->buildUserDataPayload(),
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

            if ($this->eventSourceUrl) {
                $eventData['event_source_url'] = $this->eventSourceUrl;
            }

            $postPayload = [
                'data' => [$eventData],
                'access_token' => $accessToken,
            ];

            if (!empty($settings['capi_test_code'])) {
                $postPayload['test_event_code'] = trim($settings['capi_test_code']);
            }

            $response = Http::timeout(3)
                ->connectTimeout(2)
                ->post("https://graph.facebook.com/v21.0/{$pixelId}/events", $postPayload);

            if ($response->failed()) {
                Log::error('Facebook CAPI Error', [
                    'response' => $response->json(),
                    'event' => $this->eventName,
                    'event_id' => $this->eventId
                ]);
            } else {
                Log::info('Facebook CAPI Event Sent Successfully', [
                    'event' => $this->eventName,
                    'event_id' => $this->eventId,
                    'response' => $response->json()
                ]);
            }
        } catch (\Exception $e) {
            Log::error('Facebook CAPI Exception: ' . $e->getMessage());
        }
    }
}
