<?php
declare(strict_types=1);

require __DIR__ . '/../app/config.php';

$platformName = setting('platform_name', 'Buddy');

/* ---------------------------------------------------------------------------
 |  Actions: Update fulfillment status (admin can update any order)
 ------------------------------------------------------------------------- */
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
                'UPDATE orders SET fulfillment_status = ? WHERE id = ?'
            );
            $stmt->execute([$newStatus, $orderId]);

            if ($stmt->rowCount() > 0) {
                flash('success', 'Order status updated to ' . ucfirst(strtolower($newStatus)) . '.');
            } else {
                flash('error', 'Order not found or status already set.');
            }
        }
        redirect(app_url('admin/orders.php'));
    }

    redirect(app_url('admin/orders.php'));
}

/* ---------------------------------------------------------------------------
 |  Data: Query orders with filters & pagination (admin view across all vendors)
 ------------------------------------------------------------------------- */
$search = trim((string) ($_GET['q'] ?? ''));
$filterStatus = strtoupper(trim((string) ($_GET['status'] ?? 'ALL')));
$filterFulfillment = strtoupper(trim((string) ($_GET['fulfillment'] ?? 'ALL')));

$where = [];
$params = [];

if ($search !== '') {
    $where[] = '(reference LIKE ? OR customer_phone LIKE ? OR customer_name LIKE ?)';
    $like = '%' . $search . '%';
    $params = array_merge($params, [$like, $like, $like]);
}

if ($filterStatus !== 'ALL' && in_array($filterStatus, ['PAID', 'PENDING', 'CANCELLED'], true)) {
    $where[] = 'status = ?';
    $params[] = $filterStatus;
}

if ($filterFulfillment !== 'ALL' && in_array($filterFulfillment, ['UNFULFILLED', 'PROCESSING', 'SHIPPED', 'DELIVERED'], true)) {
    $where[] = 'fulfillment_status = ?';
    $params[] = $filterFulfillment;
}

$whereSql = $where ? implode(' AND ', $where) : '1';

// Aggregates for metric cards (admin-wide)
$aggStmt = db()->prepare(
    "SELECT
        COUNT(*) AS total_orders,
        COALESCE(SUM(status = 'PAID'), 0) AS paid_orders,
        COALESCE(SUM(CASE WHEN status = 'PAID' THEN (amount - platform_fee) END), 0) AS net_payout,
        COALESCE(SUM(CASE WHEN status = 'PAID' AND fulfillment_status = 'UNFULFILLED' THEN 1 END), 0) AS unfulfilled_orders,
        COALESCE(SUM(CASE WHEN status = 'PAID' AND fulfillment_status = 'DELIVERED' THEN 1 END), 0) AS delivered_orders
    FROM orders
    WHERE $whereSql"
);
$aggStmt->execute($params);
$metrics = $aggStmt->fetch() ?: [
    'total_orders' => 0,
    'paid_orders' => 0,
    'net_payout' => 0,
    'unfulfilled_orders' => 0,
    'delivered_orders' => 0,
];

// Query orders (admin)
$ordersSql = "SELECT * FROM orders WHERE $whereSql ORDER BY created_at DESC LIMIT 100";
$ordersStmt = db()->prepare($ordersSql);
$ordersStmt->execute($params);
$orders = $ordersStmt->fetchAll();

$area = 'admin';
$active = 'orders';
$pageTitle = 'All Orders — ' . $platformName;
$hideNav = true;
$hideFooter = true;
require __DIR__ . '/../partials/head.php';
require __DIR__ . '/../partials/console-nav.php';
?>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="eyebrow">Platform Orders</p>
            <h1 class="mt-1.5 h-section text-2xl sm:text-3xl">All Customer Orders</h1>
            <p class="mt-1.5 text-sm text-slate-500">Overview of every order across all merchants.</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="<?= e(app_url('admin/dashboard.php')) ?>" class="btn-secondary text-xs">Dashboard</a>
        </div>
    </div>

    <!-- Metrics strip -->
    <div class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="panel p-4">
            <div class="flex items-center justify-between">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Net Platform Payout</p>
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
            <p class="mt-0.5 text-[11px] text-slate-500">Fulfilled & completed</p>
        </div>
        <div class="panel p-4">
            <div class="flex items-center justify-between">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Total Orders</p>
                <span class="text-slate-400"><?= svg_icon('cart', 'h-4 w-4') ?></span>
            </div>
            <p class="mt-2 font-display text-xl font-bold text-gray-900"><?= (int) $metrics['total_orders'] ?></p>
            <p class="mt-0.5 text-[11px] text-slate-500">All‑time WhatsApp sessions</p>
        </div>
    </div>

    <!-- Filters & Search -->
    <div class="panel mt-6 p-4">
        <form method="get" action="<?= e(app_url('admin/orders.php')) ?>" class="flex flex-wrap items-center gap-3">
            <div class="relative min-w-[200px] flex-1">
                <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"><?= svg_icon('search', 'h-4 w-4') ?></span>
                <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search by reference, phone, name…"
                       class="field !py-2 !pl-9 text-xs" />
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
                    <a href="<?= e(app_url('admin/orders.php')) ?>" class="btn-ghost !py-2 text-xs text-red-600">Clear</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Orders List -->
    <div class="panel mt-6 overflow-hidden">
        <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4">
            <div>
                <h2 class="font-display text-base font-bold text-gray-900">All Orders</h2>
                <p class="text-xs text-slate-500"><?= count($orders) ?> order<?= count($orders) === 1 ? '' : 's' ?> listed</p>
            </div>
        </div>
        <?php foreach ($orders as $order): ?>
            <article class="panel flex flex-col p-4 border-b border-gray-100">
                <div class="flex justify-between items-start">
                    <div>
                        <p class="font-display font-bold">#<?= e($order['reference']) ?></p>
                        <p class="text-xs text-slate-500">Customer: <?= e($order['customer_name'] ?? 'N/A') ?> (<?= e($order['customer_phone']) ?>)</p>
                        <p class="text-xs text-slate-500">Created: <?= e(date('Y-m-d H:i', strtotime($order['created_at']))) ?></p>
                    </div>
                    <div class="text-right">
                        <p class="font-display font-bold text-lg"><?= e(naira((float) $order['amount'])) ?></p>
                        <p class="text-xs <?= $order['status'] === 'PAID' ? 'text-green-600' : 'text-amber-600' ?>"><?= e($order['status']) ?></p>
                        <?php if ((float) ($order['discount_percent'] ?? 0) > 0): ?>
                            <span class="inline-block text-[10px] font-bold text-purple-700">🏷️ <?= e(round((float) $order['discount_percent'], 1)) ?>% AI Deal</span>
                        <?php endif; ?>
                        <p class="text-xs"><?= e($order['fulfillment_status']) ?></p>
                    </div>
                </div>
                <form method="post" action="<?= e(app_url('admin/orders.php')) ?>" class="mt-2 flex items-center gap-2">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_fulfillment" />
                    <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>" />
                    <select name="fulfillment_status" class="field !w-auto !py-1 text-xs">
                        <option value="UNFULFILLED" <?= $order['fulfillment_status'] === 'UNFULFILLED' ? 'selected' : '' ?>>Unfulfilled</option>
                        <option value="PROCESSING" <?= $order['fulfillment_status'] === 'PROCESSING' ? 'selected' : '' ?>>Processing</option>
                        <option value="SHIPPED" <?= $order['fulfillment_status'] === 'SHIPPED' ? 'selected' : '' ?>>Shipped</option>
                        <option value="DELIVERED" <?= $order['fulfillment_status'] === 'DELIVERED' ? 'selected' : '' ?>>Delivered</option>
                    </select>
                    <button type="submit" class="btn-primary !py-1 text-xs">Update</button>
                </form>
            </article>
        <?php endforeach; ?>
    </div>
</main>
</div>
<?php
require __DIR__ . '/../partials/footer.php';
?>