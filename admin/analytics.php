<?php
declare(strict_types=1);

require __DIR__ . '/../app/config.php';

$admin = require_admin();
$platformName = setting('platform_name', 'Buddy');
$commission = commission_rate();

/* ---------------------------------------------------------------------------
 |  Portfolio KPIs
 ------------------------------------------------------------------------- */
$portfolio = db()->query(
    "SELECT
        COUNT(*) AS vendors,
        COALESCE(SUM(subscription_status = 'ACTIVE'), 0) AS active,
        COALESCE(SUM(subscription_status = 'EXPIRED'), 0) AS expired,
        COALESCE(SUM(plan_tier = 'PREMIUM_AI' AND subscription_status = 'ACTIVE'
            AND (subscription_expires_at IS NULL OR subscription_expires_at > NOW())), 0) AS premium_live,
        COALESCE(SUM(plan_tier = 'PREMIUM_AI' AND subscription_status = 'ACTIVE'
            AND subscription_expires_at BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 7 DAY)), 0) AS expiring_soon
     FROM vendors"
)->fetch() ?: [];

$money = db()->query(
    "SELECT
        COALESCE(SUM(status = 'PAID'), 0) AS paid_orders,
        COALESCE(SUM(CASE WHEN status = 'PAID' THEN amount END), 0) AS gmv,
        COALESCE(SUM(CASE WHEN status = 'PAID' THEN platform_fee END), 0) AS fees,
        COALESCE(SUM(CASE WHEN status = 'PAID' AND COALESCE(paid_at, created_at) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) THEN amount END), 0) AS gmv_30d,
        COALESCE(SUM(CASE WHEN status = 'PAID' AND COALESCE(paid_at, created_at) >= DATE_SUB(CURDATE(), INTERVAL 60 DAY)
                            AND COALESCE(paid_at, created_at) <  DATE_SUB(CURDATE(), INTERVAL 30 DAY) THEN amount END), 0) AS gmv_prev_30d,
        COALESCE(SUM(CASE WHEN status = 'PENDING' THEN 1 END), 0) AS pending_orders,
        COUNT(DISTINCT CASE WHEN status = 'PAID' THEN customer_phone END) AS customers
     FROM orders"
)->fetch() ?: [];

/* 30-day series, zero-filled ---------------------------------------------- */
$seriesRows = db()->query(
    "SELECT DATE(COALESCE(paid_at, created_at)) AS d,
            COALESCE(SUM(amount), 0)            AS revenue,
            COUNT(*)                            AS orders
     FROM orders
     WHERE status = 'PAID' AND COALESCE(paid_at, created_at) >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
     GROUP BY d"
)->fetchAll();
$byDay = [];
foreach ($seriesRows as $row) {
    $byDay[(string) $row['d']] = ['revenue' => (float) $row['revenue'], 'orders' => (int) $row['orders']];
}
$chartLabels = $chartRevenue = $chartOrders = [];
for ($i = 29; $i >= 0; $i--) {
    $day = date('Y-m-d', strtotime('-' . $i . ' days'));
    $chartLabels[] = date('j M', strtotime($day));
    $chartRevenue[] = $byDay[$day]['revenue'] ?? 0.0;
    $chartOrders[] = $byDay[$day]['orders'] ?? 0;
}

/* ---------------------------------------------------------------------------
 |  Vendor leaderboard
 ------------------------------------------------------------------------- */
$vendors = db()->query(
    "SELECT v.id, v.store_name, v.plan_tier, v.subscription_status, v.subscription_expires_at, v.created_at,
            v.whatsapp_display_phone, v.paystack_subaccount_code,
            (SELECT COUNT(*) FROM products p WHERE p.vendor_id = v.id) AS products,
            (SELECT COUNT(*) FROM products p WHERE p.vendor_id = v.id AND p.stock > 0) AS in_stock,
            COALESCE(SUM(o.status = 'PAID'), 0) AS paid_orders,
            COALESCE(SUM(CASE WHEN o.status = 'PAID' THEN o.amount END), 0) AS revenue,
            COALESCE(SUM(CASE WHEN o.status = 'PAID' THEN o.platform_fee END), 0) AS fees,
            COALESCE(SUM(CASE WHEN o.status = 'PAID' AND COALESCE(o.paid_at, o.created_at) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) THEN o.amount END), 0) AS revenue_30d,
            COALESCE(SUM(CASE WHEN o.status = 'PENDING' THEN 1 END), 0) AS pending_orders,
            COUNT(DISTINCT CASE WHEN o.status = 'PAID' THEN o.customer_phone END) AS customers,
            MAX(CASE WHEN o.status = 'PAID' THEN COALESCE(o.paid_at, o.created_at) END) AS last_sale_at
     FROM vendors v
     LEFT JOIN orders o ON o.vendor_id = v.id
     GROUP BY v.id
     ORDER BY revenue DESC, paid_orders DESC, v.created_at DESC
     LIMIT 200"
)->fetchAll();

$maxRevenue = $vendors !== [] ? max(array_map(static fn (array $v): float => (float) $v['revenue'], $vendors)) : 0.0;
$topVendors = array_slice(array_values(array_filter($vendors, static fn (array $v): bool => (float) $v['revenue'] > 0)), 0, 10);

$leaderLabels = array_slice(array_map(static fn (array $v): string => (string) $v['store_name'], $topVendors), 0, 10);
$leaderValues = array_slice(array_map(static fn (array $v): float => (float) $v['revenue'], $topVendors), 0, 10);

/* Portfolio health segments ----------------------------------------------- */
$zeroRevenue = array_values(array_filter($vendors, static fn (array $v): bool => (int) $v['paid_orders'] === 0));
$zeroProducts = array_values(array_filter($vendors, static fn (array $v): bool => (int) $v['products'] === 0));
$expiredList = array_values(array_filter($vendors, static fn (array $v): bool => $v['subscription_status'] !== 'ACTIVE'));

/* Catalogue composition ---------------------------------------------------- */
$categories = db()->query(
    "SELECT p.category,
            COUNT(*) AS products,
            COUNT(DISTINCT p.vendor_id) AS stores,
            AVG(p.price) AS avg_price,
            COALESCE(SUM(p.stock), 0) AS units
     FROM products p
     JOIN vendors v ON v.id = p.vendor_id
     GROUP BY p.category
     ORDER BY products DESC, stores DESC
     LIMIT 10"
)->fetchAll();

/* Deltas ------------------------------------------------------------------- */
$gmv30 = (float) ($money['gmv_30d'] ?? 0);
$gmvPrev30 = (float) ($money['gmv_prev_30d'] ?? 0);
$deltaPct = $gmvPrev30 > 0 ? (($gmv30 - $gmvPrev30) / $gmvPrev30) * 100 : ($gmv30 > 0 ? 100.0 : 0.0);
$aov = (int) ($money['paid_orders'] ?? 0) > 0 ? (float) $money['gmv'] / (int) $money['paid_orders'] : 0.0;
$pct = static fn (float $part, float $whole): int => $whole > 0 ? (int) round($part / $whole * 100) : 0;

$area = 'admin';
$active = 'analytics';
$pageTitle = 'Vendor analytics — ' . $platformName;
$pageDescription = 'Advanced per-vendor revenue, order, customer and catalogue analysis for the super admin.';
$hideNav = true;
$hideFooter = true;
require __DIR__ . '/../partials/head.php';
require __DIR__ . '/../partials/console-nav.php';
?>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="eyebrow">Control room</p>
            <h1 class="mt-1.5 h-section text-2xl sm:text-3xl">Vendor analytics</h1>
            <p class="mt-1.5 text-sm text-slate-500">Revenue, customers and catalogue health across every store — last 30 days.</p>
        </div>
        <a href="<?= e(app_url('admin/merchants.php')) ?>" class="btn-secondary text-xs">
            <?= svg_icon('users', 'h-4 w-4') ?> Merchant directory
        </a>
    </div>

    <!-- KPI strip -->
    <div class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-3 xl:grid-cols-6">
        <div class="panel p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Vendors</p>
            <p class="mt-1.5 font-display text-xl font-bold text-gray-900"><?= number_format((int) ($portfolio['vendors'] ?? 0)) ?></p>
            <p class="mt-0.5 text-[11px] text-slate-500"><?= (int) ($portfolio['active'] ?? 0) ?> active · <?= (int) ($portfolio['premium_live'] ?? 0) ?> premium</p>
        </div>
        <div class="panel p-4">
            <div class="flex items-center justify-between">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">GMV (30d)</p>
                <span class="flex items-center gap-0.5 text-[10px] font-bold <?= $deltaPct >= 0 ? 'text-brand-700' : 'text-red-600' ?>">
                    <?= svg_icon($deltaPct >= 0 ? 'arrow-right' : 'bolt', 'h-3 w-3 rotate-[-45deg]') ?>
                    <?= e(number_format(abs($deltaPct), 0)) ?>%
                </span>
            </div>
            <p class="mt-1.5 font-display text-xl font-bold text-brand-700"><?= e(naira($gmv30)) ?></p>
            <p class="mt-0.5 text-[11px] text-slate-500">vs <?= e(naira($gmvPrev30)) ?> previous 30d</p>
        </div>
        <div class="panel p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Commission (30d)</p>
            <p class="mt-1.5 font-display text-xl font-bold text-gray-900"><?= e(naira($gmv30 * $commission / 100)) ?></p>
            <p class="mt-0.5 text-[11px] text-slate-500"><?= e(naira((float) ($money['fees'] ?? 0))) ?> all-time at <?= e(rtrim(rtrim(number_format($commission, 2, '.', ''), '0'), '.')) ?>%</p>
        </div>
        <div class="panel p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Paid orders</p>
            <p class="mt-1.5 font-display text-xl font-bold text-gray-900"><?= number_format((int) ($money['paid_orders'] ?? 0)) ?></p>
            <p class="mt-0.5 text-[11px] text-slate-500"><?= (int) ($money['pending_orders'] ?? 0) ?> pending · <?= e(naira($aov)) ?> avg</p>
        </div>
        <div class="panel p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Customers</p>
            <p class="mt-1.5 font-display text-xl font-bold text-gray-900"><?= number_format((int) ($money['customers'] ?? 0)) ?></p>
            <p class="mt-0.5 text-[11px] text-slate-500">distinct buyers in chat</p>
        </div>
        <div class="panel p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">At risk</p>
            <p class="mt-1.5 font-display text-xl font-bold text-red-600"><?= (int) ($portfolio['expired'] ?? 0) ?></p>
            <p class="mt-0.5 text-[11px] text-slate-500">expired · <?= (int) ($portfolio['expiring_soon'] ?? 0) ?> expiring ≤7d</p>
        </div>
    </div>

    <!-- Trend chart -->
    <div class="panel mt-6 p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-display text-base font-bold text-gray-900">Daily paid revenue &amp; orders</h2>
                <p class="mt-0.5 text-xs text-slate-500">Settled (PAID) orders per day, last 30 days</p>
            </div>
            <div class="flex items-center gap-4 text-[11px] font-medium text-slate-500">
                <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-brand-500"></span> Revenue (₦)</span>
                <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-blue-500"></span> Orders</span>
            </div>
        </div>
        <div class="mt-4 h-72">
            <canvas id="trendChart" aria-label="Daily paid revenue and orders" role="img"></canvas>
        </div>
    </div>

    <div class="mt-6 grid items-start gap-6 xl:grid-cols-[1fr_340px]">
        <!-- Leaderboard -->
        <section class="panel overflow-hidden">
            <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4">
                <div>
                    <h2 class="font-display text-base font-bold text-gray-900">Vendor leaderboard</h2>
                    <p class="text-xs text-slate-500">Ranked by all-time paid revenue · click a store for the full analysis</p>
                </div>
            </div>
            <?php if ($vendors === []): ?>
                <div class="px-5 py-14 text-center">
                    <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-xl bg-gray-100 text-slate-400"><?= svg_icon('users', 'h-5 w-5') ?></span>
                    <p class="mt-3 text-sm font-semibold text-gray-900">No vendors yet</p>
                    <p class="mt-1 text-xs text-slate-500">Sign-ups will appear here with revenue, customers and catalogue stats.</p>
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-gray-50 text-[10px] uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="px-5 py-3 font-semibold">#</th>
                                <th class="px-4 py-3 font-semibold">Store</th>
                                <th class="px-4 py-3 font-semibold">Revenue</th>
                                <th class="px-4 py-3 font-semibold">30d</th>
                                <th class="px-4 py-3 font-semibold">Orders</th>
                                <th class="px-4 py-3 font-semibold">AOV</th>
                                <th class="px-4 py-3 font-semibold">Customers</th>
                                <th class="px-4 py-3 font-semibold">Products</th>
                                <th class="px-4 py-3 font-semibold">Plan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_slice($vendors, 0, 25) as $rank => $v): ?>
                                <?php
                                $vRevenue = (float) $v['revenue'];
                                $vOrders = (int) $v['paid_orders'];
                                $vAov = $vOrders > 0 ? $vRevenue / $vOrders : 0.0;
                                $sharePct = $maxRevenue > 0 ? (int) round($vRevenue / $maxRevenue * 100) : 0;
                                $isPremium = $v['plan_tier'] === 'PREMIUM_AI' && $v['subscription_status'] === 'ACTIVE';
                                ?>
                                <tr class="table-row">
                                    <td class="px-5 py-3 text-xs font-bold text-slate-400"><?= $rank + 1 ?></td>
                                    <td class="px-4 py-3">
                                        <a href="<?= e(app_url('admin/vendor.php?id=' . (int) $v['id'])) ?>" class="group flex items-center gap-2.5">
                                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-[11px] font-bold text-brand-700"><?= e(initials((string) $v['store_name'])) ?></span>
                                            <span class="min-w-0">
                                                <span class="block max-w-[170px] truncate text-xs font-semibold text-gray-900 group-hover:text-brand-700"><?= e((string) $v['store_name']) ?></span>
                                                <span class="mt-0.5 block h-1 w-full max-w-[170px] overflow-hidden rounded-full bg-gray-100">
                                                    <span class="block h-full rounded-full bg-brand-500" style="width: <?= $sharePct ?>%"></span>
                                                </span>
                                            </span>
                                        </a>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-xs font-bold text-gray-900"><?= e(naira($vRevenue)) ?></td>
                                    <td class="whitespace-nowrap px-4 py-3 text-xs font-medium <?= (float) $v['revenue_30d'] > 0 ? 'text-brand-700' : 'text-slate-400' ?>"><?= e(naira((float) $v['revenue_30d'])) ?></td>
                                    <td class="px-4 py-3 text-xs text-slate-600">
                                        <?= $vOrders ?>
                                        <?php if ((int) $v['pending_orders'] > 0): ?>
                                            <span class="ml-1 text-[10px] text-amber-600">+<?= (int) $v['pending_orders'] ?>⏳</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-600"><?= e(naira($vAov)) ?></td>
                                    <td class="px-4 py-3 text-xs text-slate-600"><?= (int) $v['customers'] ?></td>
                                    <td class="px-4 py-3 text-xs text-slate-600">
                                        <?= (int) $v['products'] ?>
                                        <span class="text-[10px] text-slate-400">(<?= (int) $v['in_stock'] ?> in stock)</span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <span class="rounded-full px-2 py-1 text-[10px] font-bold uppercase tracking-wider <?= $isPremium ? 'bg-brand-50 text-brand-700 ring-1 ring-brand-200' : ($v['subscription_status'] !== 'ACTIVE' ? 'bg-red-50 text-red-600 ring-1 ring-red-200' : 'bg-gray-100 text-slate-500') ?>">
                                            <?= $v['subscription_status'] !== 'ACTIVE' ? 'Expired' : ($isPremium ? 'Premium' : 'Free') ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <aside class="space-y-4">
            <?php if ($topVendors !== []): ?>
                <div class="panel p-5">
                    <h3 class="text-xs font-bold uppercase tracking-[0.12em] text-gray-900">Top stores by revenue</h3>
                    <div class="mt-4 h-64">
                        <canvas id="leaderChart" aria-label="Top stores by revenue" role="img"></canvas>
                    </div>
                </div>
            <?php endif; ?>

            <div class="panel p-5">
                <h3 class="text-xs font-bold uppercase tracking-[0.12em] text-gray-900">Portfolio health</h3>
                <ul class="mt-4 space-y-3 text-xs">
                    <li class="flex items-center justify-between">
                        <span class="text-slate-600">Stores with no sales</span>
                        <span class="font-bold <?= $zeroRevenue !== [] ? 'text-amber-600' : 'text-brand-700' ?>"><?= count($zeroRevenue) ?></span>
                    </li>
                    <li class="flex items-center justify-between">
                        <span class="text-slate-600">Empty catalogues</span>
                        <span class="font-bold <?= $zeroProducts !== [] ? 'text-amber-600' : 'text-brand-700' ?>"><?= count($zeroProducts) ?></span>
                    </li>
                    <li class="flex items-center justify-between">
                        <span class="text-slate-600">Expired subscriptions</span>
                        <span class="font-bold <?= $expiredList !== [] ? 'text-red-600' : 'text-brand-700' ?>"><?= count($expiredList) ?></span>
                    </li>
                    <li class="flex items-center justify-between border-t border-gray-100 pt-3">
                        <span class="text-slate-600">Premium conversion</span>
                        <span class="font-bold text-gray-900"><?= $pct((float) ($portfolio['premium_live'] ?? 0), (float) ($portfolio['vendors'] ?? 0)) ?>%</span>
                    </li>
                </ul>
                <?php if ($zeroProducts !== []): ?>
                    <p class="mt-4 border-t border-gray-100 pt-3 text-[11px] leading-relaxed text-slate-500">
                        Stores without products never appear in chat:
                        <?php
                    $names = array_slice(array_map(static fn (array $v): string => (string) $v['store_name'], $zeroProducts), 0, 3);
                        echo e(implode(', ', $names)) . (count($zeroProducts) > 3 ? ' +' . (count($zeroProducts) - 3) . ' more' : '');
                        ?>.
                    </p>
                <?php endif; ?>
            </div>

            <div class="panel p-5">
                <h3 class="text-xs font-bold uppercase tracking-[0.12em] text-gray-900">Catalogue by category</h3>
                <?php if ($categories === []): ?>
                    <p class="mt-3 text-xs text-slate-500">No products listed yet.</p>
                <?php else: ?>
                    <ul class="mt-4 space-y-3">
                        <?php foreach ($categories as $cat): ?>
                            <li>
                                <div class="flex items-center justify-between text-xs">
                                    <span class="font-medium text-gray-900"><?= e((string) $cat['category']) ?></span>
                                    <span class="text-slate-500"><?= (int) $cat['products'] ?> items · <?= (int) $cat['stores'] ?> stores</span>
                                </div>
                                <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-gray-100">
                                    <div class="h-full rounded-full bg-blue-500" style="width: <?= $pct((float) $cat['products'], (float) array_sum(array_map(static fn (array $c): float => (float) $c['products'], $categories))) ?>%"></div>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </aside>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script>
        (function () {
            if (!window.Chart) { return; }
            var css = getComputedStyle(document.documentElement);
            var gridColor = css.getPropertyValue('--border').trim() || '#eef0f3';
            var labelColor = css.getPropertyValue('--text-3').trim() || '#7d8798';
            var lineColor = css.getPropertyValue('--text-2').trim() || '#475467';
            Chart.defaults.font.family = "Inter, ui-sans-serif, system-ui, sans-serif";
            Chart.defaults.color = labelColor;

            var trend = document.getElementById('trendChart');
            if (trend) {
                new Chart(trend, {
                    data: {
                        labels: <?= json_encode($chartLabels) ?>,
                        datasets: [
                            {
                                type: 'bar',
                                label: 'Revenue (₦)',
                                data: <?= json_encode($chartRevenue) ?>,
                                backgroundColor: 'rgba(99,102,241,.85)',
                                hoverBackgroundColor: '#4f46e5',
                                borderRadius: 4,
                                yAxisID: 'y'
                            },
                            {
                                type: 'line',
                                label: 'Orders',
                                data: <?= json_encode($chartOrders) ?>,
                                borderColor: lineColor,
                                backgroundColor: 'rgba(99,102,241,.10)',
                                pointBackgroundColor: lineColor,
                                pointRadius: 2.5,
                                tension: .35,
                                fill: true,
                                yAxisID: 'y1'
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: function (ctx) {
                                        return ctx.dataset.yAxisID === 'y'
                                            ? ' ₦' + Number(ctx.parsed.y).toLocaleString()
                                            : ' ' + ctx.parsed.y + ' order(s)';
                                    }
                                }
                            }
                        },
                        scales: {
                            x: { grid: { display: false }, ticks: { maxTicksLimit: 10, maxRotation: 0 } },
                            y: { position: 'left', grid: { color: gridColor }, ticks: { callback: function (v) { return '₦' + (v >= 1000 ? (v / 1000) + 'k' : v); } } },
                            y1: { position: 'right', grid: { drawOnChartArea: false }, ticks: { precision: 0 }, beginAtZero: true }
                        }
                    }
                });
            }

            var leader = document.getElementById('leaderChart');
            if (leader) {
                new Chart(leader, {
                    type: 'bar',
                    data: {
                        labels: <?= json_encode($leaderLabels) ?>,
                        datasets: [{
                            data: <?= json_encode($leaderValues) ?>,
                            backgroundColor: 'rgba(99,102,241,.85)',
                            hoverBackgroundColor: '#4f46e5',
                            borderRadius: 4
                        }]
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: { callbacks: { label: function (ctx) { return ' ₦' + Number(ctx.parsed.x).toLocaleString(); } } }
                        },
                        scales: {
                            x: { grid: { color: gridColor }, ticks: { callback: function (v) { return '₦' + (v >= 1000 ? (v / 1000) + 'k' : v); } } },
                            y: { grid: { display: false }, ticks: { font: { size: 10 } } }
                        }
                    }
                });
            }
        })();
    </script>
</main>
</div>
<?php require __DIR__ . '/../partials/footer.php'; ?>
