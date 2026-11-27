<?php
declare(strict_types=1);

require __DIR__ . '/../app/config.php';

$admin = require_admin();
$platformName = setting('platform_name', 'Buddy');

/* ---------------------------------------------------------------------------
 |  Data
 ------------------------------------------------------------------------- */
$commission = commission_rate();
$price = subscription_price();
$freeLimit = (int) setting('free_product_limit', '10');

$stats = db()->query(
    "SELECT
        (SELECT COUNT(*) FROM vendors) AS vendor_count,
        (SELECT COUNT(*) FROM vendors WHERE subscription_status = 'ACTIVE') AS active_vendors,
        (SELECT COUNT(*) FROM vendors
            WHERE plan_tier = 'PREMIUM_AI' AND subscription_status = 'ACTIVE'
              AND (subscription_expires_at IS NULL OR subscription_expires_at > NOW())) AS premium_vendors,
        (SELECT COUNT(*) FROM products) AS product_count,
        (SELECT COUNT(*) FROM orders) AS order_count,
        (SELECT COUNT(*) FROM orders WHERE status = 'PAID') AS paid_orders,
        (SELECT COALESCE(SUM(amount), 0) FROM orders WHERE status = 'PAID') AS gmv,
        (SELECT COALESCE(SUM(platform_fee), 0) FROM orders WHERE status = 'PAID') AS commission_total,
        (SELECT COUNT(*) FROM orders WHERE status = 'PENDING') AS pending_orders"
)->fetch() ?: [];

$stats = array_map(static fn ($v): float => (float) $v, $stats);
$mrr = (float) ($stats['premium_vendors'] ?? 0) * $price;

$recentOrders = db()->query(
    "SELECT o.*, v.store_name
     FROM orders o JOIN vendors v ON v.id = o.vendor_id
     ORDER BY o.created_at DESC LIMIT 10"
)->fetchAll();

$configuration = [
    'OpenRouter AI'      => trim((string) setting('openrouter_api_key', '')) !== '',
    'Paystack'           => trim((string) setting('paystack_secret_key', '')) !== '',
    'Meta signature'     => trim((string) setting('meta_app_secret', '')) !== '',
    'Meta verify token'  => trim((string) setting('meta_verify_token', '')) !== '',
];
$configurationReady = count(array_filter($configuration)) === count($configuration);

$area = 'admin';
$active = 'overview';
$pageTitle = 'Platform overview — ' . $platformName;
$hideNav = true;
$hideFooter = true;
require __DIR__ . '/../partials/head.php';
require __DIR__ . '/../partials/console-nav.php';
?>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="eyebrow">Control room</p>
            <h1 class="mt-1.5 h-section text-2xl sm:text-3xl">Platform overview</h1>
            <p class="mt-1.5 text-sm text-slate-500">Keys, commissions, merchants and money — in one place.</p>
        </div>
        <?php if (!$configurationReady): ?>
            <a href="<?= e(app_url('admin/settings.php')) ?>" class="flex items-center gap-2 rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2 text-xs font-medium text-amber-800 transition hover:bg-amber-100">
                <?= svg_icon('bolt', 'h-4 w-4') ?> Finish platform setup
            </a>
        <?php endif; ?>
    </div>

    <div class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="panel p-4">
            <div class="flex items-center justify-between">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Platform MRR</p>
                <span class="text-brand-600"><?= svg_icon('chart', 'h-4 w-4') ?></span>
            </div>
            <p class="mt-2 font-display text-xl font-bold text-gray-900"><?= e(naira($mrr)) ?></p>
            <p class="mt-0.5 text-[11px] text-slate-500"><?= (int) ($stats['premium_vendors'] ?? 0) ?> Premium AI × <?= e(naira($price)) ?></p>
        </div>
        <div class="panel p-4">
            <div class="flex items-center justify-between">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Commission earned</p>
                <span class="text-brand-600"><?= svg_icon('wallet', 'h-4 w-4') ?></span>
            </div>
            <p class="mt-2 font-display text-xl font-bold text-brand-700"><?= e(naira((float) ($stats['commission_total'] ?? 0))) ?></p>
            <p class="mt-0.5 text-[11px] text-slate-500"><?= e(rtrim(rtrim(number_format($commission, 2, '.', ''), '0'), '.')) ?>% of <?= e(naira((float) ($stats['gmv'] ?? 0))) ?> GMV</p>
        </div>
        <div class="panel p-4">
            <div class="flex items-center justify-between">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Merchants</p>
                <span class="text-slate-400"><?= svg_icon('users', 'h-4 w-4') ?></span>
            </div>
            <p class="mt-2 font-display text-xl font-bold text-gray-900"><?= number_format((int) ($stats['vendor_count'] ?? 0)) ?></p>
            <p class="mt-0.5 text-[11px] text-slate-500"><?= (int) ($stats['active_vendors'] ?? 0) ?> active · <?= number_format((int) ($stats['product_count'] ?? 0)) ?> products</p>
        </div>
        <div class="panel p-4">
            <div class="flex items-center justify-between">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Paid orders</p>
                <span class="text-slate-400"><?= svg_icon('cart', 'h-4 w-4') ?></span>
            </div>
            <p class="mt-2 font-display text-xl font-bold text-gray-900"><?= number_format((int) ($stats['paid_orders'] ?? 0)) ?></p>
            <p class="mt-0.5 text-[11px] text-slate-500"><?= (int) ($stats['pending_orders'] ?? 0) ?> pending · <?= (int) ($stats['order_count'] ?? 0) ?> total</p>
        </div>
    </div>

    <div class="mt-6 grid items-start gap-6 lg:grid-cols-[1fr_320px]">
        <section class="panel overflow-hidden">
            <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4">
                <div>
                    <h2 class="font-display text-base font-bold text-gray-900">Recent orders</h2>
                    <p class="text-xs text-slate-500">Latest activity across every store</p>
                </div>
                <div class="flex items-center gap-3">
                    <a href="<?= e(app_url('admin/analytics.php')) ?>" class="text-xs font-semibold text-brand-600 hover:text-brand-700">Analyze vendors →</a>
                    <a href="<?= e(app_url('admin/merchants.php')) ?>" class="text-xs font-semibold text-brand-700 hover:text-brand-800">Manage merchants →</a>
                </div>
            </div>

            <?php if ($recentOrders === []): ?>
                <div class="px-5 py-14 text-center">
                    <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-xl bg-gray-100 text-slate-400"><?= svg_icon('cart', 'h-5 w-5') ?></span>
                    <p class="mt-3 text-sm font-semibold text-gray-900">No orders yet</p>
                    <p class="mt-1 text-xs text-slate-500">WhatsApp checkouts will appear here as merchants start selling.</p>
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-gray-50 text-[10px] uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="px-5 py-3 font-semibold">Reference</th>
                                <th class="px-4 py-3 font-semibold">Store</th>
                                <th class="px-4 py-3 font-semibold">Amount</th>
                                <th class="px-4 py-3 font-semibold">Fee</th>
                                <th class="px-4 py-3 font-semibold">Status</th>
                                <th class="px-4 py-3 font-semibold">Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentOrders as $order): ?>
                                <tr class="table-row">
                                    <td class="whitespace-nowrap px-5 py-3">
                                        <p class="font-mono text-[11px] text-gray-900"><?= e((string) $order['reference']) ?></p>
                                        <p class="mt-0.5 text-[10px] text-slate-400">+<?= e((string) $order['customer_phone']) ?></p>
                                    </td>
                                    <td class="px-4 py-3 text-xs text-slate-600"><?= e((string) $order['store_name']) ?></td>
                                    <td class="whitespace-nowrap px-4 py-3 text-xs font-semibold text-gray-900"><?= e(naira((float) $order['amount'])) ?></td>
                                    <td class="whitespace-nowrap px-4 py-3 text-xs font-medium text-brand-700"><?= e(naira((float) $order['platform_fee'])) ?></td>
                                    <td class="px-4 py-3">
                                        <?php
                                        $statusTone = match ($order['status']) {
                                            'PAID'    => 'bg-brand-50 text-brand-700 border-brand-200',
                                            'PENDING' => 'bg-amber-50 text-amber-700 border-amber-200',
                                            default   => 'bg-red-50 text-red-700 border-red-200',
                                        };
                                        ?>
                                        <span class="rounded-full border px-2 py-0.5 text-[10px] font-bold <?= $statusTone ?>"><?= e((string) $order['status']) ?></span>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-[11px] text-slate-500"><?= e(date('j M, H:i', strtotime((string) $order['created_at']))) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <aside class="space-y-4">
            <div class="panel p-5">
                <div class="flex items-center justify-between">
                    <h3 class="text-xs font-bold uppercase tracking-[0.12em] text-gray-900">System readiness</h3>
                    <span class="text-[10px] font-bold <?= $configurationReady ? 'text-brand-700' : 'text-amber-600' ?>"><?= $configurationReady ? 'Ready' : 'Incomplete' ?></span>
                </div>
                <ul class="mt-4 space-y-3">
                    <?php foreach ($configuration as $label => $ok): ?>
                        <li class="flex items-center justify-between text-xs">
                            <span class="text-slate-600"><?= e($label) ?></span>
                            <span class="flex items-center gap-1.5 font-medium <?= $ok ? 'text-brand-700' : 'text-amber-600' ?>">
                                <?= svg_icon($ok ? 'check' : 'clock', 'h-3.5 w-3.5') ?>
                                <?= $ok ? 'Configured' : 'Missing' ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <a href="<?= e(app_url('admin/settings.php')) ?>" class="btn-secondary mt-4 w-full justify-center !py-2 text-xs">Configure keys</a>
            </div>

            <div class="panel p-5">
                <h3 class="text-xs font-bold uppercase tracking-[0.12em] text-gray-900">Unit economics</h3>
                <dl class="mt-4 space-y-3 text-xs">
                    <div class="flex items-center justify-between">
                        <dt class="text-slate-500">Subscription</dt>
                        <dd class="font-semibold text-gray-900"><?= e(naira($price)) ?>/mo</dd>
                    </div>
                    <div class="flex items-center justify-between">
                        <dt class="text-slate-500">Commission</dt>
                        <dd class="font-semibold text-brand-700"><?= e(rtrim(rtrim(number_format($commission, 2, '.', ''), '0'), '.')) ?>%</dd>
                    </div>
                    <div class="flex items-center justify-between">
                        <dt class="text-slate-500">Free product cap</dt>
                        <dd class="font-semibold text-gray-900"><?= $freeLimit ?></dd>
                    </div>
                    <div class="flex items-center justify-between border-t border-gray-100 pt-3">
                        <dt class="text-slate-500">Premium merchants</dt>
                        <dd class="font-semibold text-gray-900"><?= (int) ($stats['premium_vendors'] ?? 0) ?></dd>
                    </div>
                </dl>
            </div>

            <div class="panel p-5">
                <h3 class="text-xs font-bold uppercase tracking-[0.12em] text-gray-900">Quick actions</h3>
                <div class="mt-3 space-y-2">
                    <a href="<?= e(app_url('admin/analytics.php')) ?>" class="btn-secondary w-full justify-center !py-2 text-xs">Vendor analytics</a>
                    <a href="<?= e(app_url('admin/merchants.php')) ?>" class="btn-secondary w-full justify-center !py-2 text-xs">Merchant directory</a>
                    <a href="<?= e(app_url('admin/settings.php')) ?>" class="btn-secondary w-full justify-center !py-2 text-xs">Platform configuration</a>
                </div>
            </div>
        </aside>
    </div>
</main>
</div>
<?php require __DIR__ . '/../partials/footer.php'; ?>
