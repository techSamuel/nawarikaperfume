# Cloudflare Setup Guide for Nawarika (`nawarika.store`)

This step-by-step guide sets up **Cloudflare (Free Plan)** specifically for your Laravel e-commerce site (`nawarika.store`) to:
- **Stop hosting firewall IP blocks** (CSF / Imunify360 / ModSecurity) by cutting origin server hits by ~70–85%.
- **Protect checkout, admin, courier webhooks, and Meta Catalog XML** from caching or bot-challenge issues.
- **Make the store noticeably faster** on mobile networks across Bangladesh.

---

## Step 1: Create a Free Cloudflare Account & Add Your Domain

1. Go to [https://dash.cloudflare.com/sign-up](https://dash.cloudflare.com/sign-up) and create a free account.
2. Click **Add a site** (or **Onboard a domain**).
3. Enter your domain: `nawarika.store` (without `https://` or `www`).
4. Select the **Free ($0/month)** plan and click **Continue**.
5. Wait ~15 seconds while Cloudflare scans your existing DNS records.

---

## Step 2: Review DNS Records (IMPORTANT — Do Not Break Email or cPanel!)

On the **DNS Records** screen, check the **Proxy Status** (Orange Cloud = Proxied through Cloudflare, Grey Cloud = DNS Only):

| Record Type | Name | Proxy Status | Why |
| :--- | :--- | :--- | :--- |
| `A` | `nawarika.store` (or `@`) | **Proxied (Orange Cloud)** | Routes main website traffic through Cloudflare |
| `A` or `CNAME` | `www` | **Proxied (Orange Cloud)** | Routes `www.nawarika.store` through Cloudflare |
| `A` | `mail`, `webmail`, `cpanel`, `ftp`, `autodiscover` | **DNS Only (Grey Cloud)** | Keeps cPanel, FTP, and SMTP/IMAP email working |
| `MX`, `TXT` (SPF/DKIM/DMARC) | `@` / selectors | **DNS Only (Grey Cloud)** | Required for order confirmation emails |

> **Important:** If `mail` or `cpanel` is set to Orange Cloud, your email or cPanel login will stop working. Always leave them **Grey Cloud (DNS Only)**.

Click **Continue to activation**.

---

## Step 3: Change Nameservers at Your Domain Registrar

Cloudflare will give you **2 nameservers**, for example:
- `aria.ns.cloudflare.com`
- `noah.ns.cloudflare.com` *(use the exact two shown in your Cloudflare dashboard)*

1. Log in to where you bought `nawarika.store` (Namecheap, GoDaddy, Hostinger, ExonHost, etc.).
2. Open **Domain Management → Nameservers**.
3. Switch from "Default / Hosting Nameservers" to **Custom DNS / Custom Nameservers**.
4. Replace the old nameservers with the 2 Cloudflare nameservers and **Save**.
5. Go back to Cloudflare and click **Check nameservers now**.
   - Activation usually takes **10 minutes to 2 hours** (rarely up to 24 hours). You will receive an email when `nawarika.store` is **Active**.

---

## Step 4: Configure SSL/TLS (Prevent Redirect Loops!)

Once the domain is added (even while DNS propagates), go to **SSL/TLS**:

1. **SSL/TLS → Overview:**
   - Select **Full (Strict)** *(recommended if your cPanel already has AutoSSL / Let's Encrypt active)*.
   - If you ever see an SSL 526 error, switch to **Full** (never use **Flexible** — **Flexible** causes infinite `ERR_TOO_MANY_REDIRECTS` loops on Laravel).
2. **SSL/TLS → Edge Certificates:**
   - Turn **ON** → **Always Use HTTPS**
   - Turn **ON** → **Automatic HTTPS Rewrites**
   - Turn **ON** → **Minimum TLS Version: TLS 1.2**

---

## Step 5: Set Up Caching Rules (Biggest Fix for IP Blocks & Speed!)

Cloudflare caches CSS/JS/images by default, **but Laravel dynamic pages (cart, checkout, admin, webhooks) must NEVER be cached**, while product uploads should be cached aggressively so your hosting server stops seeing huge request bursts.

Go to **Caching → Cache Rules** → click **Create rule**:

### Rule 1: Bypass Cache for Dynamic Laravel Routes (Create this FIRST!)
- **Rule name:** `Bypass Dynamic Store, Admin & Webhooks`
- **When incoming requests match:** Select **Custom filter expression** → click **Edit expression** and paste:
  ```text
  (starts_with(http.request.uri.path, "/admin")) or
  (starts_with(http.request.uri.path, "/cart")) or
  (starts_with(http.request.uri.path, "/checkout")) or
  (starts_with(http.request.uri.path, "/order")) or
  (starts_with(http.request.uri.path, "/account")) or
  (starts_with(http.request.uri.path, "/wishlist")) or
  (starts_with(http.request.uri.path, "/api/")) or
  (starts_with(http.request.uri.path, "/webhooks/")) or
  (http.request.uri.path eq "/login") or
  (http.request.uri.path eq "/register") or
  (http.request.uri.path eq "/logout") or
  (http.request.uri.path eq "/clear-cache") or
  (http.request.uri.path eq "/facebook-catalog.xml") or
  (http.request.uri.path eq "/sitemap.xml")
  ```
- **Cache eligibility:** Select **Bypass cache**
- Click **Deploy**.

### Rule 2: Cache Product Images & Static Assets Aggressively
- **Rule name:** `Cache Product Uploads & Static Assets`
- **When incoming requests match:** Click **Edit expression** and paste:
  ```text
  (starts_with(http.request.uri.path, "/uploads/")) or
  (starts_with(http.request.uri.path, "/css/")) or
  (starts_with(http.request.uri.path, "/js/")) or
  (starts_with(http.request.uri.path, "/images/"))
  ```
- **Cache eligibility:** Select **Eligible for cache**
- **Edge TTL:** Override origin → **1 month**
- **Browser TTL:** Override origin → **1 month**
- Click **Deploy**.

> **Why this stops IP blocks:** When a visitor opens `/shop` with 12+ product photos, Cloudflare serves all images, CSS, and JS directly from Dhaka/Singapore edge servers instead of hitting your cPanel server 25 times per page load.

---

## Step 6: Configure Security / WAF (Protect Webhooks & Stop False Blocks)

Go to **Security**:

### 1. Bots (`Security → Bots`)
- Keep **Bot Fight Mode** **OFF** if you use automated courier webhooks (Steadfast / Pathao / RedX) or Meta Commerce Catalog sync, because Free-plan Bot Fight Mode sometimes challenges automated server-to-server webhook POST requests.

### 2. Custom WAF Skip Rule (`Security → WAF → Custom rules → Create rule`)
Create one rule so courier webhooks and Meta's product catalog fetcher are never blocked by Cloudflare challenges:
- **Rule name:** `Allow Courier Webhooks & Meta Catalog`
- **Expression (click Edit expression):**
  ```text
  (starts_with(http.request.uri.path, "/webhooks/")) or
  (http.request.uri.path eq "/facebook-catalog.xml") or
  (http.request.uri.path eq "/sitemap.xml")
  ```
- **Choose action:** **Skip**
- Check:
  - `All remaining custom rules`
  - `Super Bot Fight Mode` / `Bot Fight Mode` (if shown)
  - `Browser Integrity Check`
  - `Security Level`
- Click **Deploy**.

### 3. Security Level (`Security → Settings`)
- Set **Security Level** to **Medium** (not "High" or "I'm Under Attack", which challenges real BD mobile shoppers).
- Leave **Challenge Passage** at **30 minutes**.

---

## Step 7: Speed Settings (Safe for Laravel & Meta Pixel)

Go to **Speed → Optimization**:

| Setting | Recommended Value | Why |
| :--- | :--- | :--- |
| **Brotli** | **ON** | Faster compression than GZIP |
| **HTTP/3 (with QUIC)** (`Network` tab) | **ON** | Much faster on BD 4G mobile networks |
| **0-RTT Connection Resumption** (`Network` tab) | **ON** | Speeds up repeat visits |
| **Early Hints** | **ON** | Preloads CSS/fonts faster |
| **Rocket Loader** | **OFF** ⚠️ | **Must stay OFF** — Rocket Loader breaks inline JS, Quick Checkout AJAX, and Meta Pixel `fbq` events! |
| **Email Address Obfuscation** (`Scrape Shield`) | **OFF** | Prevents breaking contact links & JSON-LD schema |

---

## Step 8: Tell Your Hosting Provider (CRITICAL Final Step!)

After Cloudflare is active, send a 1-minute support ticket to your cPanel hosting provider with this exact message:

> Hello Support,
> I have placed my domain `nawarika.store` behind Cloudflare proxy. Please confirm:
> 1. **Cloudflare IP ranges** (https://www.cloudflare.com/ips/) are whitelisted in CSF / Imunify360 so my server never blocks Cloudflare traffic.
> 2. **Real Visitor IP restoration** (`mod_remoteip` on Apache or `Use Client IP in Header: Trusted IP Only` on LiteSpeed) is enabled so logs and firewalls see real visitor IPs instead of Cloudflare IPs.
> 3. Also, please check if any **ModSecurity rule ID** recently blocked my IP on `/admin/*` and whitelist that false-positive rule ID.
> Thank you!

*(Note: Your Laravel app already reads `CF-Connecting-IP` in `SendFacebookCapiEvent::resolveClientIp()`, so your Meta CAPI Event Match Quality and Admin Visitor Logs will automatically capture real customer IPs through Cloudflare!)*

---

## Step 9: Post-Setup Testing Checklist

Once Cloudflare shows **Active**, test each of these in an Incognito browser window (and on your phone):

1. Open `https://nawarika.store` → verify valid HTTPS padlock and zero redirect loops.
2. Open `https://nawarika.store/shop` → verify product images load fast (`cf-cache-status: HIT` in DevTools Network tab on `/uploads/...` images after the 2nd load).
3. Click **Order Now** → verify **Quick Checkout Sidebar** opens cleanly and never serves cached cart data.
4. Open `https://nawarika.store/admin` → log in, edit a product or save a setting, and verify no `403` / `419` error occurs.
5. Open `https://nawarika.store/facebook-catalog.xml` → verify valid XML loads with no Cloudflare challenge page.
6. In **Admin → Settings → Courier API**, click **Test Connection** for Steadfast to confirm outbound API calls still work normally.

---

## Troubleshooting Quick Reference

| Issue | Fix |
| :--- | :--- |
| **`ERR_TOO_MANY_REDIRECTS`** | Go to Cloudflare **SSL/TLS → Overview** and change from **Flexible** to **Full (Strict)** or **Full**. |
| **Site looks old after code push** | Visit `https://nawarika.store/clear-cache`, and in Cloudflare go to **Caching → Configuration → Purge Everything** (or purge only changed CSS/JS files). |
| **Meta Pixel / Checkout JS stops working** | Make sure **Rocket Loader** is **OFF** under **Speed → Optimization → Content Optimization**. |
| **Email stopped working after Cloudflare** | Check **DNS → Records** and make sure `mail`, `MX`, `SPF/TXT`, and `cpanel` are **Grey Cloud (DNS Only)**. |
| **Need to test without Cloudflare temporarily** | Cloudflare Dashboard → Overview (right sidebar) → click **Pause Cloudflare on Site** (never delete your DNS records!). |
