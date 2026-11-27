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

    if (in_array($action, ['grant_premium', 'expire_vendor', 'set_free', 'delete_vendor'], true)) {
        $vendorId = (int) ($_POST['vendor_id'] ?? 0);
        if ($vendorId > 0) {
            if ($action === 'grant_premium') {
                db()->prepare(
                    "UPDATE vendors
                     SET plan_tier = 'PREMIUM_AI', subscription_status = 'ACTIVE',
                         subscription_expires_at = DATE_ADD(
                             GREATEST(COALESCE(subscription_expires_at, NOW()), NOW()),
                             INTERVAL 30 DAY
                         )
                     WHERE id = ?"
                )->execute([$vendorId]);
                flash('success', 'Premium AI granted for 30 days.');
            } elseif ($action === 'expire_vendor') {
                db()->prepare("UPDATE vendors SET subscription_status = 'EXPIRED' WHERE id = ?")->execute([$vendorId]);
                flash('success', 'Store subscription marked expired.');
            } elseif ($action === 'set_free') {
                db()->prepare(
                    "UPDATE vendors SET plan_tier = 'FREE', subscription_status = 'ACTIVE', subscription_expires_at = NULL WHERE id = ?"
                )->execute([$vendorId]);
                flash('success', 'Store moved to the free plan.');
            } elseif ($action === 'delete_vendor') {
                db()->prepare('DELETE FROM vendors WHERE id = ?')->execute([$vendorId]);
                flash('success', 'Merchant account deleted with all products and orders.');
            }

            log_event('admin', 'Merchant action', [
                'admin_id'  => (int) $admin['id'],
                'action'    => $action,
                'vendor_id' => $vendorId,
            ]);
        }
        redirect(app_url('admin/merchants.php'));
    }

    redirect(app_url('admin/index.php'));
}

/* ---------------------------------------------------------------------------
 |  Data
 ------------------------------------------------------------------------- */
$merchantSearch = trim((string) ($_GET['q'] ?? ''));
$sql = 'SELECT v.*,
            (SELECT COUNT(*) FROM products p WHERE p.vendor_id = v.id) AS product_count,
            (SELECT COALESCE(SUM(o.amount), 0) FROM orders o WHERE o.vendor_id = v.id AND o.status = \'PAID\') AS revenue,
            (SELECT COUNT(*) FROM orders o WHERE o.vendor_id = v.id AND o.status = \'PAID\') AS paid_orders
        FROM vendors v';
$params = [];
if ($merchantSearch !== '') {
    $sql .= ' WHERE v.store_name LIKE ? OR v.owner_email LIKE ?';
    $params = ['%' . $merchantSearch . '%', '%' . $merchantSearch . '%'];
}
$sql .= ' ORDER BY v.created_at DESC LIMIT 200';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$merchants = $stmt->fetchAll();

$area = 'admin';
$active = 'merchants';
$pageTitle = 'Merchants — ' . $platformName;
$hideNav = true;
$hideFooter = true;
require __DIR__ . '/../partials/head.php';
require __DIR__ . '/../partials/console-nav.php';
?>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="eyebrow">Control room</p>
            <h1 class="mt-1.5 h-section text-2xl sm:text-3xl">Merchant directory</h1>
            <p class="mt-1.5 text-sm text-slate-500"><?= count($merchants) ?> store<?= count($merchants) === 1 ? '' : 's' ?> · accounts, plans and revenue</p>
        </div>
        <form method="get" action="<?= e(app_url('admin/merchants.php')) ?>" class="flex items-center gap-2">
            <div class="relative">
                <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"><?= svg_icon('search', 'h-4 w-4') ?></span>
                <input type="search" name="q" value="<?= e($merchantSearch) ?>" placeholder="Search store or email…"
                       class="field !py-2 !pl-9 !text-xs sm:w-64">
            </div>
            <button type="submit" class="btn-secondary !py-2 text-xs">Search</button>
        </form>
    </div>

    <div class="panel mt-6 overflow-hidden">
        <?php if ($merchants === []): ?>
            <div class="px-5 py-16 text-center">
                <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-xl bg-gray-100 text-slate-400"><?= svg_icon('users', 'h-5 w-5') ?></span>
                <p class="mt-3 text-sm font-semibold text-gray-900">No merchants found</p>
                <p class="mt-1 text-xs text-slate-500">Store sign-ups will appear here.</p>
                <?php if ($merchantSearch !== ''): ?>
                    <a href="<?= e(app_url('admin/merchants.php')) ?>" class="btn-secondary mt-5 text-xs">Clear search</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-[10px] uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3 font-semibold">Store</th>
                            <th class="px-4 py-3 font-semibold">Plan</th>
                            <th class="px-4 py-3 font-semibold">Status</th>
                            <th class="px-4 py-3 font-semibold">Products</th>
                            <th class="px-4 py-3 font-semibold">Paid revenue</th>
                            <th class="px-4 py-3 font-semibold">Joined</th>
                            <th class="px-4 py-3 text-right font-semibold">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($merchants as $merchant): ?>
                            <?php
                            $merchantEntitlement = vendor_entitlement($merchant);
                            $isPremium = $merchant['plan_tier'] === 'PREMIUM_AI';
                            ?>
                            <tr class="table-row align-top">
                                <td class="px-5 py-4">
                                    <div class="flex items-center gap-3">
                                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-[11px] font-bold text-brand-700"><?= e(initials((string) $merchant['store_name'])) ?></span>
                                        <div class="min-w-0">
                                            <a href="<?= e(store_url($merchant)) ?>" target="_blank" class="block max-w-[190px] truncate font-semibold text-gray-900 hover:text-brand-700"><?= e((string) $merchant['store_name']) ?></a>
                                            <p class="max-w-[190px] truncate text-[11px] text-slate-500"><?= e((string) $merchant['owner_email']) ?></p>
                                            <a href="<?= e(app_url('admin/vendor.php?id=' . (int) $merchant['id'])) ?>" class="mt-1 inline-flex items-center gap-1 text-[10px] font-semibold text-brand-600 hover:text-brand-700">
                                                <?= svg_icon('chart', 'h-3 w-3') ?> Analyze
                                            </a>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-4">
                                    <span class="rounded-full px-2 py-1 text-[10px] font-bold uppercase tracking-wider <?= $isPremium ? 'bg-brand-50 text-brand-700 ring-1 ring-brand-200' : 'bg-gray-100 text-slate-500' ?>">
                                        <?= $isPremium ? 'Premium AI' : 'Free' ?>
                                    </span>
                                </td>
                                <td class="px-4 py-4">
                                    <span class="flex items-center gap-1.5 text-[11px] font-medium <?= $merchantEntitlement['active'] ? 'text-brand-700' : 'text-red-600' ?>">
                                        <span class="h-1.5 w-1.5 rounded-full <?= $merchantEntitlement['active'] ? 'bg-brand-500' : 'bg-red-500' ?>"></span>
                                        <?= $merchantEntitlement['active'] ? 'Active' : 'Expired' ?>
                                    </span>
                                    <?php if ($isPremium && !empty($merchant['subscription_expires_at'])): ?>
                                        <p class="mt-1 text-[10px] text-slate-400"><?= e(date('j M Y', strtotime((string) $merchant['subscription_expires_at']))) ?></p>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-4 text-xs text-slate-600"><?= (int) $merchant['product_count'] ?></td>
                                <td class="whitespace-nowrap px-4 py-4">
                                    <p class="text-xs font-semibold text-gray-900"><?= e(naira((float) $merchant['revenue'])) ?></p>
                                    <p class="text-[10px] text-slate-500"><?= (int) $merchant['paid_orders'] ?> paid</p>
                                </td>
                                <td class="whitespace-nowrap px-4 py-4 text-[11px] text-slate-500"><?= e(date('j M Y', strtotime((string) $merchant['created_at']))) ?></td>
                                <td class="px-4 py-4">
                                    <div class="flex flex-wrap justify-end gap-1.5">
                                        <?php if (!$isPremium || !$merchantEntitlement['active']): ?>
                                            <form method="post">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="grant_premium">
                                                <input type="hidden" name="vendor_id" value="<?= (int) $merchant['id'] ?>">
                                                <button type="submit" class="rounded-lg border border-brand-200 bg-brand-50 px-2.5 py-1.5 text-[10px] font-bold text-brand-700 transition hover:bg-brand-600 hover:text-white">Grant Premium</button>
                                            </form>
                                        <?php else: ?>
                                            <form method="post">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="expire_vendor">
                                                <input type="hidden" name="vendor_id" value="<?= (int) $merchant['id'] ?>">
                                                <button type="submit" class="rounded-lg border border-gray-200 px-2.5 py-1.5 text-[10px] font-medium text-slate-600 transition hover:border-amber-300 hover:bg-amber-50 hover:text-amber-700">Expire</button>
                                            </form>
                                            <form method="post">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="set_free">
                                                <input type="hidden" name="vendor_id" value="<?= (int) $merchant['id'] ?>">
                                                <button type="submit" class="rounded-lg border border-gray-200 px-2.5 py-1.5 text-[10px] font-medium text-slate-600 transition hover:border-gray-300 hover:bg-gray-50">Downgrade</button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="post" onsubmit="return confirm('Delete this merchant? Products, orders and chat sessions will be permanently removed.');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete_vendor">
                                            <input type="hidden" name="vendor_id" value="<?= (int) $merchant['id'] ?>">
                                            <button type="submit" class="rounded-lg border border-gray-200 p-1.5 text-slate-400 transition hover:border-red-200 hover:bg-red-50 hover:text-red-600" title="Delete merchant">
                                                <?= svg_icon('trash', 'h-3.5 w-3.5') ?>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</main>
</div>
<?php require __DIR__ . '/../partials/footer.php'; ?>
