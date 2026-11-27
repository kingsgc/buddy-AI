<?php
declare(strict_types=1);

require __DIR__ . '/../app/config.php';

$vendor = require_vendor();
$vendor = current_vendor(true) ?? $vendor;
$platformName = setting('platform_name', 'Buddy');
$vendorId = (int) $vendor['id'];

/* ---------------------------------------------------------------------------
 |  Actions: Update fulfillment status
 | ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'update_fulfillment') {
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $newStatus = strtoupper(trim((string) ($_POST['fulfillment_status'] ?? '')));
        $validStatuses = ['UNFULFILLED', 'PROCESSING', 'SHIPPED', 'DELIVERED'];

        if (!in_array($newStatus, $validStatuses, true)) {
            flash('error', 'Invalid fulfillment status.');
        } else {
            $stmt = db()->prepare(
                'UPDATE orders SET fulfillment_status = ? WHERE id = ? AND vendor_id = ?'
            );
            $stmt->execute([$newStatus, $orderId, $vendorId]);

            if ($stmt->rowCount() > 0) {
                flash('success', 'Order status updated to ' . ucfirst(strtolower($newStatus)) . '.');
            } else {
                flash('error', 'Order not found or status already set.');
            }
        }
        redirect(app_url('user/orders.php'));
    }

    redirect(app_url('user/orders.php'));
}

/* ---------------------------------------------------------------------------
 |  Data: Query orders with filters & pagination
 | ------------------------------------------------------------------------- */
$search = trim((string) ($_GET['q'] ?? ''));
$filterStatus = strtoupper(trim((string) ($_GET['status'] ?? 'ALL')));
$filterFulfillment = strtoupper(trim((string) ($_GET['fulfillment'] ?? 'ALL')));

$where = ['vendor_id = ?'];
$params = [$vendorId];

if ($search !== '') {
    $where[] = '(reference LIKE ? OR customer_phone LIKE ? OR customer_name LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like);
}

if ($filterStatus !== 'ALL' && in_array($filterStatus, ['PAID', 'PENDING', 'CANCELLED'], true)) {
    $where[] = 'status = ?';
    $params[] = $filterStatus;
}

if ($filterFulfillment !== 'ALL' && in_array($filterFulfillment, ['UNFULFILLED', 'PROCESSING', 'SHIPPED', 'DELIVERED'], true)) {
    $where[] = 'fulfillment_status = ?';
    $params[] = $filterFulfillment;
}

$whereSql = implode(' AND ', $where);

// Aggregates for metric cards
$aggStmt = db()->prepare(
    "SELECT
        COUNT(*) AS total_orders,
        COALESCE(SUM(status = 'PAID'), 0) AS paid_orders,
        COALESCE(SUM(CASE WHEN status = 'PAID' THEN (amount - platform_fee) END), 0) AS net_payout,
        COALESCE(SUM(CASE WHEN status = 'PAID' AND fulfillment_status = 'UNFULFILLED' THEN 1 END), 0) AS unfulfilled_orders,
        COALESCE(SUM(CASE WHEN status = 'PAID' AND fulfillment_status = 'DELIVERED' THEN 1 END), 0) AS delivered_orders
     FROM orders
     WHERE vendor_id = ?"
);
$aggStmt->execute([$vendorId]);
$metrics = $aggStmt->fetch() ?: [
    'total_orders' => 0,
    'paid_orders' => 0,
    'net_payout' => 0,
    'unfulfilled_orders' => 0,
    'delivered_orders' => 0,
];

// Query orders
$ordersSql = "SELECT * FROM orders WHERE $whereSql ORDER BY created_at DESC LIMIT 100";
$ordersStmt = db()->prepare($ordersSql);
$ordersStmt->execute($params);
$orders = $ordersStmt->fetchAll();

$area = 'user';
$active = 'orders';
$pageTitle = 'Orders — ' . $vendor['store_name'];
$hideNav = true;
$hideFooter = true;
require __DIR__ . '/../partials/head.php';
require __DIR__ . '/../partials/console-nav.php';
?>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="eyebrow">Sales &amp; Fulfillment</p>
            <h1 class="mt-1.5 h-section text-2xl sm:text-3xl">Customer Orders</h1>
            <p class="mt-1.5 text-sm text-slate-500">Track paid WhatsApp sales, package items, and update shipping status.</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="<?= e(app_url('user/products.php')) ?>" class="btn-secondary text-xs">
                <?= svg_icon('box', 'h-4 w-4') ?> Products
            </a>
            <a href="<?= e(store_url($vendor)) ?>" target="_blank" class="btn-primary text-xs">
                <?= svg_icon('external', 'h-4 w-4') ?> View Store
            </a>
        </div>
    </div>

    <!-- Metrics strip -->
    <div class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="panel p-4">
            <div class="flex items-center justify-between">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Net Merchant Payout</p>
                <span class="text-brand-600"><?= svg_icon('wallet', 'h-4 w-4') ?></span>
            </div>
            <p class="mt-2 font-display text-xl font-bold text-brand-700"><?= e(naira((float) $metrics['net_payout'])) ?></p>
            <p class="mt-0.5 text-[11px] text-slate-500">From <?= (int) $metrics['paid_orders'] ?> settled orders</p>
        </div>
        <div class="panel p-4">
            <div class="flex items-center justify-between">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Needs Delivery</p>
                <span class="text-amber-600"><?= svg_icon('package', 'h-4 w-4') ?></span>
            </div>
            <p class="mt-2 font-display text-xl font-bold text-amber-600"><?= (int) $metrics['unfulfilled_orders'] ?></p>
            <p class="mt-0.5 text-[11px] text-slate-500">Paid orders awaiting fulfillment</p>
        </div>
        <div class="panel p-4">
            <div class="flex items-center justify-between">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Delivered</p>
                <span class="text-brand-600"><?= svg_icon('truck', 'h-4 w-4') ?></span>
            </div>
            <p class="mt-2 font-display text-xl font-bold text-gray-900"><?= (int) $metrics['delivered_orders'] ?></p>
            <p class="mt-0.5 text-[11px] text-slate-500">Fulfilled &amp; completed</p>
        </div>
        <div class="panel p-4">
            <div class="flex items-center justify-between">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Total Orders</p>
                <span class="text-slate-400"><?= svg_icon('cart', 'h-4 w-4') ?></span>
            </div>
            <p class="mt-2 font-display text-xl font-bold text-gray-900"><?= (int) $metrics['total_orders'] ?></p>
            <p class="mt-0.5 text-[11px] text-slate-500">All-time WhatsApp sessions</p>
        </div>
    </div>

    <!-- Filters & Search -->
    <div class="panel mt-6 p-4">
        <form method="get" action="<?= e(app_url('user/orders.php')) ?>" class="flex flex-wrap items-center gap-3">
            <div class="relative min-w-[200px] flex-1">
                <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400">
                    <?= svg_icon('search', 'h-4 w-4') ?>
                </span>
                <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search by reference or phone…"
                       class="field !py-2 !pl-9 text-xs">
            </div>

            <div class="flex items-center gap-2">
                <select name="status" class="field !w-auto !py-2 text-xs">
                    <option value="ALL" <?= $filterStatus === 'ALL' ? 'selected' : '' ?>>All Payments</option>
                    <option value="PAID" <?= $filterStatus === 'PAID' ? 'selected' : '' ?>>Paid</option>
                    <option value="PENDING" <?= $filterStatus === 'PENDING' ? 'selected' : '' ?>>Pending</option>
                    <option value="CANCELLED" <?= $filterStatus === 'CANCELLED' ? 'selected' : '' ?>>Cancelled</option>
                </select>

                <select name="fulfillment" class="field !w-auto !py-2 text-xs">
                    <option value="ALL" <?= $filterFulfillment === 'ALL' ? 'selected' : '' ?>>All Fulfillment</option>
                    <option value="UNFULFILLED" <?= $filterFulfillment === 'UNFULFILLED' ? 'selected' : '' ?>>Unfulfilled</option>
                    <option value="PROCESSING" <?= $filterFulfillment === 'PROCESSING' ? 'selected' : '' ?>>Processing</option>
                    <option value="SHIPPED" <?= $filterFulfillment === 'SHIPPED' ? 'selected' : '' ?>>Shipped</option>
                    <option value="DELIVERED" <?= $filterFulfillment === 'DELIVERED' ? 'selected' : '' ?>>Delivered</option>
                </select>

                <button type="submit" class="btn-secondary !py-2 text-xs">Filter</button>

                <?php if ($search !== '' || $filterStatus !== 'ALL' || $filterFulfillment !== 'ALL'): ?>
                    <a href="<?= e(app_url('user/orders.php')) ?>" class="btn-ghost !py-2 text-xs text-red-600">Clear</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Orders List -->
    <div class="panel mt-6 overflow-hidden">
        <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4">
            <div>
                <h2 class="font-display text-base font-bold text-gray-900">Order History</h2>
                <p class="text-xs text-slate-500"><?= count($orders) ?> order<?= count($orders) === 1 ? '' : 's' ?> listed</p>
            </div>
        </div>

        <?php if ($orders === []): ?>
            <div class="px-5 py-16 text-center">
                <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-gray-100 text-slate-400">
                    <?= svg_icon('cart', 'h-6 w-6') ?>
                </span>
                <p class="mt-3 font-display text-base font-bold text-gray-900">No orders found</p>
                <p class="mx-auto mt-1 max-w-sm text-xs leading-relaxed text-slate-500">
                    When customers purchase through your WhatsApp AI rep, their orders and delivery details appear here.
                </p>
            </div>
        <?php else: ?>
            <div class="divide-y divide-gray-100">
                <?php foreach ($orders as $order): ?>
                    <?php
                    $items = json_decode((string) ($order['items_json'] ?? '[]'), true) ?: [];
                    $isPaid = $order['status'] === 'PAID';
                    $customerDigits = preg_replace('/\D+/', '', (string) $order['customer_phone']);
                    $waCustomerLink = wa_link($customerDigits, 'Hello! Regarding your order #' . $order['reference'] . ' from ' . $vendor['store_name'] . '...');
                    $fulfillment = (string) ($order['fulfillment_status'] ?? 'UNFULFILLED');
                    ?>
                    <article class="p-5 transition hover:bg-gray-50/70">
                        <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                            <!-- Left: Order reference & items -->
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2.5">
                                    <span class="font-mono text-xs font-bold text-gray-900"><?= e((string) $order['reference']) ?></span>
                                    <span class="rounded-full border px-2 py-0.5 text-[10px] font-bold <?= $isPaid ? 'border-brand-200 bg-brand-50 text-brand-700' : ($order['status'] === 'PENDING' ? 'border-amber-200 bg-amber-50 text-amber-700' : 'border-red-200 bg-red-50 text-red-700') ?>">
                                        <?= e((string) $order['status']) ?>
                                    </span>
                                    <?= fulfillment_badge($fulfillment) ?>
                                    <?php $discountPercent = (float) ($order['discount_percent'] ?? 0); ?>
                                    <?php if ($discountPercent > 0): ?>
                                        <span class="rounded-full border border-purple-200 bg-purple-50 px-2 py-0.5 text-[10px] font-bold text-purple-700">
                                            🏷️ <?= e(round($discountPercent, 1)) ?>% AI Deal
                                        </span>
                                    <?php endif; ?>
                                    <span class="text-xs text-slate-400">·</span>
                                    <span class="text-xs text-slate-500"><?= e(date('j M Y, H:i', strtotime((string) $order['created_at']))) ?></span>
                                </div>

                                <!-- Customer Info -->
                                <div class="mt-2.5 flex flex-wrap items-center gap-3 text-xs text-slate-600">
                                    <span class="font-medium text-gray-900">Customer:</span>
                                    <span>+<?= e((string) $order['customer_phone']) ?></span>
                                    <?php if ($waCustomerLink !== null): ?>
                                        <a href="<?= e($waCustomerLink) ?>" target="_blank" rel="noopener noreferrer"
                                           class="inline-flex items-center gap-1 font-semibold text-brand-700 hover:text-brand-800">
                                            <?= svg_icon('whatsapp', 'h-3.5 w-3.5') ?> Chat on WhatsApp
                                        </a>
                                    <?php endif; ?>
                                </div>

                                <!-- Ordered Items List -->
                                <div class="mt-3 rounded-xl border border-gray-100 bg-gray-50 p-3">
                                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Order Items (<?= count($items) ?>)</p>
                                    <ul class="mt-1.5 space-y-1.5 text-xs text-slate-700">
                                        <?php if ($items === []): ?>
                                            <li class="text-slate-400 italic">No item snapshot available</li>
                                        <?php else: ?>
                                            <?php foreach ($items as $item): ?>
                                                <li class="flex items-center justify-between">
                                                    <span class="truncate font-medium text-gray-900">
                                                        <?= (int) ($item['qty'] ?? 1) ?> × <?= e((string) ($item['name'] ?? 'Item')) ?>
                                                    </span>
                                                    <span class="ml-2 font-mono text-slate-600">
                                                        <?= e(naira((float) ($item['line_total'] ?? (($item['price'] ?? 0) * ($item['qty'] ?? 1))))) ?>
                                                    </span>
                                                </li>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </ul>
                                </div>
                            </div>

                            <!-- Right: Amount Breakdown & Status Controls -->
                            <div class="flex flex-col items-start gap-3 lg:w-72 lg:items-end">
                                <div class="text-left lg:text-right">
                                    <p class="text-xs text-slate-500">Total Customer Paid</p>
                                    <p class="font-display text-xl font-bold text-gray-900"><?= e(naira((float) $order['amount'])) ?></p>
                                    <?php if ($discountPercent > 0): ?>
                                        <p class="text-[10px] font-semibold text-purple-700">Negotiated &amp; closed by AI Agent</p>
                                    <?php endif; ?>
                                    <p class="text-[11px] text-slate-400">
                                        Fee: <?= e(naira((float) $order['platform_fee'])) ?> · Net Payout: <span class="font-semibold text-brand-700"><?= e(naira((float) $order['amount'] - (float) $order['platform_fee'])) ?></span>
                                    </p>
                                </div>

                                <!-- Fulfillment status update form -->
                                <?php if ($isPaid): ?>
                                    <form method="post" class="flex w-full items-center gap-1.5 lg:justify-end">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="update_fulfillment">
                                        <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">

                                        <select name="fulfillment_status" class="field !w-auto !py-1.5 !text-xs font-semibold">
                                            <option value="UNFULFILLED" <?= $fulfillment === 'UNFULFILLED' ? 'selected' : '' ?>>Unfulfilled</option>
                                            <option value="PROCESSING" <?= $fulfillment === 'PROCESSING' ? 'selected' : '' ?>>Processing</option>
                                            <option value="SHIPPED" <?= $fulfillment === 'SHIPPED' ? 'selected' : '' ?>>Shipped</option>
                                            <option value="DELIVERED" <?= $fulfillment === 'DELIVERED' ? 'selected' : '' ?>>Delivered</option>
                                        </select>

                                        <button type="submit" class="btn-primary !px-3 !py-1.5 text-xs">
                                            Update
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</main>
</div>
<?php require __DIR__ . '/../partials/footer.php'; ?>
