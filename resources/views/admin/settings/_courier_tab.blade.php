<div style="grid-column: 1 / -1; display: flex; flex-direction: column; gap: 24px;">

    {{-- 1. STEADFAST COURIER (PACKZY API) --}}
    <div style="background: rgba(16, 185, 129, 0.05); border: 1px solid rgba(16, 185, 129, 0.3); border-radius: 12px; padding: 20px;">
        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 12px;">
            <div>
                <h3 style="margin: 0; font-size: 1.1rem; color: #6ee7b7;">🚀 Steadfast Courier (Packzy API)</h3>
                <small style="color: var(--text-muted);">One-click parcel booking, bulk booking (up to 500), live status webhooks, and official fraud score checks.</small>
            </div>
            <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-weight: 700;">
                <input type="hidden" name="steadfast_enabled" value="0">
                <input type="checkbox" name="steadfast_enabled" value="1" {{ ($settings['steadfast_enabled'] ?? '0') === '1' ? 'checked' : '' }} style="width: 18px; height: 18px; accent-color: #10b981;">
                Enable Steadfast
            </label>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px;">
            <div class="form-group">
                <label for="steadfast_base_url" style="display:block; margin-bottom: 6px;">Base URL</label>
                <input type="text" id="steadfast_base_url" name="steadfast_base_url" class="form-control"
                       value="{{ $settings['steadfast_base_url'] ?? 'https://portal.packzy.com/api/v1' }}"
                       placeholder="https://portal.packzy.com/api/v1"
                       style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
            </div>
            <div class="form-group">
                <label for="steadfast_api_key" style="display:block; margin-bottom: 6px;">Api-Key</label>
                <input type="text" id="steadfast_api_key" name="steadfast_api_key" class="form-control"
                       value="{{ $settings['steadfast_api_key'] ?? '' }}"
                       placeholder="Paste Steadfast API Key"
                       style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
            </div>
            <div class="form-group">
                <label for="steadfast_secret_key" style="display:block; margin-bottom: 6px;">Secret-Key</label>
                <input type="password" id="steadfast_secret_key" name="steadfast_secret_key" class="form-control"
                       value="{{ $settings['steadfast_secret_key'] ?? '' }}"
                       placeholder="Paste Steadfast Secret Key"
                       style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
            </div>
            <div class="form-group">
                <label for="steadfast_webhook_token" style="display:block; margin-bottom: 6px;">Webhook Bearer Token (Optional Security)</label>
                <input type="text" id="steadfast_webhook_token" name="steadfast_webhook_token" class="form-control"
                       value="{{ $settings['steadfast_webhook_token'] ?? '' }}"
                       placeholder="Random secret token for Authorization: Bearer ..."
                       style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
            </div>
        </div>

        <div style="margin-top: 14px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; padding: 10px 12px; background: rgba(0,0,0,0.22); border-radius: 8px;">
            <div style="font-size: 0.82rem; color: var(--text-secondary); display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                <strong>Webhook Callback URL:</strong>
                <code style="color: #6ee7b7; user-select: all;">{{ route('webhooks.steadfast') }}</code>
                <button type="button" onclick="navigator.clipboard.writeText('{{ route('webhooks.steadfast') }}'); this.textContent='Copied!'; setTimeout(()=>this.textContent='Copy URL', 1800);" class="btn btn-outline btn-sm" style="padding:2px 8px; font-size:0.72rem;">Copy URL</button>
            </div>
            <div style="display: flex; align-items: center; gap: 10px;">
                <span id="steadfastTestResult" style="font-size: 0.82rem; font-weight: 600;"></span>
                <button type="button" id="btnTestSteadfast" class="btn btn-outline btn-sm" onclick="testSteadfastConnection()">
                    🔌 Test Connection & Balance
                </button>
            </div>
        </div>

        @php
            $sfDiag = \Illuminate\Support\Facades\Cache::get('steadfast_webhook_diagnostics');
            if (!is_array($sfDiag)) {
                $sfRaw = \App\Models\Setting::where('key', 'steadfast_webhook_diagnostics')->value('value');
                $sfDiag = !empty($sfRaw) ? json_decode((string) $sfRaw, true) : null;
            }
        @endphp
        <div style="margin-top: 10px; padding: 10px 12px; border-radius: 8px; background: rgba(255,255,255,0.03); border: 1px solid var(--border-color); font-size: 0.8rem;">
            <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px;">
                <strong>📡 Live Steadfast Webhook Status:</strong>
                @if(is_array($sfDiag))
                    @php $sfOk = ((int) ($sfDiag['http_status'] ?? 0)) === 200; @endphp
                    <span class="badge {{ $sfOk ? 'badge-success' : 'badge-danger' }}" style="font-size:0.72rem;">
                        {{ $sfOk ? '✓ Connected (HTTP 200)' : '✕ HTTP ' . ($sfDiag['http_status'] ?? 'ERR') }} — {{ $sfDiag['received_at'] ?? '' }}
                    </span>
                @else
                    <span class="badge badge-warning" style="font-size:0.72rem;">⚠️ No webhook received yet</span>
                @endif
            </div>
            @if(is_array($sfDiag) && !empty($sfDiag['summary']))
                <div style="margin-top:6px; color:var(--text-secondary);">Last event: <strong>{{ $sfDiag['summary'] }}</strong></div>
            @else
                <div style="margin-top:6px; color:var(--text-muted); line-height:1.45;">
                    To receive automatic live updates (instead of staying on <code>in_review</code>): go to <strong>Steadfast Portal → API → Webhook</strong>, paste the Webhook Callback URL above, and enter the <strong>exact same Bearer Token</strong> (or leave Bearer Token blank in both places). Also make sure Cloudflare/firewall is not blocking POST requests to <code>/webhooks/steadfast</code>.
                </div>
            @endif
        </div>
    </div>

    {{-- 2. PATHAO COURIER (MERCHANT API) --}}
    <div style="background: rgba(239, 68, 68, 0.04); border: 1px solid rgba(239, 68, 68, 0.28); border-radius: 12px; padding: 20px;">
        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 12px;">
            <div>
                <h3 style="margin: 0; font-size: 1.1rem; color: #fca5a5;">📦 Pathao Courier (Aladdin Merchant API)</h3>
                <small style="color: var(--text-muted);">OAuth2 token auth (cached automatically), parcel creation, store ID lookup, and live webhooks.</small>
            </div>
            <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-weight: 700;">
                <input type="hidden" name="pathao_enabled" value="0">
                <input type="checkbox" name="pathao_enabled" value="1" {{ ($settings['pathao_enabled'] ?? '0') === '1' ? 'checked' : '' }} style="width: 18px; height: 18px; accent-color: #ef4444;">
                Enable Pathao
            </label>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px;">
            <div class="form-group">
                <label for="pathao_environment" style="display:block; margin-bottom: 6px;">Environment</label>
                <select id="pathao_environment" name="pathao_environment" class="form-control" onchange="onPathaoEnvChange(this.value)" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                    <option value="production" {{ ($settings['pathao_environment'] ?? 'production') === 'production' ? 'selected' : '' }}>Production (api-hermes.pathao.com)</option>
                    <option value="sandbox" {{ ($settings['pathao_environment'] ?? 'production') === 'sandbox' ? 'selected' : '' }}>Sandbox (Testing)</option>
                </select>
            </div>
            <div class="form-group">
                <label for="pathao_base_url" style="display:block; margin-bottom: 6px;">API Base URL</label>
                <input type="text" id="pathao_base_url" name="pathao_base_url" class="form-control"
                       value="{{ $settings['pathao_base_url'] ?? (($settings['pathao_environment'] ?? 'production') === 'sandbox' ? 'https://courier-api-sandbox.pathao.com' : 'https://api-hermes.pathao.com') }}"
                       placeholder="https://api-hermes.pathao.com"
                       style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
            </div>
            <div class="form-group">
                <label for="pathao_merchant_base_url" style="display:block; margin-bottom: 6px;">Merchant Panel URL (Risk Check)</label>
                <input type="text" id="pathao_merchant_base_url" name="pathao_merchant_base_url" class="form-control"
                       value="{{ $settings['pathao_merchant_base_url'] ?? 'https://merchant.pathao.com' }}"
                       placeholder="https://merchant.pathao.com"
                       style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
            </div>
            <div class="form-group">
                <label for="pathao_client_id" style="display:block; margin-bottom: 6px;">Client ID</label>
                <input type="text" id="pathao_client_id" name="pathao_client_id" class="form-control"
                       value="{{ $settings['pathao_client_id'] ?? '' }}"
                       style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
            </div>
            <div class="form-group">
                <label for="pathao_client_secret" style="display:block; margin-bottom: 6px;">Client Secret</label>
                <input type="password" id="pathao_client_secret" name="pathao_client_secret" class="form-control"
                       value="{{ $settings['pathao_client_secret'] ?? '' }}"
                       style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
            </div>
            <div class="form-group">
                <label for="pathao_username" style="display:block; margin-bottom: 6px;">Merchant Panel Email (Username)</label>
                <input type="text" id="pathao_username" name="pathao_username" class="form-control"
                       value="{{ $settings['pathao_username'] ?? '' }}"
                       style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
            </div>
            <div class="form-group">
                <label for="pathao_password" style="display:block; margin-bottom: 6px;">Merchant Panel Password</label>
                <input type="password" id="pathao_password" name="pathao_password" class="form-control"
                       value="{{ $settings['pathao_password'] ?? '' }}"
                       style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
            </div>
            <div class="form-group">
                <label for="pathao_store_id" style="display:block; margin-bottom: 6px;">Store ID</label>
                <input type="text" id="pathao_store_id" name="pathao_store_id" class="form-control"
                       value="{{ $settings['pathao_store_id'] ?? '' }}" placeholder="Click Test Auth to list stores"
                       style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
            </div>
            <div class="form-group">
                <label for="pathao_default_weight" style="display:block; margin-bottom: 6px;">Default Weight (kg)</label>
                <input type="number" step="0.1" min="0.1" id="pathao_default_weight" name="pathao_default_weight" class="form-control"
                       value="{{ $settings['pathao_default_weight'] ?? '0.5' }}"
                       style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
            </div>
            <div class="form-group">
                <label for="pathao_webhook_secret" style="display:block; margin-bottom: 6px;">Webhook Integration Secret</label>
                <input type="text" id="pathao_webhook_secret" name="pathao_webhook_secret" class="form-control"
                       value="{{ $settings['pathao_webhook_secret'] ?? '' }}" placeholder="Secret from Pathao Webhook panel"
                       style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
            </div>
        </div>

        <div style="margin-top: 14px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; padding: 10px 12px; background: rgba(0,0,0,0.22); border-radius: 8px;">
            <div style="font-size: 0.82rem; color: var(--text-secondary);">
                <strong>Webhook Callback URL:</strong>
                <code style="color: #fca5a5; user-select: all;">{{ route('webhooks.pathao') }}</code>
            </div>
            <div style="display: flex; align-items: center; gap: 10px;">
                <span id="pathaoTestResult" style="font-size: 0.82rem; font-weight: 600;"></span>
                <button type="button" id="btnTestPathao" class="btn btn-outline btn-sm" onclick="testPathaoConnection()">
                    🔑 Test Auth & Fetch Stores
                </button>
            </div>
        </div>
        <div id="pathaoStoresList" style="margin-top: 10px; font-size: 0.82rem;"></div>
    </div>

    {{-- 3. REDX COURIER (OPENAPI & RISK CHECK) --}}
    <div style="background: rgba(244, 63, 94, 0.05); border: 1px solid rgba(244, 63, 94, 0.3); border-radius: 12px; padding: 20px;">
        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 12px;">
            <div>
                <h3 style="margin: 0; font-size: 1.1rem; color: #fda4af;">🟥 RedX Courier (OpenAPI & Risk Check)</h3>
                <small style="color: var(--text-muted);">Editable OpenAPI Base URL (Production: <code>https://openapi.redx.com.bd/v1.0.0-beta</code>, Sandbox: <code>https://sandbox.redx.com.bd/v1.0.0-beta</code>), pickup store test, live webhook, and direct merchant risk check.</small>
            </div>
            <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-weight: 700;">
                <input type="hidden" name="redx_enabled" value="0">
                <input type="checkbox" name="redx_enabled" value="1" {{ ($settings['redx_enabled'] ?? '0') === '1' ? 'checked' : '' }} style="width: 18px; height: 18px; accent-color: #f43f5e;">
                Enable RedX
            </label>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px;">
            <div class="form-group">
                <label for="redx_environment" style="display:block; margin-bottom: 6px;">Environment</label>
                <select id="redx_environment" name="redx_environment" class="form-control" onchange="onRedxEnvChange(this.value)" style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                    <option value="production" {{ ($settings['redx_environment'] ?? 'production') === 'production' ? 'selected' : '' }}>Production (openapi.redx.com.bd)</option>
                    <option value="sandbox" {{ ($settings['redx_environment'] ?? 'production') === 'sandbox' ? 'selected' : '' }}>Sandbox (sandbox.redx.com.bd)</option>
                </select>
            </div>
            <div class="form-group">
                <label for="redx_base_url" style="display:block; margin-bottom: 6px;">OpenAPI Base URL</label>
                <input type="text" id="redx_base_url" name="redx_base_url" class="form-control"
                       value="{{ $settings['redx_base_url'] ?? (($settings['redx_environment'] ?? 'production') === 'sandbox' ? 'https://sandbox.redx.com.bd/v1.0.0-beta' : 'https://openapi.redx.com.bd/v1.0.0-beta') }}"
                       placeholder="https://openapi.redx.com.bd/v1.0.0-beta"
                       style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                <small style="color: var(--text-muted); display:block; margin-top: 4px;">Prod: <code>https://openapi.redx.com.bd/v1.0.0-beta</code></small>
            </div>
            <div class="form-group">
                <label for="redx_api_token" style="display:block; margin-bottom: 6px;">API-ACCESS-TOKEN (JWT)</label>
                <input type="password" id="redx_api_token" name="redx_api_token" class="form-control"
                       value="{{ $settings['redx_api_token'] ?? '' }}"
                       placeholder="Paste RedX JWT Access Token"
                       style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
            </div>
            <div class="form-group">
                <label for="redx_pickup_store_id" style="display:block; margin-bottom: 6px;">Pickup Store ID</label>
                <input type="text" id="redx_pickup_store_id" name="redx_pickup_store_id" class="form-control"
                       value="{{ $settings['redx_pickup_store_id'] ?? '' }}"
                       placeholder="Click Test Connection to list stores"
                       style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
            </div>
            <div class="form-group">
                <label for="redx_fraud_base_url" style="display:block; margin-bottom: 6px;">Risk Check Base URL</label>
                <input type="text" id="redx_fraud_base_url" name="redx_fraud_base_url" class="form-control"
                       value="{{ $settings['redx_fraud_base_url'] ?? 'https://redx.com.bd' }}"
                       placeholder="https://redx.com.bd"
                       style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
            </div>
            <div class="form-group">
                <label for="redx_phone" style="display:block; margin-bottom: 6px;">Merchant Login Phone (Risk Check)</label>
                <input type="text" id="redx_phone" name="redx_phone" class="form-control"
                       value="{{ $settings['redx_phone'] ?? '' }}"
                       placeholder="01XXXXXXXXX"
                       style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
            </div>
            <div class="form-group">
                <label for="redx_password" style="display:block; margin-bottom: 6px;">Merchant Password (Risk Check)</label>
                <input type="password" id="redx_password" name="redx_password" class="form-control"
                       value="{{ $settings['redx_password'] ?? '' }}"
                       placeholder="RedX merchant panel password"
                       style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
            </div>
            <div class="form-group">
                <label for="redx_webhook_secret" style="display:block; margin-bottom: 6px;">Webhook Secret (Optional)</label>
                <input type="text" id="redx_webhook_secret" name="redx_webhook_secret" class="form-control"
                       value="{{ $settings['redx_webhook_secret'] ?? '' }}"
                       placeholder="Secret token for RedX callback"
                       style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
            </div>
        </div>

        <div style="margin-top: 14px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; padding: 10px 12px; background: rgba(0,0,0,0.22); border-radius: 8px;">
            <div style="font-size: 0.82rem; color: var(--text-secondary);">
                <strong>Webhook Callback URL:</strong>
                <code style="color: #fda4af; user-select: all;">{{ route('webhooks.redx') }}</code>
            </div>
            <div style="display: flex; align-items: center; gap: 10px;">
                <span id="redxTestResult" style="font-size: 0.82rem; font-weight: 600;"></span>
                <button type="button" id="btnTestRedx" class="btn btn-outline btn-sm" onclick="testRedxConnection()">
                    🔌 Test Connection & Fetch Stores
                </button>
            </div>
        </div>
        <div id="redxStoresList" style="margin-top: 10px; font-size: 0.82rem;"></div>
    </div>

    {{-- 4. AUTOMATED FRAUD CHECK & OPTIONAL MULTI-COURIER AGGREGATOR --}}
    <div style="background: rgba(59, 130, 246, 0.05); border: 1px solid rgba(59, 130, 246, 0.3); border-radius: 12px; padding: 20px;">
        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 12px;">
            <div>
                <h3 style="margin: 0; font-size: 1.1rem; color: #93c5fd;">🛡️ Automated Fraud Check & Optional Aggregator</h3>
                <small style="color: var(--text-muted);">Every new order is automatically scored via Steadfast, Pathao, RedX + internal store history. Optionally add a 3rd-party multi-courier aggregator (e.g. BDCourier / FraudBD / SmartPOSBD) as backup or unified lookup.</small>
            </div>
            <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-weight: 700;">
                <input type="hidden" name="fraud_check_auto_on_order" value="0">
                <input type="checkbox" name="fraud_check_auto_on_order" value="1" {{ ($settings['fraud_check_auto_on_order'] ?? '1') === '1' ? 'checked' : '' }} style="width: 18px; height: 18px; accent-color: #3b82f6;">
                Auto Fraud Check on Every Order
            </label>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 16px;">
            <div class="form-group">
                <label for="fraud_check_provider_url" style="display:block; margin-bottom: 6px;">Optional Aggregator API URL (Pathao + RedX Backup)</label>
                <input type="text" id="fraud_check_provider_url" name="fraud_check_provider_url" class="form-control"
                       value="{{ $settings['fraud_check_provider_url'] ?? '' }}" placeholder="https://bdcourier.com/api/courier-check"
                       style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
                <small style="color: var(--text-muted); display:block; margin-top: 4px;">Used automatically for any courier (Steadfast/Pathao/RedX) that has no direct risk-check result.</small>
            </div>
            <div class="form-group">
                <label for="fraud_check_provider_key" style="display:block; margin-bottom: 6px;">Aggregator API Key (Optional)</label>
                <input type="password" id="fraud_check_provider_key" name="fraud_check_provider_key" class="form-control"
                       value="{{ $settings['fraud_check_provider_key'] ?? '' }}" placeholder="Bearer API token"
                       style="width: 100%; padding: 10px; background: var(--bg-tertiary); border: 1px solid var(--border-color); color: white; border-radius: 8px;">
            </div>
        </div>
    </div>

</div>

<script>
function testSteadfastConnection() {
    const btn = document.getElementById('btnTestSteadfast');
    const out = document.getElementById('steadfastTestResult');
    btn.disabled = true;
    out.style.color = '#94a3b8';
    out.textContent = 'Testing...';

    fetch('{{ route("admin.settings.test-steadfast") }}', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': '{{ csrf_token() }}',
            'Accept': 'application/json'
        },
        body: JSON.stringify({
            steadfast_base_url: document.getElementById('steadfast_base_url').value,
            steadfast_api_key: document.getElementById('steadfast_api_key').value,
            steadfast_secret_key: document.getElementById('steadfast_secret_key').value
        })
    })
    .then(r => r.json())
    .then(data => {
        out.style.color = data.success ? '#34d399' : '#f87171';
        out.textContent = data.message || (data.success ? 'Connected!' : 'Failed');
    })
    .catch(err => {
        out.style.color = '#f87171';
        out.textContent = 'Request failed: ' + err.message;
    })
    .finally(() => { btn.disabled = false; });
}

function testPathaoConnection() {
    const btn = document.getElementById('btnTestPathao');
    const out = document.getElementById('pathaoTestResult');
    const list = document.getElementById('pathaoStoresList');
    btn.disabled = true;
    out.style.color = '#94a3b8';
    out.textContent = 'Authenticating...';
    list.innerHTML = '';

    fetch('{{ route("admin.settings.test-pathao") }}', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': '{{ csrf_token() }}',
            'Accept': 'application/json'
        },
        body: JSON.stringify({
            pathao_environment: document.getElementById('pathao_environment').value,
            pathao_base_url: document.getElementById('pathao_base_url').value,
            pathao_client_id: document.getElementById('pathao_client_id').value,
            pathao_client_secret: document.getElementById('pathao_client_secret').value,
            pathao_username: document.getElementById('pathao_username').value,
            pathao_password: document.getElementById('pathao_password').value
        })
    })
    .then(r => r.json())
    .then(data => {
        out.style.color = data.success ? '#34d399' : '#f87171';
        out.textContent = data.message || (data.success ? 'Connected!' : 'Failed');
        if (data.success && Array.isArray(data.stores) && data.stores.length > 0) {
            list.innerHTML = '<strong>Available Stores (click to use):</strong> ' + data.stores.map(s => {
                const sid = s.store_id ?? s.id;
                const sname = (s.store_name ?? s.name ?? 'Store').replace(/'/g, '');
                return `<button type="button" onclick="document.getElementById('pathao_store_id').value='${sid}'" style="margin:4px 6px 0 0; padding:3px 10px; border-radius:6px; border:1px solid rgba(16,185,129,0.5); background:rgba(16,185,129,0.12); color:#6ee7b7; cursor:pointer; font-size:0.78rem;">${sname} (ID: ${sid})</button>`;
            }).join('');
        }
    })
    .catch(err => {
        out.style.color = '#f87171';
        out.textContent = 'Request failed: ' + err.message;
    })
    .finally(() => { btn.disabled = false; });
}

function onPathaoEnvChange(env) {
    const input = document.getElementById('pathao_base_url');
    const prod = 'https://api-hermes.pathao.com';
    const sandbox = 'https://courier-api-sandbox.pathao.com';
    const cur = (input.value || '').trim().replace(/\/+$/, '');
    if (cur === '' || cur === prod || cur === sandbox) {
        input.value = env === 'sandbox' ? sandbox : prod;
    }
}

function onRedxEnvChange(env) {
    const input = document.getElementById('redx_base_url');
    const prod = 'https://openapi.redx.com.bd/v1.0.0-beta';
    const sandbox = 'https://sandbox.redx.com.bd/v1.0.0-beta';
    const cur = (input.value || '').trim().replace(/\/+$/, '');
    if (cur === '' || cur === prod || cur === sandbox) {
        input.value = env === 'sandbox' ? sandbox : prod;
    }
}

function testRedxConnection() {
    const btn = document.getElementById('btnTestRedx');
    const out = document.getElementById('redxTestResult');
    const list = document.getElementById('redxStoresList');
    btn.disabled = true;
    out.style.color = '#94a3b8';
    out.textContent = 'Testing...';
    list.innerHTML = '';

    fetch('{{ route("admin.settings.test-redx") }}', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': '{{ csrf_token() }}',
            'Accept': 'application/json'
        },
        body: JSON.stringify({
            redx_environment: document.getElementById('redx_environment').value,
            redx_base_url: document.getElementById('redx_base_url').value,
            redx_api_token: document.getElementById('redx_api_token').value
        })
    })
    .then(r => r.json())
    .then(data => {
        out.style.color = data.success ? '#34d399' : '#f87171';
        out.textContent = data.message || (data.success ? 'Connected!' : 'Failed');
        if (data.success && Array.isArray(data.stores) && data.stores.length > 0) {
            list.innerHTML = '<strong>Pickup Stores (click to use):</strong> ' + data.stores.map(s => {
                const sid = s.id ?? s.store_id;
                const sname = (s.name ?? s.store_name ?? 'Store').replace(/'/g, '');
                return `<button type="button" onclick="document.getElementById('redx_pickup_store_id').value='${sid}'" style="margin:4px 6px 0 0; padding:3px 10px; border-radius:6px; border:1px solid rgba(244,63,94,0.5); background:rgba(244,63,94,0.12); color:#fda4af; cursor:pointer; font-size:0.78rem;">${sname} (ID: ${sid})</button>`;
            }).join('');
        }
    })
    .catch(err => {
        out.style.color = '#f87171';
        out.textContent = 'Request failed: ' + err.message;
    })
    .finally(() => { btn.disabled = false; });
}
</script>
