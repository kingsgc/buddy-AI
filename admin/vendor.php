<?php
declare(strict_types=1);

require __DIR__ . '/../app/config.php';

$admin = require_admin();
$platformName = setting('platform_name', 'Buddy');

$vendorId = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare('SELECT * FROM vendors WHERE id = ? LIMIT 1');
$stmt->execute([$vendorId]);
$vendor = $stmt->fetch();

if (!$vendor) {
    http_response_code(404);
    $area = 'admin';
    $active = 'analytics';
    $pageTitle = 'Vendor not found — ' . $platformName;
    $hideNav = true;
    $hideFooter = true;
    require __DIR__ . '/../partials/head.php';
    require __DIR__ . '/../partials/console-nav.php';
    ?>
    <div class="flex min-h-[50vh] flex-col items-center justify-center text-center">
        <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-gray-100 text-slate-400"><?= svg_icon('users', 'h-6 w-6') ?></span>
        <h1 class="mt-4 h-section text-xl">Vendor not found</h1>
        <p class="mt-2 text-sm text-slate-500">The account may have been deleted.</p>
        <a href="<?= e(app_url('admin/analytics.php')) ?>" class="btn-secondary mt-6 text-xs">Back to analytics</a>
    </div>
    </main></div>
    <?php
    require __DIR__ . '/../partials/footer.php';
    exit;
}

$entitlement = vendor_entitlement($vendor);
$isPremium = $vendor['plan_tier'] === 'PREMIUM_AI';

/* ---------------------------------------------------------------------------
 |  Aggregates
 ------------------------------------------------------------------------- */
$agg = db()->prepare(
    "SELECT
        COALESCE(SUM(o.status = 'PAID'), 0) AS paid_orders,
        COALESCE(SUM(CASE WHEN o.status = 'PAID' THEN o.amount END), 0) AS revenue,
        COALESCE(SUM(CASE WHEN o.status = 'PAID' THEN o.platform_fee END), 0) AS fees,
        COALESCE(SUM(CASE WHEN o.status = 'PAID' AND COALESCE(o.paid_at, o.created_at) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) THEN o.amount END), 0) AS revenue_30d,
        COALESCE(SUM(CASE WHEN o.status = 'PENDING' THEN 1 END), 0) AS pending_orders,
        COUNT(DISTINCT CASE WHEN o.status = 'PAID' THEN o.customer_phone END) AS customers,
        COUNT(DISTINCT CASE WHEN o.status = 'PAID' AND pc.cnt > 1 THEN o.customer_phone END) AS repeat_customers,
        MAX(CASE WHEN o.status = 'PAID' THEN COALESCE(o.paid_at, o.created_at) END) AS last_sale_at
     FROM orders o
     LEFT JOIN (
        SELECT customer_phone, COUNT(*) AS cnt
        FROM orders WHERE status = 'PAID' AND vendor_id = ?
        GROUP BY customer_phone
     ) pc ON pc.customer_phone = o.customer_phone
     WHERE o.vendor_id = ?"
);
$agg->execute([$vendorId, $vendorId]);
$stats = $agg->fetch() ?: [];
$stats = array_map(static fn ($v) => is_numeric($v) ? $v : $v, $stats);

$catalogue = db()->query(
    'SELECT COUNT(*) AS products,
            COALESCE(SUM(stock > 0), 0) AS in_stock,
            COALESCE(SUM(stock), 0) AS units,
            MIN(NULLIF(price, 0)) AS min_price
     FROM products WHERE vendor_id = ' . $vendorId
)->fetch() ?: [];

$subPayments = db()->prepare(
    'SELECT reference, amount, created_at FROM subscription_payments WHERE vendor_id = ? ORDER BY created_at DESC LIMIT 12'
);
$subPayments->execute([$vendorId]);
$subPayments = $subPayments->fetchAll();

$subRevenue = array_sum(array_map(static fn (array $p): float => (float) $p['amount'], $subPayments));

/* 30-day series ----------------------------------------------------------- */
$seriesStmt = db()->prepare(
    "SELECT DATE(COALESCE(paid_at, created_at)) AS d,
            COALESCE(SUM(amount), 0) AS revenue,
            COUNT(*) AS orders
     FROM orders
     WHERE vendor_id = ? AND status = 'PAID' AND COALESCE(paid_at, created_at) >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
     GROUP BY d"
);
$seriesStmt->execute([$vendorId]);
$byDay = [];
foreach ($seriesStmt->fetchAll() as $row) {
    $byDay[(string) $row['d']] = ['revenue' => (float) $row['revenue'], 'orders' => (int) $row['orders']];
}
$chartLabels = $chartRevenue = $chartOrders = [];
for ($i = 29; $i >= 0; $i--) {
    $day = date('Y-m-d', strtotime('-' . $i . ' days'));
    $chartLabels[] = date('j M', strtotime($day));
    $chartRevenue[] = $byDay[$day]['revenue'] ?? 0.0;
    $chartOrders[] = $byDay[$day]['orders'] ?? 0;
}

/* Top products from order snapshots --------------------------------------- */
$itemsStmt = db()->prepare(
    "SELECT items_json FROM orders WHERE vendor_id = ? AND status = 'PAID' AND items_json IS NOT NULL ORDER BY id DESC LIMIT 300"
);
$itemsStmt->execute([$vendorId]);
$productAgg = [];
foreach ($itemsStmt->fetchAll() as $row) {
    $items = json_decode((string) $row['items_json'], true);
    if (!is_array($items)) {
        continue;
    }
    foreach ($items as $item) {
        $name = (string) ($item['name'] ?? 'Unknown item');
        $qty = max(0, (int) ($item['qty'] ?? 0));
        $line = (float) ($item['line_total'] ?? (($item['price'] ?? 0) * $qty));
        if (!isset($productAgg[$name])) {
            $productAgg[$name] = ['name' => $name, 'qty' => 0, 'revenue' => 0.0];
        }
        $productAgg[$name]['qty'] += $qty;
        $productAgg[$name]['revenue'] += $line;
    }
}
usort($productAgg, static fn (array $a, array $b): int => $b['revenue'] <=> $a['revenue']);
$topProducts = array_slice($productAgg, 0, 8);
$maxProductRevenue = $topProducts !== [] ? (float) $topProducts[0]['revenue'] : 0.0;

/* Recent orders ------------------------------------------------------------ */
$recentStmt = db()->prepare(
    'SELECT reference, customer_phone, amount, platform_fee, status, created_at, paid_at
     FROM orders WHERE vendor_id = ? ORDER BY created_at DESC LIMIT 10'
);
$recentStmt->execute([$vendorId]);
$recentOrders = $recentStmt->fetchAll();

/* Derived KPIs ------------------------------------------------------------- */
$revenue = (float) ($stats['revenue'] ?? 0);
$paidOrders = (int) ($stats['paid_orders'] ?? 0);
$aov = $paidOrders > 0 ? $revenue / $paidOrders : 0.0;
$customers = (int) ($stats['customers'] ?? 0);
$repeat = (int) ($stats['repeat_customers'] ?? 0);
$repeatRate = $customers > 0 ? (int) round($repeat / $customers * 100) : 0;
$daysActive = max(1, (int) ceil((time() - strtotime((string) $vendor['created_at'])) / 86400));
$dailyRunRate = $revenue / $daysActive;

$area = 'admin';
$active = 'analytics';
$pageTitle = $vendor['store_name'] . ' — vendor analysis — ' . $platformName;
$pageDescription = 'Revenue, customers, products and subscription analysis for ' . $vendor['store_name'] . '.';
$hideNav = true;
$hideFooter = true;
require __DIR__ . '/../partials/head.php';
require __DIR__ . '/../partials/console-nav.php';
?>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-brand-600 font-display text-lg font-bold text-white"><?= e(initials((string) $vendor['store_name'])) ?></span>
            <div>
                <p class="eyebrow">Vendor analysis</p>
                <h1 class="mt-1 h-section text-2xl sm:text-3xl"><?= e((string) $vendor['store_name']) ?></h1>
                <div class="mt-1.5 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                    <span class="rounded-full px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider <?= $isPremium ? 'bg-brand-50 text-brand-700 ring-1 ring-brand-200' : 'bg-gray-100 text-slate-500' ?>"><?= $isPremium ? 'Premium AI' : 'Free' ?></span>
                    <span class="flex items-center gap-1.5 <?= $entitlement['active'] ? 'text-brand-700' : 'text-red-600' ?>">
                        <span class="h-1.5 w-1.5 rounded-full <?= $entitlement['active'] ? 'bg-brand-500' : 'bg-red-500' ?>"></span>
                        <?= $entitlement['active'] ? 'Active' : 'Expired' ?>
                    </span>
                    <span>·</span>
                    <span><?= e((string) $vendor['owner_email']) ?></span>
                    <span>·</span>
                    <span>Joined <?= e(date('j M Y', strtotime((string) $vendor['created_at']))) ?></span>
                </div>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="<?= e(store_url($vendor)) ?>" target="_blank" class="btn-secondary text-xs"><?= svg_icon('external', 'h-4 w-4') ?> Public store</a>
            <a href="<?= e(app_url('admin/merchants.php')) ?>" class="btn-secondary text-xs"><?= svg_icon('settings', 'h-4 w-4') ?> Manage plan</a>
            <a href="<?= e(app_url('admin/analytics.php')) ?>" class="btn-secondary text-xs"><?= svg_icon('arrow-left', 'h-4 w-4') ?> All vendors</a>
        </div>
    </div>

    <!-- KPI strip -->
    <div class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-3 xl:grid-cols-6">
        <div class="panel p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Paid revenue</p>
            <p class="mt-1.5 font-display text-xl font-bold text-brand-700"><?= e(naira($revenue)) ?></p>
            <p class="mt-0.5 text-[11px] text-slate-500"><?= e(naira((float) ($stats['revenue_30d'] ?? 0))) ?> last 30d</p>
        </div>
        <div class="panel p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Paid orders</p>
            <p class="mt-1.5 font-display text-xl font-bold text-gray-900"><?= $paidOrders ?></p>
            <p class="mt-0.5 text-[11px] text-slate-500"><?= (int) ($stats['pending_orders'] ?? 0) ?> pending checkout(s)</p>
        </div>
        <div class="panel p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Avg order value</p>
            <p class="mt-1.5 font-display text-xl font-bold text-gray-900"><?= e(naira($aov)) ?></p>
            <p class="mt-0.5 text-[11px] text-slate-500"><?= e(naira($dailyRunRate)) ?>/day over <?= number_format($daysActive) ?> days</p>
        </div>
        <div class="panel p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Commission</p>
            <p class="mt-1.5 font-display text-xl font-bold text-gray-900"><?= e(naira((float) ($stats['fees'] ?? 0))) ?></p>
            <p class="mt-0.5 text-[11px] text-slate-500">contributed to the platform</p>
        </div>
        <div class="panel p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Customers</p>
            <p class="mt-1.5 font-display text-xl font-bold text-gray-900"><?= $customers ?></p>
            <p class="mt-0.5 text-[11px] text-slate-500"><?= $repeat ?> repeat · <?= $repeatRate ?>% repeat rate</p>
        </div>
        <div class="panel p-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Catalogue</p>
            <p class="mt-1.5 font-display text-xl font-bold text-gray-900"><?= (int) ($catalogue['products'] ?? 0) ?></p>
            <p class="mt-0.5 text-[11px] text-slate-500"><?= (int) ($catalogue['in_stock'] ?? 0) ?> in stock · <?= (int) ($catalogue['units'] ?? 0) ?> units</p>
        </div>
    </div>

    <!-- Trend -->
    <div class="panel mt-6 p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-display text-base font-bold text-gray-900">Sales trend</h2>
                <p class="mt-0.5 text-xs text-slate-500">Paid orders per day, last 30 days</p>
            </div>
            <div class="flex items-center gap-4 text-[11px] font-medium text-slate-500">
                <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-brand-500"></span> Revenue (₦)</span>
                <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-blue-500"></span> Orders</span>
            </div>
        </div>
        <div class="mt-4 h-72">
            <canvas id="vendorTrend" aria-label="Daily sales trend" role="img"></canvas>
        </div>
    </div>

    <div class="mt-6 grid items-start gap-6 xl:grid-cols-[1fr_360px]">
        <!-- Top products -->
        <section class="panel overflow-hidden">
            <div class="border-b border-gray-100 px-5 py-4">
                <h2 class="font-display text-base font-bold text-gray-900">Best sellers</h2>
                <p class="text-xs text-slate-500">Aggregated from paid order snapshots</p>
            </div>
            <?php if ($topProducts === []): ?>
                <div class="px-5 py-12 text-center">
                    <p class="text-sm font-semibold text-gray-900">No paid orders yet</p>
                    <p class="mt-1 text-xs text-slate-500">Product performance appears after the first WhatsApp checkout settles.</p>
                </div>
            <?php else: ?>
                <ul class="divide-y divide-gray-100">
                    <?php foreach ($topProducts as $i => $p): ?>
                        <li class="flex items-center gap-3 px-5 py-3">
                            <span class="w-5 text-center text-[11px] font-bold text-slate-400"><?= $i + 1 ?></span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-3">
                                    <p class="truncate text-xs font-semibold text-gray-900"><?= e($p['name']) ?></p>
                                    <p class="whitespace-nowrap text-xs font-bold text-gray-900"><?= e(naira((float) $p['revenue'])) ?></p>
                                </div>
                                <div class="mt-1.5 flex items-center gap-3">
                                    <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-gray-100">
                                        <div class="h-full rounded-full bg-brand-500" style="width: <?= $maxProductRevenue > 0 ? max(2, (int) round((float) $p['revenue'] / $maxProductRevenue * 100)) : 0 ?>%"></div>
                                    </div>
                                    <span class="whitespace-nowrap text-[10px] text-slate-500"><?= (int) $p['qty'] ?> sold</span>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <aside class="space-y-4">
            <!-- Subscription -->
            <div class="panel p-5">
                <div class="flex items-center justify-between">
                    <h3 class="text-xs font-bold uppercase tracking-[0.12em] text-gray-900">Subscription</h3>
                    <span class="text-[10px] font-bold <?= $entitlement['active'] ? 'text-brand-700' : 'text-red-600' ?>"><?= $entitlement['active'] ? 'Live' : 'Paused' ?></span>
                </div>
                <dl class="mt-4 space-y-2.5 text-xs">
                    <div class="flex justify-between"><dt class="text-slate-500">Plan</dt><dd class="font-semibold text-gray-900"><?= $isPremium ? 'Premium AI' : 'Free' ?></dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Expires</dt><dd class="font-semibold text-gray-900"><?= !empty($vendor['subscription_expires_at']) ? e(date('j M Y', strtotime((string) $vendor['subscription_expires_at']))) : '—' ?></dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Paid to platform</dt><dd class="font-semibold text-gray-900"><?= e(naira($subRevenue)) ?></dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">WhatsApp</dt><dd class="font-semibold <?= trim((string) $vendor['whatsapp_display_phone']) !== '' ? 'text-gray-900' : 'text-amber-600' ?>"><?= trim((string) $vendor['whatsapp_display_phone']) !== '' ? e((string) $vendor['whatsapp_display_phone']) : 'Not connected' ?></dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Paystack subaccount</dt><dd class="font-semibold <?= trim((string) $vendor['paystack_subaccount_code']) !== '' ? 'text-gray-900' : 'text-amber-600' ?>"><?= trim((string) $vendor['paystack_subaccount_code']) !== '' ? e((string) $vendor['paystack_subaccount_code']) : 'Not connected' ?></dd></div>
                </dl>
                <?php if ($subPayments !== []): ?>
                    <div class="mt-4 border-t border-gray-100 pt-3">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Recent charges</p>
                        <ul class="mt-2 space-y-1.5">
                            <?php foreach (array_slice($subPayments, 0, 5) as $payment): ?>
                                <li class="flex items-center justify-between text-[11px]">
                                    <span class="font-mono text-slate-500"><?= e((string) $payment['reference']) ?></span>
                                    <span class="font-semibold text-gray-900"><?= e(naira((float) $payment['amount'])) ?> · <?= e(date('j M', strtotime((string) $payment['created_at']))) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Recent orders -->
            <div class="panel p-5">
                <h3 class="text-xs font-bold uppercase tracking-[0.12em] text-gray-900">Recent orders</h3>
                <?php if ($recentOrders === []): ?>
                    <p class="mt-3 text-xs text-slate-500">No orders yet.</p>
                <?php else: ?>
                    <ul class="mt-4 space-y-3">
                        <?php foreach ($recentOrders as $order): ?>
                            <li class="flex items-center justify-between gap-3 text-[11px]">
                                <div class="min-w-0">
                                    <p class="truncate font-mono text-slate-600"><?= e((string) $order['reference']) ?></p>
                                    <p class="mt-0.5 text-slate-400">+<?= e((string) $order['customer_phone']) ?> · <?= e(date('j M, H:i', strtotime((string) $order['created_at']))) ?></p>
                                </div>
                                <div class="text-right">
                                    <p class="font-bold text-gray-900"><?= e(naira((float) $order['amount'])) ?></p>
                                    <span class="mt-0.5 inline-block rounded-full px-1.5 py-px text-[9px] font-bold uppercase <?= match ($order['status']) {
                                        'PAID'    => 'bg-brand-50 text-brand-700',
                                        'PENDING' => 'bg-amber-50 text-amber-700',
                                        default   => 'bg-red-50 text-red-700',
                                    } ?>"><?= e((string) $order['status']) ?></span>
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
            var el = document.getElementById('vendorTrend');
            if (!el) { return; }
            new Chart(el, {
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
        })();
    </script>
</main>
</div>
<?php require __DIR__ . '/../partials/footer.php'; ?>
