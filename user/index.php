<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/config.php';

$vendor = require_vendor();
$platformName = setting('platform_name', 'Buddy');

/* ---------------------------------------------------------------------------
 |  Data
 ------------------------------------------------------------------------- */
$vendor = current_vendor(true) ?? $vendor;
$entitlement = vendor_entitlement($vendor);
$productCount = vendor_product_count((int) $vendor['id']);
$limit = vendor_product_limit($vendor);
$premium = $vendor['plan_tier'] === 'PREMIUM_AI';
$phoneConnected = trim((string) ($vendor['whatsapp_phone_id'] ?? '')) !== '';
$displayPhone = trim((string) ($vendor['whatsapp_display_phone'] ?? ''));
$subaccountConnected = trim((string) ($vendor['paystack_subaccount_code'] ?? '')) !== '';

// Sales statistics
$salesStmt = db()->prepare(
    "SELECT 
        COUNT(CASE WHEN status = 'PAID' THEN 1 END) AS paid_count,
        COALESCE(SUM(CASE WHEN status = 'PAID' THEN amount END), 0) AS gross,
        COUNT(CASE WHEN status = 'PENDING' THEN 1 END) AS pending_count
     FROM orders WHERE vendor_id = ?"
);
$salesStmt->execute([(int) $vendor['id']]);
$sales = $salesStmt->fetch() ?: ['paid_count' => 0, 'gross' => 0, 'pending_count' => 0];

// Chat sessions count
$chatCountStmt = db()->prepare('SELECT COUNT(*) FROM chat_sessions WHERE vendor_id = ?');
$chatCountStmt->execute([(int) $vendor['id']]);
$chatCount = (int) $chatCountStmt->fetchColumn();

// Recent orders
$ordersStmt = db()->prepare('SELECT * FROM orders WHERE vendor_id = ? ORDER BY created_at DESC LIMIT 6');
$ordersStmt->execute([(int) $vendor['id']]);
$recentOrders = $ordersStmt->fetchAll();

// Recent active products
$productsStmt = db()->prepare('SELECT * FROM products WHERE vendor_id = ? ORDER BY id DESC LIMIT 4');
$productsStmt->execute([(int) $vendor['id']]);
$recentProducts = $productsStmt->fetchAll();

// Onboarding checklist
$checklist = [
    ['AI plan active', $entitlement['active'], $entitlement['active'] ? 'Active subscription' : $entitlement['reason'], 'user/subscription.php'],
    ['WhatsApp connection', $phoneConnected || $displayPhone !== '', $phoneConnected ? 'Live & routing WhatsApp orders' : 'Connect via WhatsApp in settings', 'user/settings.php'],
    ['Paystack subaccount', $subaccountConnected, $subaccountConnected ? 'Direct settlement ready' : 'Add subaccount code to receive money', 'user/settings.php'],
    ['Catalogue listing', $productCount > 0, $productCount > 0 ? "{$productCount} items listed" : 'Add products so AI can sell', 'user/products.php'],
];
$setupDone = count(array_filter($checklist, static fn ($row): bool => $row[1]));
$setupTotal = count($checklist);

// WhatsApp test link
$waTestLink = null;
if ($displayPhone !== '') {
    $waDigits = preg_replace('/\D+/', '', $displayPhone);
    $waTestLink = wa_link($waDigits, "Hello! I want to browse products from " . $vendor['store_name']);
}

// AI negotiation status
$negotiationEnabled = (int) setting('ai_negotiation_enabled', '0') === 1;
$maxDiscount = (float) setting('ai_max_discount_percent', '10');

$area = 'user';
$active = 'overview';
$pageTitle = 'Dashboard — ' . $vendor['store_name'];
$hideNav = true;
$hideFooter = true;
require __DIR__ . '/../partials/head.php';
require __DIR__ . '/../partials/console-nav.php';
?>
    <!-- Top Merchant Header -->
    <div class="panel p-6">
        <div class="flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-4">
                <!-- Store Logo or Initial Badge -->
                <?php if (!empty($vendor['logo_url'])): ?>
                    <img src="<?= e($vendor['logo_url']) ?>" alt="<?= e($vendor['store_name']) ?>"
                         class="h-16 w-16 rounded-2xl border border-gray-100 object-cover shadow-sm">
                <?php else: ?>
                    <div class="flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-brand-500 to-brand-700 text-2xl font-bold text-white shadow-card">
                        <?= strtoupper(mb_substr($vendor['store_name'], 0, 1)) ?>
                    </div>
                <?php endif; ?>

                <div>
                    <div class="flex flex-wrap items-center gap-2.5">
                        <h1 class="font-display text-2xl font-bold tracking-tight text-gray-900 sm:text-3xl">
                            <?= e($vendor['store_name']) ?>
                        </h1>
                        <span class="rounded-full border px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider <?= $premium ? 'border-brand-200 bg-brand-50 text-brand-700' : 'border-gray-200 bg-gray-100 text-slate-500' ?>">
                            <?= $premium ? '★ Premium AI' : 'Starter Plan' ?>
                        </span>
                        <?php if ($phoneConnected): ?>
                            <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700">
                                <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-emerald-500"></span>
                                AI Live on WhatsApp
                            </span>
                        <?php else: ?>
                            <span class="inline-flex items-center gap-1.5 rounded-full border border-amber-200 bg-amber-50 px-2.5 py-0.5 text-[11px] font-semibold text-amber-700">
                                <span class="h-1.5 w-1.5 rounded-full bg-amber-400"></span>
                                WhatsApp Pending
                            </span>
                        <?php endif; ?>
                    </div>

                    <!-- Store URL & Quick Copy -->
                    <div class="mt-2 flex flex-wrap items-center gap-3 text-xs text-slate-500">
                        <span class="font-medium text-slate-600">Store URL:</span>
                        <a href="<?= e(store_url($vendor)) ?>" target="_blank"
                           class="inline-flex items-center gap-1 font-mono font-semibold text-brand-700 hover:text-brand-800 hover:underline">
                            <?= e(preg_replace('#^https?://#', '', store_url($vendor))) ?>
                            <?= svg_icon('external', 'h-3.5 w-3.5') ?>
                        </a>
                        <button type="button" id="copyStoreBtn"
                                onclick="navigator.clipboard.writeText('<?= e(store_url($vendor)) ?>'); this.innerHTML='<?= svg_icon('check', 'h-3 w-3') ?> Copied!'; setTimeout(() => this.innerHTML='<?= svg_icon('link', 'h-3 w-3') ?> Copy', 2000);"
                                class="inline-flex items-center gap-1 rounded-md border border-gray-200 bg-gray-50 px-2 py-0.5 text-[11px] font-semibold text-slate-600 transition hover:bg-gray-100 hover:text-gray-900">
                            <?= svg_icon('link', 'h-3 w-3') ?> Copy
                        </button>
                    </div>
                </div>
            </div>

            <!-- Primary Actions -->
            <div class="flex flex-wrap items-center gap-2.5 sm:self-center">
                <a href="<?= e(app_url('user/products.php')) ?>" class="btn-primary !px-4 !py-2 text-xs shadow-sm">
                    <?= svg_icon('plus', 'h-3.5 w-3.5') ?> Add Product
                </a>
                <a href="<?= e(store_url($vendor)) ?>" target="_blank" class="btn-secondary !px-3.5 !py-2 text-xs">
                    <?= svg_icon('external', 'h-3.5 w-3.5') ?> View Store
                </a>
                <a href="<?= e(app_url('user/settings.php')) ?>" class="btn-ghost !p-2 text-slate-500 hover:text-gray-900" title="Store Settings">
                    <?= svg_icon('settings', 'h-4 w-4') ?>
                </a>
            </div>
        </div>
    </div>

    <!-- Key Performance Metrics -->
    <div class="mt-5 grid grid-cols-2 gap-3.5 lg:grid-cols-4">
        <!-- Revenue -->
        <div class="panel p-5 transition hover:shadow-card">
            <div class="flex items-center justify-between">
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Paid Revenue</p>
                <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                    <?= svg_icon('wallet', 'h-4 w-4') ?>
                </span>
            </div>
            <p class="mt-2 font-display text-2xl font-bold text-gray-900"><?= e(naira((float) $sales['gross'])) ?></p>
            <div class="mt-1 flex items-center justify-between text-[11px] text-slate-500">
                <span><?= (int) $sales['paid_count'] ?> paid <?= (int) $sales['paid_count'] === 1 ? 'order' : 'orders' ?></span>
                <span class="font-medium text-emerald-600">100% Payouts</span>
            </div>
        </div>

        <!-- Pending Orders -->
        <div class="panel p-5 transition hover:shadow-card">
            <div class="flex items-center justify-between">
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Pending Orders</p>
                <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-amber-50 text-amber-600">
                    <?= svg_icon('package', 'h-4 w-4') ?>
                </span>
            </div>
            <p class="mt-2 font-display text-2xl font-bold text-gray-900"><?= (int) $sales['pending_count'] ?></p>
            <div class="mt-1 flex items-center justify-between text-[11px] text-slate-500">
                <span><?= (int) $sales['pending_count'] > 0 ? 'Action required' : 'All orders clear' ?></span>
                <a href="<?= e(app_url('user/orders.php')) ?>" class="font-semibold text-brand-700 hover:underline">Manage →</a>
            </div>
        </div>

        <!-- Products / Catalogue -->
        <div class="panel p-5 transition hover:shadow-card">
            <div class="flex items-center justify-between">
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">In-Stock Products</p>
                <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-brand-50 text-brand-700">
                    <?= svg_icon('box', 'h-4 w-4') ?>
                </span>
            </div>
            <p class="mt-2 font-display text-2xl font-bold text-gray-900"><?= $productCount ?><?= $limit > 0 ? '<span class="text-sm font-normal text-slate-400">/' . $limit . '</span>' : '' ?></p>
            <div class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-gray-100">
                <?php $pct = $limit > 0 ? min(100, (int) round(($productCount / $limit) * 100)) : 100; ?>
                <div class="h-full rounded-full bg-blue-600 transition-all" style="width: <?= $pct ?>%"></div>
            </div>
        </div>

        <!-- WhatsApp AI Sales Agent -->
        <div class="panel p-5 transition hover:shadow-card">
            <div class="flex items-center justify-between">
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">AI Sales Agent</p>
                <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-purple-50 text-purple-600">
                    <?= svg_icon('sparkles', 'h-4 w-4') ?>
                </span>
            </div>
            <div class="mt-2 flex items-baseline gap-2">
                <p class="font-display text-2xl font-bold <?= $phoneConnected ? 'text-gray-900' : 'text-amber-600' ?>">
                    <?= $phoneConnected ? 'Online' : 'Offline' ?>
                </p>
                <?php if ($phoneConnected): ?>
                    <span class="text-xs font-semibold text-purple-600"><?= $chatCount ?> chats</span>
                <?php endif; ?>
            </div>
            <p class="mt-1 text-[11px] text-slate-500">
                <?= $phoneConnected ? 'Selling 24/7 on WhatsApp' : 'Needs WhatsApp setup' ?>
            </p>
        </div>
    </div>

    <!-- Interactive Storefront & WhatsApp Promotion Bar -->
    <div class="mt-5 overflow-hidden rounded-2xl border border-brand-200 bg-brand-50 p-5">
        <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
            <div class="flex items-center gap-3.5">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-brand-600 text-white shadow-card">
                    <?= svg_icon('whatsapp', 'h-6 w-6') ?>
                </span>
                <div>
                    <h3 class="font-display text-sm font-bold text-gray-900 sm:text-base">
                        Your WhatsApp Storefront is Live &amp; Ready
                    </h3>
                    <p class="text-xs text-slate-600">
                        Customers can browse your products, chat with your AI assistant, bargain prices, and checkout securely.
                    </p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <?php if ($waTestLink !== null): ?>
                    <a href="<?= e($waTestLink) ?>" target="_blank" rel="noopener noreferrer"
                       class="inline-flex items-center gap-1.5 rounded-lg border border-brand-600 bg-brand-600 px-3.5 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-brand-700">
                        <?= svg_icon('whatsapp', 'h-4 w-4') ?> Test WhatsApp AI
                    </a>
                <?php endif; ?>
                <a href="<?= e(store_url($vendor)) ?>" target="_blank"
                   class="btn-secondary !px-3.5 !py-2 text-xs">
                    <?= svg_icon('external', 'h-3.5 w-3.5') ?> Open Web Store
                </a>
            </div>
        </div>
    </div>

    <!-- Alert if setup incomplete -->
    <?php if ($entitlement['active'] && (!$phoneConnected || !$subaccountConnected)): ?>
        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800">
            <p class="flex items-center gap-2 font-medium">
                <?= svg_icon('bolt', 'h-4 w-4 shrink-0 text-amber-600') ?>
                <?= !$phoneConnected ? 'Connect your WhatsApp number to start selling automatically.' : 'Add your Paystack subaccount so customer checkout settles directly to your bank.' ?>
            </p>
            <a href="<?= e(app_url('user/settings.php')) ?>" class="font-bold underline-offset-2 hover:underline">Complete setup in settings →</a>
        </div>
    <?php endif; ?>

    <!-- Main Content Layout -->
    <div class="mt-6 grid items-start gap-6 lg:grid-cols-[1fr_330px]">
        <!-- Left: Recent Orders & Catalogue Preview -->
        <div class="space-y-6">
            <!-- Recent Orders Card -->
            <section class="panel overflow-hidden">
                <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4">
                    <div>
                        <h2 class="font-display text-base font-bold text-gray-900">Recent WhatsApp Orders</h2>
                        <p class="text-xs text-slate-500">Live transactions closed by your WhatsApp storefront</p>
                    </div>
                    <a href="<?= e(app_url('user/orders.php')) ?>" class="text-xs font-semibold text-brand-700 hover:text-brand-800 hover:underline">
                        View all orders (<?= (int) ($sales['paid_count'] + $sales['pending_count']) ?>) →
                    </a>
                </div>

                <?php if ($recentOrders === []): ?>
                    <div class="px-5 py-12 text-center">
                        <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-gray-100 text-slate-400">
                            <?= svg_icon('cart', 'h-6 w-6') ?>
                        </span>
                        <p class="mt-3 text-sm font-bold text-gray-900">No orders yet</p>
                        <p class="mx-auto mt-1 max-w-sm text-xs leading-relaxed text-slate-500">
                            Share your store link on social media or WhatsApp status. As soon as a customer orders with your AI, it appears here in real time.
                        </p>
                        <div class="mt-4">
                            <a href="<?= e(store_url($vendor)) ?>" target="_blank" class="btn-secondary !py-1.5 text-xs">
                                Preview your store link
                            </a>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="bg-gray-50/80 text-[10px] uppercase tracking-wider text-slate-500">
                                <tr>
                                    <th class="px-5 py-3 font-semibold">Reference</th>
                                    <th class="px-4 py-3 font-semibold">Customer</th>
                                    <th class="px-4 py-3 font-semibold">Amount</th>
                                    <th class="px-4 py-3 font-semibold">Payment</th>
                                    <th class="px-4 py-3 font-semibold">Fulfillment</th>
                                    <th class="px-4 py-3 font-semibold text-right">Date</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <?php foreach ($recentOrders as $order): ?>
                                    <?php
                                    $isPaid = $order['status'] === 'PAID';
                                    $disc = (float) ($order['discount_percent'] ?? 0);
                                    $customerDigits = preg_replace('/\D+/', '', (string) $order['customer_phone']);
                                    $waCustLink = wa_link($customerDigits, 'Hello! Regarding your order #' . $order['reference'] . ' from ' . $vendor['store_name']);
                                    ?>
                                    <tr class="transition hover:bg-gray-50/60">
                                        <td class="whitespace-nowrap px-5 py-3.5 font-mono text-[11px] font-bold text-gray-900">
                                            #<?= e((string) $order['reference']) ?>
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3.5 text-xs">
                                            <div class="flex items-center gap-1.5">
                                                <span class="text-slate-700">+<?= e((string) $order['customer_phone']) ?></span>
                                                <?php if ($waCustLink !== null): ?>
                                                    <a href="<?= e($waCustLink) ?>" target="_blank" title="Chat on WhatsApp" class="text-brand-600 hover:text-brand-700">
                                                        <?= svg_icon('whatsapp', 'h-3.5 w-3.5') ?>
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3.5 text-xs">
                                            <span class="font-bold text-gray-900"><?= e(naira((float) $order['amount'])) ?></span>
                                            <?php if ($disc > 0): ?>
                                                <span class="ml-1 inline-block rounded bg-purple-50 px-1.5 py-0.2 text-[10px] font-bold text-purple-700">
                                                    🏷️ <?= round($disc, 1) ?>% Deal
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3.5">
                                            <span class="rounded-full border px-2 py-0.5 text-[10px] font-bold <?= $isPaid ? 'border-brand-200 bg-brand-50 text-brand-700' : ($order['status'] === 'PENDING' ? 'border-amber-200 bg-amber-50 text-amber-700' : 'border-red-200 bg-red-50 text-red-700') ?>">
                                                <?= e((string) $order['status']) ?>
                                            </span>
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3.5">
                                            <?= fulfillment_badge((string) ($order['fulfillment_status'] ?? 'UNFULFILLED')) ?>
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3.5 text-right text-[11px] text-slate-500">
                                            <?= e(date('j M, H:i', strtotime((string) $order['created_at']))) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <!-- In-Stock Catalogue Preview -->
            <section class="panel overflow-hidden">
                <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4">
                    <div>
                        <h2 class="font-display text-base font-bold text-gray-900">Your Catalogue</h2>
                        <p class="text-xs text-slate-500">Active products the AI sales rep presents to buyers</p>
                    </div>
                    <a href="<?= e(app_url('user/products.php')) ?>" class="text-xs font-semibold text-brand-700 hover:text-brand-800 hover:underline">
                        Manage products (<?= $productCount ?>) →
                    </a>
                </div>

                <?php if ($recentProducts === []): ?>
                    <div class="px-5 py-10 text-center">
                        <span class="mx-auto flex h-10 w-10 items-center justify-center rounded-xl bg-gray-100 text-slate-400">
                            <?= svg_icon('box', 'h-5 w-5') ?>
                        </span>
                        <p class="mt-2 text-sm font-bold text-gray-900">No products added yet</p>
                        <p class="mt-1 text-xs text-slate-500">Add products with photos and prices so your AI rep can start selling.</p>
                        <a href="<?= e(app_url('user/products.php')) ?>" class="btn-primary mt-4 !py-1.5 text-xs">
                            <?= svg_icon('plus', 'h-3.5 w-3.5') ?> Add First Product
                        </a>
                    </div>
                <?php else: ?>
                    <div class="grid divide-y divide-gray-100 sm:grid-cols-2 sm:divide-x sm:divide-y-0">
                        <?php foreach ($recentProducts as $prod): ?>
                            <div class="flex items-center gap-3.5 p-4 transition hover:bg-gray-50/70">
                                <?php if (!empty($prod['image_url'])): ?>
                                    <img src="<?= e($prod['image_url']) ?>" alt="<?= e($prod['title']) ?>"
                                         class="h-12 w-12 rounded-xl border border-gray-100 object-cover shadow-sm">
                                <?php else: ?>
                                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-slate-400">
                                        <?= svg_icon('box', 'h-5 w-5') ?>
                                    </div>
                                <?php endif; ?>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-xs font-bold text-gray-900"><?= e($prod['title']) ?></p>
                                    <p class="text-[11px] font-semibold text-brand-700"><?= e(naira((float) $prod['price'])) ?></p>
                                    <div class="mt-0.5 flex items-center gap-2 text-[10px] text-slate-500">
                                        <span>Stock: <?= (int) $prod['stock'] ?></span>
                                        <span>·</span>
                                        <span><?= e($prod['category'] ?? 'General') ?></span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </div>

        <!-- Right: AI Assistant Status & Checklist Sidebar -->
        <aside class="space-y-5">
            <!-- AI Sales Assistant Spotlight Card -->
            <div class="panel overflow-hidden border-purple-200 bg-purple-50 p-5">
                <div class="flex items-center justify-between">
                    <span class="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-purple-700">
                        <?= svg_icon('sparkles', 'h-3.5 w-3.5') ?> AI Assistant Persona
                    </span>
                    <a href="<?= e(app_url('user/settings.php')) ?>" class="text-[11px] font-semibold text-purple-700 hover:underline">
                        Edit →
                    </a>
                </div>
                <div class="mt-3 rounded-xl border border-purple-100 bg-white/90 p-3 shadow-sm">
                    <p class="text-[11px] font-medium leading-relaxed text-slate-700 italic">
                        "<?= e($vendor['ai_persona'] ?: 'Warm, concise Nigerian retail assistant. Helpful, never pushy.') ?>"
                    </p>
                </div>
                <div class="mt-3.5 space-y-2 text-xs">
                    <div class="flex items-center justify-between text-slate-600">
                        <span>Bargaining Engine:</span>
                        <?php if ($negotiationEnabled): ?>
                            <span class="font-bold text-emerald-700">Active (Up to <?= $maxDiscount ?>% discount)</span>
                        <?php else: ?>
                            <span class="font-medium text-slate-500">Fixed Prices Only</span>
                        <?php endif; ?>
                    </div>
                    <div class="flex items-center justify-between text-slate-600">
                        <span>Currency:</span>
                        <span class="font-bold text-gray-900">Nigerian Naira (₦)</span>
                    </div>
                </div>
            </div>

            <!-- Setup Progress Checklist -->
            <div class="panel p-5">
                <div class="flex items-center justify-between">
                    <h3 class="text-xs font-bold uppercase tracking-[0.12em] text-gray-900">Store Setup Progress</h3>
                    <span class="rounded-full bg-brand-50 px-2 py-0.5 text-xs font-bold text-brand-700">
                        <?= $setupDone ?>/<?= $setupTotal ?> Done
                    </span>
                </div>
                <div class="mt-3 h-2 w-full overflow-hidden rounded-full bg-gray-100">
                    <div class="h-full rounded-full bg-brand-600 transition-all duration-500"
                         style="width: <?= (int) round(($setupDone / $setupTotal) * 100) ?>%"></div>
                </div>

                <ul class="mt-4 space-y-3">
                    <?php foreach ($checklist as [$label, $ok, $hint, $href]): ?>
                        <li class="flex items-start gap-3">
                            <span class="mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full <?= $ok ? 'bg-brand-100 text-brand-700' : 'bg-amber-100 text-amber-700' ?>">
                                <?= svg_icon($ok ? 'check' : 'clock', 'h-3 w-3') ?>
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="text-xs font-bold <?= $ok ? 'text-gray-900' : 'text-amber-800' ?>">
                                    <?php if ($ok): ?>
                                        <?= e($label) ?>
                                    <?php else: ?>
                                        <a href="<?= e(app_url($href)) ?>" class="hover:underline"><?= e($label) ?> →</a>
                                    <?php endif; ?>
                                </p>
                                <p class="text-[11px] leading-relaxed text-slate-500"><?= e($hint) ?></p>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <!-- Settlement & Quick Actions -->
            <div class="panel p-5">
                <h3 class="text-xs font-bold uppercase tracking-[0.12em] text-gray-900">Store Controls</h3>
                <div class="mt-3 space-y-2">
                    <a href="<?= e(store_url($vendor)) ?>" target="_blank" class="btn-secondary w-full justify-center !py-2 text-xs">
                        <?= svg_icon('external', 'h-3.5 w-3.5') ?> View Public Storefront
                    </a>
                    <a href="<?= e(app_url('user/subscription.php')) ?>" class="btn-secondary w-full justify-center !py-2 text-xs">
                        <?= svg_icon('card', 'h-3.5 w-3.5') ?> Plan &amp; Billing
                    </a>
                    <a href="<?= e(app_url('user/settings.php')) ?>" class="btn-secondary w-full justify-center !py-2 text-xs">
                        <?= svg_icon('settings', 'h-3.5 w-3.5') ?> Store &amp; WhatsApp Settings
                    </a>
                </div>
            </div>
        </aside>
    </div>
</main>
</div>
<?php require __DIR__ . '/../partials/footer.php'; ?>