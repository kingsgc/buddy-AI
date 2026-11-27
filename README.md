# Buddy — Multi-Vendor WhatsApp AI Commerce Marketplace

A production-oriented, multi-tenant marketplace in **pure PHP 8 / PDO / MySQL** with **Tailwind CSS (CDN)**.
Each merchant gets a storefront, a WhatsApp AI sales buddy powered by a shared OpenRouter key, and automated
Paystack split settlements. One super admin console manages global keys, pricing, commission and merchants.

UI: white-and-blue "liquid" theme — animated fluid gradients, glassy cards, and the cartoon agent mark in
`assets/buddy-mark.svg` (favicon) with `assets/buddy-mascot.svg` on the landing hero.

---

## Requirements

- PHP **8.1+** with `pdo_mysql`, `curl`, `openssl`, `mbstring`
- MySQL **5.7+** / MariaDB **10.3+**
- HTTPS in production (required by Meta and Paystack webhooks)
- Accounts: [OpenRouter](https://openrouter.ai), [Meta WhatsApp Cloud API](https://developers.facebook.com/docs/whatsapp/cloud-api), [Paystack](https://paystack.com)

## Quick start (XAMPP / local)

1. Place these files in your web root, e.g. `C:\xampp\htdocs`.
2. Start Apache/PHP **and MySQL**.
3. Edit the `DB_*` constants at the top of `app/config.php` (defaults: `root`, no password, `whatsapp_market`).
4. Open `http://localhost/install.php` and click **Install database**. This imports `app/schema.sql`,
   seeds global settings and the super admin.
5. Sign in at `http://localhost/admin/login.php`:

   | Field | Value |
   | --- | --- |
   | Email | `admin@buddy.test` |
   | Password | `Admin@12345` |

   **Change it immediately** in *Platform config → Change admin password*.
6. Delete or move `install.php` once installed.
7. Fill in *Platform config* (`/admin/settings.php`):
   - OpenRouter API key + free model slug (e.g. `meta-llama/llama-3.1-8b-instruct:free`)
   - Paystack public/secret keys
   - Meta App ID, App Secret, webhook verify token, optional master access token
   - Premium AI price (default ₦5,000/month), free product limit (default 10), commission (default 2%)
   - **Public site URL** — set this to your HTTPS origin (e.g. `https://store.example.com`, or an ngrok URL).
     It is used in payment callbacks, WhatsApp links and redirects. Leave empty to auto-detect the request host.

### Webhooks

| Provider | URL | Notes |
| --- | --- | --- |
| Meta / WhatsApp | `https://your-domain/webhooks/webhook.php` | GET handshake uses the saved verify token; POST is signed with the App Secret (`X-Hub-Signature-256`). Subscribe to the `messages` field. |
| Paystack | `https://your-domain/webhooks/paystack-webhook.php` | HMAC SHA-512 validated with the secret key. Only `charge.success` is processed. |

The Meta webhook is platform-level: incoming messages are routed to the right vendor by `phone_number_id`.

### Merchant onboarding

1. Merchant registers at `auth/register.php` → free Starter plan, starts `ACTIVE` with the free product cap.
2. In *Store settings* (`/user/settings.php`) they add:
   - Public WhatsApp number (e.g. `2348012345678`) used for `wa.me` links
   - Meta **Phone Number ID** and **permanent access token** for their WhatsApp Business number
   - Paystack **subaccount code** (`ACCT_…`) so funds settle to them
   - A custom AI persona
3. They add products; the free plan is capped at the configured limit. Premium AI removes the cap.
4. Customers browse the marketplace, tap **Chat with AI**, and the webhook runs the sale inside WhatsApp.

### Subscription billing

Merchants upgrade from *Console → Subscription* (`/user/subscription.php`). The platform initialises a Paystack transaction with
`metadata.type = "subscription"` and `metadata.vendor_id`. On `charge.success` the webhook:

- records the charge in `subscription_payments` (unique reference → retries are idempotent),
- extends `subscription_expires_at` by 1 month (stacking from the later of today / current expiry),
- switches the store to `PREMIUM_AI` / `ACTIVE` and sends a WhatsApp confirmation.

Admin can also grant 30 days manually, mark a store expired, downgrade it to free, or delete the account.

### Commission & split settlement

Orders are created server-side from live database prices (never from AI output). Checkout requires a vendor
subaccount; the platform initialises Paystack with:

```json
{
  "subaccount": "ACCT_xxxxxxxx",
  "bearer": "account",
  "transaction_charge": 46250
}
```

`transaction_charge` is the platform's commission in kobo, calculated from the current commission percentage.
Paystack settles the remainder to the merchant's subaccount. The order row stores `platform_fee` so historical
commission is preserved even if the rate later changes.

> Paystack test mode: use test keys and test subaccounts. The platform's `transaction_charge` behaviour can be
> verified in the Paystack dashboard's transaction splits before going live.

---

## Files

Every feature has its own page — no tabbed single-file consoles.

```
app/                     Core — blocked from the web by .htaccess
  config.php             PDO, dynamic settings, auth, CSRF, API clients, UI helpers
  schema.sql             Full multi-tenant schema + global settings/admin seed

index.php                Landing page: hero + mascot, feature grid, how-it-works, stores, pricing
assets/                  Brand artwork: buddy-mark.svg (logo/favicon), buddy-mascot.svg (hero)
install.php              One-click installer (delete after use)

shop/                    Public storefront
  marketplace.php        Store directory: search, category filters, store cards
  store.php              Vendor storefront (catalogue, stock, WhatsApp deep links)

auth/                    Merchant authentication
  login.php              Merchant login
  register.php           Merchant registration
  logout.php             CSRF-protected logout (vendor/admin)

webhooks/                External service endpoints
  webhook.php            Meta verification + AI sales rep + cart + Paystack checkout
  paystack-webhook.php   Signature-verified settlement, stock deduction, WhatsApp receipts

admin/                   Super admin area (session-scoped: admin_session cookie)
  login.php              Admin sign-in (separate credential store: admins table)
  index.php              Overview: KPIs, recent orders, store activity
  analytics.php          Vendor analytics: 30-day trends, leaderboard, portfolio health
  vendor.php             Per-vendor deep dive: revenue, customers, best sellers, subscription
  settings.php           Platform config: API keys, pricing, commission, password
  merchants.php          Merchant management: grant days, expire, downgrade, delete

user/                    Merchant console (session-scoped: vendor_id)
  index.php              Overview: sales snapshot, product stats, quick links
  products.php           Product catalogue CRUD with freemium limit
  settings.php           Store settings: WhatsApp credentials, persona, Paystack
  subscription.php       Plan, upgrade via Paystack, payment history

partials/
  head.php               White/blue liquid UI shell, topbar, mobile drawer, flashes
  footer.php             Footer + drawer/flash JS
  console-nav.php        Console chrome for /admin and /user (sidebar + drawer)
logs/                    Application + PHP error logs (deny web access)
```

The root keeps only the landing page and the installer. `.htaccess` permanently redirects the
old flat URLs (`/login.php`, `/store.php`, `/webhook.php`, `/admin.php`, `/dashboard.php`, …) to
their new folders, so existing bookmarks and integrations keep working.

## Data model

- `admins` — super admin accounts (bcrypt hashes)
- `admin_settings` — global API keys, verify token, pricing, limits, commission
- `vendors` — tenants: store identity, WhatsApp credentials, Paystack subaccount, plan and expiry
- `products` — vendor-scoped catalogue (`price`, `stock`, `category`, `image_url`)
- `orders` — one vendor per order, JSON item snapshot, `amount`, `platform_fee`, status, payment URL
- `subscription_payments` — subscription charges keyed by Paystack reference (idempotency)
- `chat_sessions` — per-vendor/customer conversation state, cart JSON, recent turns, de-dupe message id

## Security notes

- All SQL uses **PDO prepared statements** (`ERRMODE_EXCEPTION`, native prepares).
- Passwords use `password_hash()` / `password_verify()`; login regenerates the session id.
- CSRF tokens protect every state-changing form (vendor and admin).
- Meta payloads are verified with `X-Hub-Signature-256` (HMAC SHA-256, `hash_equals`); Paystack with
  `X-Paystack-Signature` (HMAC SHA-512). Meta POSTs are only enforced once an App Secret is saved, so configure
  it before going live; the Paystack webhook refuses to run without a secret key.
- Session cookies are `HttpOnly`, `SameSite=Lax`, and `Secure` over HTTPS.
- Secrets are write-only in the UI (masked placeholders; blank submit keeps the stored value).
- Block direct access to `app/` (config core + schema), `README.md` and `logs/` via `.htaccess`. `install.php` must be removed.
- Set `APP_DEBUG` to `false` in `app/config.php` (default) and use a least-privilege MySQL user in production.
- Add `cacert.pem` inside `app/` (beside `config.php`) if cURL reports SSL certificate errors (common on Windows).

## Behaviour details

- **Expired / disabled AI:** customers get a "paused" message; the vendor is prompted on WhatsApp to reactivate.
  No OpenRouter call is made while the store is inactive.
- **Freemium limit:** enforced server-side on every product insert, using the admin-configured free limit.
- **Stock:** deducted atomically inside the Paystack settlement transaction; webhook retries are idempotent.
- **Duplicate Meta messages:** ignored by `chat_sessions.last_message_id`.
- **Checkout:** a Paystack link is only generated when Paystack is configured *and* the vendor has a subaccount;
  otherwise the AI tells the customer checkout is unavailable.
- **Order totals** are recomputed from the database, so the AI cannot alter prices.
