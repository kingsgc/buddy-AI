<?php
declare(strict_types=1);

require __DIR__ . '/../app/config.php';

$admin = require_admin();
$platformName = setting('platform_name', 'Buddy');

/* ---------------------------------------------------------------------------
 |  Actions
 ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'refresh_models') {
        openrouter_available_free_models(true);
        flash('success', 'Refreshed available free AI models from OpenRouter.');
        redirect(app_url('admin/settings.php'));
    }

    if ($action === 'change_admin_password') {
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['new_password_confirm'] ?? '');

        $stmt = db()->prepare('SELECT password_hash FROM admins WHERE id = ? LIMIT 1');
        $stmt->execute([(int) $admin['id']]);
        $hash = (string) ($stmt->fetchColumn() ?: '');

        $errors = [];
        if (!password_verify($current, $hash)) {
            $errors[] = 'Your current password is incorrect.';
        }
        if (strlen($new) < 10) {
            $errors[] = 'New password must be at least 10 characters.';
        }
        if ($new !== $confirm) {
            $errors[] = 'New passwords do not match.';
        }

        if ($errors !== []) {
            flash('error', implode(' ', $errors));
            redirect(app_url('admin/settings.php'));
        }

        db()->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($new, PASSWORD_DEFAULT), (int) $admin['id']]);
        log_event('admin', 'Admin password changed', ['admin_id' => (int) $admin['id']]);
        session_regenerate_id(true);
        flash('success', 'Admin password updated.');
        redirect(app_url('admin/settings.php'));
    }

    if ($action === 'save_settings') {
        $errors = [];
        $values = [];

        $nameInput = trim((string) ($_POST['platform_name'] ?? ''));
        if (mb_strlen($nameInput) < 2 || mb_strlen($nameInput) > 80) {
            $errors[] = 'Platform name must be 2–80 characters.';
        } else {
            $values['platform_name'] = $nameInput;
        }

        $siteUrl = trim((string) ($_POST['site_url'] ?? ''));
        if ($siteUrl !== '' && (!filter_var($siteUrl, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $siteUrl))) {
            $errors[] = 'Site URL must be a full http(s) URL.';
        } elseif (strlen($siteUrl) > 255) {
            $errors[] = 'Site URL is too long.';
        } else {
            $values['site_url'] = rtrim($siteUrl, '/');
        }

        $modelChoice = trim((string) ($_POST['openrouter_model'] ?? ''));
        if ($modelChoice === '__custom__') {
            $model = trim((string) ($_POST['custom_openrouter_model'] ?? ''));
        } else {
            $model = $modelChoice;
        }
        if (mb_strlen($model) > 190) {
            $errors[] = 'OpenRouter model name is too long.';
        } else {
            $values['openrouter_model'] = $model !== '' ? $model : 'meta-llama/llama-3.1-8b-instruct:free';
        }

        // AI Negotiation & Sales Agent settings
        $values['ai_negotiation_enabled'] = !empty($_POST['ai_negotiation_enabled']) ? '1' : '0';

        $maxDisc = trim((string) ($_POST['ai_max_discount_percent'] ?? '10'));
        if (!is_numeric($maxDisc) || (float) $maxDisc < 0 || (float) $maxDisc > 50) {
            $errors[] = 'Max discount must be between 0% and 50%.';
        } else {
            $values['ai_max_discount_percent'] = number_format((float) $maxDisc, 1, '.', '');
        }

        $strategy = trim((string) ($_POST['ai_negotiation_strategy'] ?? 'balanced'));
        if (!in_array($strategy, ['conservative', 'balanced', 'aggressive'], true)) {
            $strategy = 'balanced';
        }
        $values['ai_negotiation_strategy'] = $strategy;

        $publicKey = trim((string) ($_POST['paystack_public_key'] ?? ''));
        if ($publicKey !== '' && !str_starts_with($publicKey, 'pk_')) {
            $errors[] = 'Paystack public keys begin with pk_.';
        } elseif (strlen($publicKey) > 190) {
            $errors[] = 'Paystack public key is too long.';
        } else {
            $values['paystack_public_key'] = $publicKey;
        }

        $metaAppId = trim((string) ($_POST['meta_app_id'] ?? ''));
        if ($metaAppId !== '' && !preg_match('/^[0-9]{5,32}$/', $metaAppId)) {
            $errors[] = 'Meta App ID should be numeric.';
        } else {
            $values['meta_app_id'] = $metaAppId;
        }

        $metaConfigId = trim((string) ($_POST['meta_config_id'] ?? ''));
        if ($metaConfigId !== '' && !preg_match('/^[0-9]{5,32}$/', $metaConfigId)) {
            $errors[] = 'Meta Configuration ID (Embedded Signup) should be numeric.';
        } else {
            $values['meta_config_id'] = $metaConfigId;
        }

        $verifyToken = trim((string) ($_POST['meta_verify_token'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9_-]{4,100}$/', $verifyToken)) {
            $errors[] = 'Verify token must be 4–100 characters (letters, numbers, _ or -).';
        } else {
            $values['meta_verify_token'] = $verifyToken;
        }

        $supportPhone = trim((string) ($_POST['support_whatsapp'] ?? ''));
        if ($supportPhone !== '' && !preg_match('/^\+?[0-9]{7,15}$/', $supportPhone)) {
            $errors[] = 'Support number must be in international digits format.';
        } else {
            $values['support_whatsapp'] = $supportPhone;
        }

        $subscriptionInput = trim((string) ($_POST['subscription_price'] ?? ''));
        if (!is_numeric($subscriptionInput) || (float) $subscriptionInput < 0 || (float) $subscriptionInput > 10000000) {
            $errors[] = 'Subscription price must be between 0 and 10,000,000.';
        } else {
            $values['subscription_price'] = number_format((float) $subscriptionInput, 2, '.', '');
        }

        $freeLimitInput = trim((string) ($_POST['free_product_limit'] ?? ''));
        if (!preg_match('/^[0-9]{1,7}$/', $freeLimitInput) || (int) $freeLimitInput > 1000000) {
            $errors[] = 'Free product limit must be a whole number between 0 and 1,000,000.';
        } else {
            $values['free_product_limit'] = (string) (int) $freeLimitInput;
        }

        $commissionInput = trim((string) ($_POST['commission_percent'] ?? ''));
        if (!is_numeric($commissionInput) || (float) $commissionInput < 0 || (float) $commissionInput > 50) {
            $errors[] = 'Commission must be between 0% and 50%.';
        } else {
            $values['commission_percent'] = number_format((float) $commissionInput, 2, '.', '');
        }

        foreach (['openrouter_api_key', 'paystack_secret_key', 'meta_app_secret', 'meta_access_token'] as $secretKey) {
            $submitted = trim((string) ($_POST[$secretKey] ?? ''));
            if ($submitted === '') {
                continue; // blank keeps the saved value
            }
            if (strlen($submitted) > 2000) {
                $errors[] = 'One of the API keys is unexpectedly long.';
                break;
            }
            $values[$secretKey] = $submitted;
        }

        if ($errors !== []) {
            flash('error', implode(' ', $errors));
            redirect(app_url('admin/settings.php'));
        }

        foreach ($values as $key => $value) {
            set_setting($key, $value);
        }

        log_event('admin', 'Settings updated', ['admin_id' => (int) $admin['id'], 'keys' => array_keys($values)]);
        flash('success', 'Platform configuration saved.');
        redirect(app_url('admin/settings.php'));
    }

    redirect(app_url('admin/index.php'));
}

/* ---------------------------------------------------------------------------
 |  Data
 ------------------------------------------------------------------------- */
$commission = commission_rate();
$price = subscription_price();
$freeLimit = (int) setting('free_product_limit', '10');

$area = 'admin';
$active = 'settings';
$pageTitle = 'Platform config — ' . $platformName;
$hideNav = true;
$hideFooter = true;
require __DIR__ . '/../partials/head.php';
require __DIR__ . '/../partials/console-nav.php';
?>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="eyebrow">Control room</p>
            <h1 class="mt-1.5 h-section text-2xl sm:text-3xl">API &amp; platform config</h1>
            <p class="mt-1.5 text-sm text-slate-500">Global keys, webhook endpoints and platform economics.</p>
        </div>
    </div>

    <form method="post" class="mt-6 grid items-start gap-6 lg:grid-cols-[1fr_320px]">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_settings">

        <div class="space-y-6">
            <section class="panel p-6">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2.5">
                        <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-brand-50 text-brand-700"><?= svg_icon('sparkles', 'h-4 w-4') ?></span>
                        <div>
                            <h2 class="font-display text-base font-bold text-gray-900">OpenRouter AI &amp; Sales Agent</h2>
                            <p class="text-[11px] text-slate-500">Autonomous WhatsApp sales assistant powering every merchant</p>
                        </div>
                    </div>
                    <button type="submit" name="action" value="refresh_models" formnovalidate
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50 hover:text-brand-700">
                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" /></svg>
                        Sync Free Models
                    </button>
                </div>
                <div class="mt-5 grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="openrouter_api_key" class="label">OpenRouter API key</label>
                        <input id="openrouter_api_key" name="openrouter_api_key" type="password" autocomplete="off" maxlength="2000"
                               placeholder="<?= trim((string) setting('openrouter_api_key', '')) !== '' ? 'Saved — ' . e(mask_secret(setting('openrouter_api_key'))) . ' · leave blank to keep' : 'sk-or-v1-…' ?>" class="field">
                    </div>
                    <?php
                    $freeModels = openrouter_available_free_models();
                    $savedModel = (string) setting('openrouter_model', 'meta-llama/llama-3.1-8b-instruct:free');
                    $isCustomModel = true;
                    foreach ($freeModels as $fm) {
                        if ($fm['id'] === $savedModel) {
                            $isCustomModel = false;
                            break;
                        }
                    }
                    ?>
                    <div class="sm:col-span-2">
                        <label for="openrouter_model" class="label">Select Free Model</label>
                        <select id="openrouter_model" name="openrouter_model" class="field cursor-pointer" onchange="toggleCustomModelInput(this.value)">
                            <?php foreach ($freeModels as $fm): ?>
                                <option value="<?= e($fm['id']) ?>" <?= $fm['id'] === $savedModel ? 'selected' : '' ?>>
                                    <?= e($fm['name']) ?> (<?= e($fm['id']) ?>)
                                </option>
                            <?php endforeach; ?>
                            <option value="__custom__" <?= $isCustomModel ? 'selected' : '' ?>>Custom / Other Model Slug...</option>
                        </select>
                        <div id="custom_model_wrapper" class="mt-2 <?= $isCustomModel ? '' : 'hidden' ?>">
                            <label for="custom_openrouter_model" class="text-xs font-semibold text-slate-700">Enter custom model slug:</label>
                            <input id="custom_openrouter_model" name="custom_openrouter_model" type="text" maxlength="190"
                                   value="<?= e($isCustomModel ? $savedModel : '') ?>" placeholder="e.g. anthropic/claude-3.5-haiku" class="field mt-1">
                        </div>
                        <p class="mt-1.5 text-[11px] text-slate-500">
                            Loaded <strong class="text-slate-700"><?= count($freeModels) ?> free models</strong> from OpenRouter. Free-tier models cost zero credits and are ideal for 24/7 customer chat.
                        </p>
                    </div>

                    <!-- AI Negotiation Engine Controls -->
                    <div class="sm:col-span-2 mt-2 rounded-xl border border-gray-100 bg-gray-50/80 p-4">
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <span class="inline-flex items-center gap-1 text-xs font-bold uppercase tracking-wider text-brand-700">
                                    <?= svg_icon('sparkles', 'h-3.5 w-3.5') ?> Smart Negotiation &amp; Selling
                                </span>
                                <h3 class="mt-0.5 text-sm font-bold text-gray-900">Bargaining Sales Agent</h3>
                                <p class="mt-0.5 text-[11px] text-slate-500">
                                    Empower the WhatsApp AI assistant to negotiate prices, offer limited deals, and actively close orders.
                                </p>
                            </div>
                            <label class="relative inline-flex items-center cursor-pointer shrink-0 mt-1">
                                <input type="checkbox" name="ai_negotiation_enabled" value="1" <?= (string) setting('ai_negotiation_enabled', '0') === '1' ? 'checked' : '' ?> class="sr-only peer">
                                <div class="w-11 h-6 bg-gray-300 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-brand-600"></div>
                            </label>
                        </div>

                        <div class="mt-4 grid gap-4 sm:grid-cols-2 pt-3 border-t border-gray-200/60">
                            <div>
                                <label for="ai_max_discount_percent" class="label">Maximum Allowed Discount</label>
                                <div class="relative">
                                    <input id="ai_max_discount_percent" name="ai_max_discount_percent" type="number" step="0.5" min="0" max="50"
                                           value="<?= e((string) setting('ai_max_discount_percent', '10')) ?>" class="field pr-10 font-bold">
                                    <span class="pointer-events-none absolute right-4 top-1/2 -translate-y-1/2 text-sm text-slate-400 font-bold">%</span>
                                </div>
                                <p class="mt-1 text-[10px] text-slate-500">Absolute limit. AI will never discount higher than this cap.</p>
                            </div>
                            <div>
                                <label for="ai_negotiation_strategy" class="label">Bargaining Strategy</label>
                                <?php $strat = (string) setting('ai_negotiation_strategy', 'balanced'); ?>
                                <select id="ai_negotiation_strategy" name="ai_negotiation_strategy" class="field cursor-pointer">
                                    <option value="conservative" <?= $strat === 'conservative' ? 'selected' : '' ?>>Conservative (Firm, only discounts on resistance)</option>
                                    <option value="balanced" <?= $strat === 'balanced' ? 'selected' : '' ?>>Balanced (Natural market haggling &amp; bundle deals)</option>
                                    <option value="aggressive" <?= $strat === 'aggressive' ? 'selected' : '' ?>>Dealmaker (Proactive discounts to close fast)</option>
                                </select>
                                <p class="mt-1 text-[10px] text-slate-500">Guides AI tone and when to offer price concessions.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="panel p-6">
                <div class="flex items-center gap-2.5">
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-brand-50 text-brand-700"><?= svg_icon('card', 'h-4 w-4') ?></span>
                    <div>
                        <h2 class="font-display text-base font-bold text-gray-900">Paystack</h2>
                        <p class="text-[11px] text-slate-500">Master keys for split settlements and subscriptions</p>
                    </div>
                </div>
                <div class="mt-5 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="paystack_public_key" class="label">Public key</label>
                        <input id="paystack_public_key" name="paystack_public_key" type="text" maxlength="190"
                               value="<?= e((string) setting('paystack_public_key', '')) ?>" placeholder="pk_live_… or pk_test_…" class="field">
                    </div>
                    <div>
                        <label for="paystack_secret_key" class="label">Secret key</label>
                        <input id="paystack_secret_key" name="paystack_secret_key" type="password" autocomplete="off" maxlength="2000"
                               placeholder="<?= trim((string) setting('paystack_secret_key', '')) !== '' ? 'Saved — ' . e(mask_secret(setting('paystack_secret_key'))) . ' · leave blank to keep' : 'sk_live_… or sk_test_…' ?>" class="field">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="commission_percent" class="label">Platform commission (%)</label>
                        <div class="relative">
                            <input id="commission_percent" name="commission_percent" type="number" step="0.01" min="0" max="50" required
                                   value="<?= e(number_format($commission, 2, '.', '')) ?>" class="field pr-12">
                            <span class="pointer-events-none absolute right-4 top-1/2 -translate-y-1/2 text-sm text-slate-400">%</span>
                        </div>
                        <p class="mt-1.5 text-[11px] leading-relaxed text-slate-500">
                            Taken automatically on each paid order via Paystack <code class="rounded bg-gray-100 px-1 py-0.5 text-[10px] text-slate-600">transaction_charge</code>
                            when the merchant has a subaccount. The remainder settles to the merchant.
                        </p>
                    </div>
                </div>
            </section>

            <section class="panel p-6">
                <div class="flex items-center gap-2.5">
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-brand-50 text-brand-700"><?= svg_icon('whatsapp', 'h-4 w-4') ?></span>
                    <div>
                        <h2 class="font-display text-base font-bold text-gray-900">Meta / WhatsApp Cloud API</h2>
                        <p class="text-[11px] text-slate-500">App-level credentials shared by all merchants</p>
                    </div>
                </div>
                <div class="mt-5 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="meta_app_id" class="label">App ID</label>
                        <input id="meta_app_id" name="meta_app_id" type="text" maxlength="32"
                               value="<?= e((string) setting('meta_app_id', '')) ?>" placeholder="1234567890" class="field">
                    </div>
                    <div>
                        <label for="meta_app_secret" class="label">App secret</label>
                        <input id="meta_app_secret" name="meta_app_secret" type="password" autocomplete="off" maxlength="2000"
                               placeholder="<?= trim((string) setting('meta_app_secret', '')) !== '' ? 'Saved — ' . e(mask_secret(setting('meta_app_secret'))) . ' · leave blank to keep' : 'App secret' ?>" class="field">
                    </div>
                    <div>
                        <label for="meta_verify_token" class="label">Webhook verify token</label>
                        <input id="meta_verify_token" name="meta_verify_token" type="text" maxlength="100" required
                               value="<?= e((string) setting('meta_verify_token', '')) ?>" class="field">
                    </div>
                    <div>
                        <label for="meta_config_id" class="label">Embedded Signup Config ID</label>
                        <input id="meta_config_id" name="meta_config_id" type="text" maxlength="32"
                               value="<?= e((string) setting('meta_config_id', '')) ?>" placeholder="Optional (e.g. 1234567890)" class="field">
                        <p class="mt-1 text-[10px] text-slate-500">From Meta App → WhatsApp → Embedded Signup config.</p>
                    </div>
                    <div class="sm:col-span-2">
                        <label for="meta_access_token" class="label">Master access token (System User / Tech Provider Token)</label>
                        <input id="meta_access_token" name="meta_access_token" type="password" autocomplete="off" maxlength="2000"
                               placeholder="<?= trim((string) setting('meta_access_token', '')) !== '' ? 'Saved — ' . e(mask_secret(setting('meta_access_token'))) . ' · leave blank to keep' : 'Optional fallback / system token' ?>" class="field">
                        <p class="mt-1 text-[10px] text-slate-500">Shared token used for sending WhatsApp messages on behalf of vendors.</p>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="label">Meta callback URL</label>
                        <input type="text" readonly value="<?= e(app_url('webhooks/webhook.php')) ?>" onclick="this.select()"
                               class="field cursor-text font-mono !text-[11px]">
                        <p class="mt-1.5 text-[11px] text-slate-500">Paste this into Meta → WhatsApp → Configuration. Use the same verify token above.</p>
                    </div>
                </div>
            </section>

            <section class="panel p-6">
                <div class="flex items-center gap-2.5">
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-brand-50 text-brand-700"><?= svg_icon('chart', 'h-4 w-4') ?></span>
                    <div>
                        <h2 class="font-display text-base font-bold text-gray-900">Platform economics</h2>
                        <p class="text-[11px] text-slate-500">Pricing, limits and public identity</p>
                    </div>
                </div>
                <div class="mt-5 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="platform_name" class="label">Platform name</label>
                        <input id="platform_name" name="platform_name" type="text" maxlength="80" required value="<?= e((string) setting('platform_name', 'Buddy')) ?>" class="field">
                    </div>
                    <div>
                        <label for="site_url" class="label">Public site URL</label>
                        <input id="site_url" name="site_url" type="url" maxlength="255" value="<?= e((string) setting('site_url', '')) ?>" placeholder="https://yourdomain.com" class="field">
                    </div>
                    <div>
                        <label for="subscription_price" class="label">Premium AI price (₦/month)</label>
                        <input id="subscription_price" name="subscription_price" type="number" step="0.01" min="0" max="10000000" required
                               value="<?= e(number_format($price, 2, '.', '')) ?>" class="field">
                    </div>
                    <div>
                        <label for="free_product_limit" class="label">Free product limit</label>
                        <input id="free_product_limit" name="free_product_limit" type="number" min="0" max="1000000" step="1" required
                               value="<?= e((string) $freeLimit) ?>" class="field">
                    </div>
                    <div>
                        <label for="support_whatsapp" class="label">Support WhatsApp number</label>
                        <input id="support_whatsapp" name="support_whatsapp" type="text" maxlength="20"
                               value="<?= e((string) setting('support_whatsapp', '')) ?>" placeholder="2348012345678" class="field">
                    </div>
                    <div class="flex items-end">
                        <p class="rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-[11px] leading-relaxed text-slate-500">
                            Setting this URL is important behind proxies/ngrok so Paystack callbacks and WhatsApp links resolve correctly.
                        </p>
                    </div>
                </div>
            </section>

            <button type="submit" class="btn-primary"><?= svg_icon('check', 'h-4 w-4') ?> Save platform configuration</button>
        </div>

        <aside class="space-y-4">
            <div class="panel p-5">
                <h3 class="text-xs font-bold uppercase tracking-[0.12em] text-gray-900">Webhooks</h3>
                <div class="mt-4 space-y-4">
                    <div>
                        <p class="text-[11px] font-semibold text-slate-600">Meta / WhatsApp</p>
                        <input type="text" readonly value="<?= e(app_url('webhooks/webhook.php')) ?>" onclick="this.select()"
                               class="field mt-1.5 cursor-text font-mono !text-[10px]">
                    </div>
                    <div>
                        <p class="text-[11px] font-semibold text-slate-600">Paystack</p>
                        <input type="text" readonly value="<?= e(app_url('webhooks/paystack-webhook.php')) ?>" onclick="this.select()"
                               class="field mt-1.5 cursor-text font-mono !text-[10px]">
                    </div>
                </div>
                <p class="mt-3 text-[10px] leading-relaxed text-slate-500">
                    Both endpoints verify signatures. Configure the Paystack URL in Dashboard → Settings → API Keys &amp; Webhooks.
                </p>
            </div>

            <div class="panel p-5">
                <h3 class="text-xs font-bold uppercase tracking-[0.12em] text-gray-900">Security notes</h3>
                <ul class="mt-3 space-y-2.5 text-[11px] leading-relaxed text-slate-600">
                    <li class="flex gap-2"><?= svg_icon('check', 'h-3.5 w-3.5 shrink-0 text-brand-600') ?> Secrets are stored server-side and never rendered back.</li>
                    <li class="flex gap-2"><?= svg_icon('check', 'h-3.5 w-3.5 shrink-0 text-brand-600') ?> Webhooks reject bad HMAC signatures.</li>
                    <li class="flex gap-2"><?= svg_icon('check', 'h-3.5 w-3.5 shrink-0 text-brand-600') ?> Delete <span class="font-mono">install.php</span> after setup.</li>
                    <li class="flex gap-2"><?= svg_icon('check', 'h-3.5 w-3.5 shrink-0 text-brand-600') ?> Change the seeded admin password immediately.</li>
                </ul>
            </div>
        </aside>
    </form>

    <div class="mt-6 max-w-2xl">
        <div class="panel p-6">
            <div class="flex items-center gap-2.5">
                <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-red-50 text-red-600"><?= svg_icon('shield', 'h-4 w-4') ?></span>
                <div>
                    <h2 class="font-display text-base font-bold text-gray-900">Change admin password</h2>
                    <p class="text-[11px] text-slate-500">Rotate the credentials for this control room</p>
                </div>
            </div>
            <form method="post" class="mt-5 grid gap-3 sm:grid-cols-3">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="change_admin_password">
                <div>
                    <label for="current_password" class="label">Current</label>
                    <input id="current_password" name="current_password" type="password" autocomplete="current-password" required class="field">
                </div>
                <div>
                    <label for="new_password" class="label">New password</label>
                    <input id="new_password" name="new_password" type="password" autocomplete="new-password" minlength="10" required class="field">
                </div>
                <div>
                    <label for="new_password_confirm" class="label">Confirm new</label>
                    <input id="new_password_confirm" name="new_password_confirm" type="password" autocomplete="new-password" minlength="10" required class="field">
                </div>
                <div class="sm:col-span-3">
                    <button type="submit" class="btn-secondary text-xs"><?= svg_icon('key', 'h-4 w-4') ?> Update password</button>
                </div>
            </form>
        </div>
    </div>
</main>
</div>
<?php require __DIR__ . '/../partials/footer.php'; ?>
