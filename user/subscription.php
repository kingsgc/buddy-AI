<?php
declare(strict_types=1);

require __DIR__ . '/../app/config.php';

$vendor = require_vendor();
$platformName = setting('platform_name', 'Buddy');

/* ---------------------------------------------------------------------------
 |  Actions
 ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'start_subscription') {
        $price = subscription_price();

        if ($price <= 0) {
            flash('error', 'Subscriptions are not available right now. Contact platform support.');
            redirect(app_url('user/subscription.php'));
        }

        $reference = 'SUB-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $result = paystack_request('POST', 'transaction/initialize', [
            'email'        => (string) $vendor['owner_email'],
            'amount'       => (int) round($price * 100),
            'currency'     => 'NGN',
            'reference'    => $reference,
            'callback_url' => app_url('user/subscription.php?payment=success'),
            'channels'     => ['card', 'bank', 'ussd', 'bank_transfer', 'mobile_money'],
            'metadata'     => ['type' => 'subscription', 'vendor_id' => (int) $vendor['id']],
        ]);

        if ($result['ok'] && !empty($result['data']['authorization_url'])) {
            redirect((string) $result['data']['authorization_url']);
        }

        log_event('vendor', 'Subscription init failed', [
            'vendor_id' => (int) $vendor['id'],
            'message'   => $result['message'],
        ]);
        flash('error', 'Could not start checkout: ' . ($result['message'] ?: 'Paystack is unavailable.'));
        redirect(app_url('user/subscription.php'));
    }

    redirect(app_url('user/index.php'));
}

/* ---------------------------------------------------------------------------
 |  Data
 ------------------------------------------------------------------------- */
$vendor = current_vendor(true) ?? $vendor;
$entitlement = vendor_entitlement($vendor);
$limit = vendor_product_limit($vendor);
$premium = $vendor['plan_tier'] === 'PREMIUM_AI';
$subaccountConnected = trim((string) ($vendor['paystack_subaccount_code'] ?? '')) !== '';

$area = 'user';
$active = 'subscription';
$pageTitle = 'Subscription — ' . $vendor['store_name'];
$hideNav = true;
$hideFooter = true;
require __DIR__ . '/../partials/head.php';
require __DIR__ . '/../partials/console-nav.php';
?>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="eyebrow">Billing</p>
            <h1 class="mt-1.5 h-section text-2xl sm:text-3xl">Subscription</h1>
            <p class="mt-1.5 text-sm text-slate-500">Your plan, renewal date and what Premium AI unlocks.</p>
        </div>
    </div>

    <?php if (($_GET['payment'] ?? '') === 'success'): ?>
        <div class="mt-6 flex items-start gap-3 rounded-xl border border-brand-200 bg-brand-50 px-4 py-3 text-sm text-brand-800">
            <span class="mt-0.5 shrink-0 text-brand-600"><?= svg_icon('check', 'h-5 w-5') ?></span>
            <div>
                <p class="font-bold">Payment received</p>
                <p class="mt-0.5 text-brand-700">Paystack is confirming the charge. Your plan activates automatically in a few seconds — refresh shortly.</p>
            </div>
        </div>
    <?php endif; ?>

    <div class="mt-6 grid items-start gap-6 lg:grid-cols-[1fr_340px]">
        <section class="panel overflow-hidden">
            <div class="border-b border-gray-100 bg-brand-50/60 px-6 py-6">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-[0.14em] text-brand-700">Current plan</p>
                        <h2 class="mt-1.5 font-display text-2xl font-bold tracking-tight text-gray-900"><?= $premium ? 'Premium AI' : 'Starter (Free)' ?></h2>
                    </div>
                    <span class="rounded-full border px-3 py-1 text-[10px] font-bold uppercase tracking-wider <?= $entitlement['active'] ? 'border-brand-200 bg-white text-brand-700' : 'border-amber-200 bg-amber-50 text-amber-700' ?>">
                        <?= $entitlement['active'] ? 'Active' : 'Paused' ?>
                    </span>
                </div>
                <p class="mt-3 max-w-lg text-sm leading-relaxed text-slate-600">
                    <?php if ($premium): ?>
                        Your AI sales rep is live<?= !empty($vendor['subscription_expires_at']) ? ' until ' . e(date('j F Y', strtotime((string) $vendor['subscription_expires_at']))) : '' ?>
                        with an unlimited product catalogue.
                    <?php else: ?>
                        You’re on the free plan with up to <?= $limit ?> products. Upgrade for an unlimited catalogue and priority AI.
                    <?php endif; ?>
                </p>
            </div>

            <div class="px-6 py-6">
                <div class="flex flex-wrap items-end justify-between gap-4 rounded-xl border border-gray-200 bg-gray-50 p-5">
                    <div>
                        <p class="text-xs font-medium text-slate-500">Premium AI · 30 days</p>
                        <p class="mt-1 font-display text-3xl font-bold tracking-tight text-gray-900">
                            <?= e(naira(subscription_price())) ?><span class="text-sm font-semibold text-slate-500">/month</span>
                        </p>
                    </div>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="start_subscription">
                        <button type="submit" class="btn-primary">
                            <?= svg_icon('card', 'h-4 w-4') ?> <?= $premium ? 'Extend 1 month' : 'Upgrade now' ?>
                        </button>
                    </form>
                </div>

                <ul class="mt-6 grid gap-3 sm:grid-cols-2">
                    <?php
                    $perks = [
                        ['box', 'Unlimited products', 'No catalogue cap — list your full inventory.'],
                        ['sparkles', 'Priority AI', 'Your rep gets the full catalogue in every reply.'],
                        ['whatsapp', 'Automated alerts', 'New paid orders land on your WhatsApp instantly.'],
                        ['wallet', 'Split settlement', 'Paystack pays you directly; commission is automatic.'],
                    ];
                    foreach ($perks as [$icon, $title, $copy]): ?>
                        <li class="flex items-start gap-3 rounded-xl border border-gray-200 bg-white p-3.5">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-700"><?= svg_icon($icon, 'h-4 w-4') ?></span>
                            <div>
                                <p class="text-xs font-bold text-gray-900"><?= e($title) ?></p>
                                <p class="mt-0.5 text-[11px] leading-relaxed text-slate-500"><?= e($copy) ?></p>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <p class="mt-5 flex items-start gap-2 text-[11px] leading-relaxed text-slate-500">
                    <span class="mt-0.5 shrink-0 text-slate-400"><?= svg_icon('shield', 'h-4 w-4') ?></span>
                    Billing is handled by Paystack. Plan time stacks onto any remaining days. Cancel anytime by letting the plan expire.
                </p>
            </div>
        </section>

        <aside class="space-y-4">
            <div class="panel p-5">
                <h3 class="text-xs font-bold uppercase tracking-[0.12em] text-gray-900">Settlement</h3>
                <div class="mt-3 flex items-start gap-2.5">
                    <span class="mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full <?= $subaccountConnected ? 'bg-brand-100 text-brand-700' : 'bg-amber-100 text-amber-600' ?>">
                        <?= svg_icon($subaccountConnected ? 'check' : 'clock', 'h-3 w-3') ?>
                    </span>
                    <div>
                        <p class="text-xs font-semibold text-gray-900"><?= $subaccountConnected ? 'Subaccount connected' : 'Subaccount missing' ?></p>
                        <p class="mt-0.5 text-[11px] leading-relaxed text-slate-500">
                            <?= $subaccountConnected
                                ? 'Paid orders settle straight to your bank via Paystack.'
                                : 'Checkout is blocked until you add a Paystack subaccount code.' ?>
                        </p>
                        <?php if (!$subaccountConnected): ?>
                            <a href="<?= e(app_url('user/settings.php')) ?>" class="mt-2 inline-block text-[11px] font-bold text-brand-600 hover:text-brand-700">Add subaccount →</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="panel p-5">
                <h3 class="text-xs font-bold uppercase tracking-[0.12em] text-gray-900">Platform commission</h3>
                <p class="mt-2 font-display text-2xl font-bold text-gray-900"><?= e(rtrim(rtrim(number_format(commission_rate(), 2, '.', ''), '0'), '.')) ?>%</p>
                <p class="mt-1 text-[11px] leading-relaxed text-slate-500">
                    Deducted automatically on every paid order. On a <?= e(naira(10000)) ?> sale you receive
                    <?= e(naira(10000 - (10000 * commission_rate() / 100))) ?>.
                </p>
            </div>

            <div class="panel p-5">
                <h3 class="text-xs font-bold uppercase tracking-[0.12em] text-gray-900">Need help?</h3>
                <p class="mt-2 text-[11px] leading-relaxed text-slate-500">Message platform support for billing or onboarding help.</p>
                <?php $support = setting('support_whatsapp', ''); ?>
                <?php if ($support !== ''): ?>
                    <a href="<?= e(wa_link($support, 'Hi support, I need help with my ' . $platformName . ' subscription.') ?? '#') ?>" target="_blank" rel="noopener noreferrer" class="btn-secondary mt-3 w-full justify-center text-xs">
                        <?= svg_icon('whatsapp', 'h-4 w-4') ?> Contact support
                    </a>
                <?php else: ?>
                    <p class="mt-2 text-[11px] text-slate-400">Support number not configured yet.</p>
                <?php endif; ?>
            </div>
        </aside>
    </div>
</main>
</div>
<?php require __DIR__ . '/../partials/footer.php'; ?>
