<?php

namespace App\Jobs;

use App\Models\Setting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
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
     * @param array $userData Optional customer-specific data (for delayed/offline events)
     * @param string|null $eventId
     * @param int|null $eventTime
     */
    public function __construct(string $eventName, array $customData = [], array $userData = [], ?string $eventId = null, ?int $eventTime = null)
    {
        $this->eventName = $eventName;
        $this->customData = $customData;
        $this->eventId = $eventId ?? ($customData['event_id'] ?? ($customData['order_id'] ?? null));
        $this->eventTime = $eventTime ?? time();

        // If explicit customer data is passed (e.g. from Order model upon Admin Confirm / Checkout)
        if (!empty($userData)) {
            $this->clientIp = $userData['ip_address'] ?? (request() ? request()->ip() : null);
            $this->userAgent = $userData['user_agent'] ?? (request() ? request()->userAgent() : null);
            $this->eventSourceUrl = $userData['event_source_url'] ?? (request() ? request()->fullUrl() : config('app.url'));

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

            $city = $userData['city'] ?? self::extractCityFromAddress($userData['address'] ?? null);
            if (!empty($city)) {
                $this->cityHash = self::hashCity($city);
            }

            $this->externalIdHash = self::hashExternalId($userData['external_id'] ?? $this->resolveExternalId());
            $this->fbp = $this->resolveFbp($userData['fbp'] ?? null);
            $this->fbc = $this->resolveFbc($userData['fbc'] ?? null);
        } else {
            // Live web visitor request fallback
            $this->eventSourceUrl = request() ? request()->fullUrl() : config('app.url');
            $this->clientIp = request() ? request()->ip() : null;
            $this->userAgent = request() ? request()->userAgent() : null;

            $sessionCustomer = (function_exists('session') && session()) ? (array) session('meta_customer_data', []) : [];

            if (auth()->check()) {
                $user = auth()->user();
                if ($user->email) {
                    $this->userEmailHash = self::hashEmail($user->email);
                }
                if ($user->phone) {
                    $this->userPhoneHash = self::hashPhone($user->phone);
                }
                if ($user->name) {
                    [$fn, $ln] = self::splitAndHashName($user->name);
                    $this->userNameHash = $fn;
                    $this->userLastNameHash = $ln;
                }
            }

            // Fill any missing match keys from recent checkout session data
            if (!$this->userEmailHash && !empty($sessionCustomer['em'])) {
                $this->userEmailHash = $sessionCustomer['em'];
            }
            if (!$this->userPhoneHash && !empty($sessionCustomer['ph'])) {
                $this->userPhoneHash = $sessionCustomer['ph'];
            }
            if (!$this->userNameHash && !empty($sessionCustomer['fn'])) {
                $this->userNameHash = $sessionCustomer['fn'];
            }
            if (!$this->userLastNameHash && !empty($sessionCustomer['ln'])) {
                $this->userLastNameHash = $sessionCustomer['ln'];
            }
            if (!$this->cityHash && !empty($sessionCustomer['ct'])) {
                $this->cityHash = $sessionCustomer['ct'];
            }

            $this->externalIdHash = self::hashExternalId($this->resolveExternalId());
            $this->fbp = $this->resolveFbp();
            $this->fbc = $this->resolveFbc();
        }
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
                return $city === 'chittagong' ? 'chattogram' : ($city === 'comilla' ? 'cumilla' : $city);
            }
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
     * Send event synchronously with exception safety.
     */
    public static function send(string $eventName, array $customData = [], array $userData = [], ?string $eventId = null, ?int $eventTime = null)
    {
        try {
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

            $response = Http::timeout(5)->post("https://graph.facebook.com/v19.0/{$pixelId}/events", $postPayload);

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
