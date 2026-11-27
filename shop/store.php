<?php
declare(strict_types=1);

require __DIR__ . '/../app/config.php';

$platformName = setting('platform_name', 'Buddy');
$vendorId = (int) ($_GET['id'] ?? 0);
$slug = trim((string) ($_GET['slug'] ?? ''));

if ($slug !== '') {
    $stmt = db()->prepare('SELECT * FROM vendors WHERE slug = ? LIMIT 1');
    $stmt->execute([$slug]);
    $vendor = $stmt->fetch();
    if (!$vendor && is_numeric($slug)) {
        $stmt = db()->prepare('SELECT * FROM vendors WHERE id = ? LIMIT 1');
        $stmt->execute([(int) $slug]);
        $vendor = $stmt->fetch();
    }
} elseif ($vendorId > 0) {
    $stmt = db()->prepare('SELECT * FROM vendors WHERE id = ? LIMIT 1');
    $stmt->execute([$vendorId]);
    $vendor = $stmt->fetch();
} else {
    $vendor = null;
}

if ($vendor) {
    $vendorId = (int) $vendor['id'];
}

if (!$vendor) {
    http_response_code(404);
    $pageTitle = 'Store not found — ' . $platformName;
    require __DIR__ . '/../partials/head.php';
    ?>
    <main class="mx-auto flex min-h-[65vh] max-w-xl flex-col items-center justify-center px-4 text-center">
        <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-gray-100 text-slate-400"><?= svg_icon('store', 'h-7 w-7') ?></span>
        <h1 class="mt-5 h-section text-2xl">This store doesn’t exist</h1>
        <p class="mt-2 text-sm text-slate-500">The link may be broken, or the merchant closed the store.</p>
        <a href="<?= e(app_url('shop/marketplace.php')) ?>" class="btn-primary mt-7"><?= svg_icon('arrow-left', 'h-4 w-4') ?> Back to marketplace</a>
    </main>
    <?php
    require __DIR__ . '/../partials/footer.php';
    exit;
}

$entitlement = vendor_entitlement($vendor);
$chatNumber = trim((string) $vendor['whatsapp_display_phone']);
$chatBase = wa_link($chatNumber, 'Hi ' . $vendor['store_name'] . "! I'm browsing your store on " . $platformName . '.');
$chatEnabled = $chatBase !== null && $entitlement['active'];

$productsStmt = db()->prepare(
    'SELECT * FROM products WHERE vendor_id = ? AND (is_active = 1 OR is_active IS NULL) ORDER BY (stock > 0) DESC, created_at DESC'
);
$productsStmt->execute([$vendorId]);
$products = $productsStmt->fetchAll();

$inStock = count(array_filter($products, static fn (array $p): bool => (int) $p['stock'] > 0));
$priceFrom = null;
foreach ($products as $product) {
    if ((int) $product['stock'] > 0) {
        $priceFrom = $priceFrom === null ? (float) $product['price'] : min($priceFrom, (float) $product['price']);
    }
}

$paymentSuccess = ($_GET['payment'] ?? '') === 'success';

$pageTitle = $vendor['store_name'] . ' — ' . $platformName;
$pageDescription = truncate((string) ($vendor['ai_persona'] ?: 'Shop ' . $vendor['store_name'] . ' on WhatsApp.'), 150);
require __DIR__ . '/../partials/head.php';
?>
<main class="pb-4">
    <div class="mx-auto max-w-6xl px-4 pt-6 sm:px-6 lg:px-8">
        <a href="<?= e(app_url('shop/marketplace.php')) ?>" class="inline-flex items-center gap-2 text-sm text-slate-500 transition hover:text-brand-700">
            <?= svg_icon('arrow-left', 'h-4 w-4') ?> All stores
        </a>
    </div>

    <!-- Store header -->
    <section class="mx-auto mt-5 max-w-6xl px-4 sm:px-6 lg:px-8">
        <div class="panel overflow-hidden">
            <div class="relative h-36 overflow-hidden sm:h-48">
                <div class="cover-gradient absolute inset-0"></div>
                <div class="pointer-events-none absolute inset-0 opacity-50" style="background-image: radial-gradient(circle at 1px 1px, rgba(37,99,235,.3) 1px, transparent 0); background-size: 22px 22px;"></div>
                <span class="cover-blob" style="top:-4rem; right:6%; width:15rem; height:15rem;"></span>
                <span class="cover-blob" style="bottom:-5rem; left:2%; width:13rem; height:13rem;"></span>
                <span class="absolute right-5 top-4 hidden opacity-20 sm:block" aria-hidden="true"><?= buddy_mark('h-12 w-12') ?></span>
            </div>

            <div class="relative px-5 pb-6 sm:px-8 sm:pb-8">
                <div class="-mt-12 w-fit rounded-3xl bg-white p-1 shadow-lift ring-1 ring-brand-100 sm:-mt-14">
                    <?= store_badge($vendor, 'h-20 w-20 rounded-[1.25rem] text-2xl sm:h-24 sm:w-24 sm:text-3xl') ?>
                </div>

                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <span class="badge badge-accent">
                        <?= svg_icon('sparkles', 'h-3 w-3') ?> AI sales rep
                    </span>
                    <?php if ($vendor['plan_tier'] === 'PREMIUM_AI'): ?>
                        <span class="chip !text-[10px] !uppercase !tracking-wider">Premium</span>
                    <?php endif; ?>
                    <span class="chip !text-[10px] !uppercase !tracking-wider">
                        <span class="h-1.5 w-1.5 rounded-full <?= $chatEnabled ? 'bg-brand-500' : 'bg-amber-500' ?>"></span>
                        <?= $chatEnabled ? 'Chat online' : 'Chat paused' ?>
                    </span>
                </div>

                <h1 class="mt-2 font-display text-2xl font-bold tracking-tight text-gray-900 sm:text-3xl"><?= e($vendor['store_name']) ?></h1>
                <p class="mt-1 text-sm text-slate-500">
                    <?= count($products) ?> <?= count($products) === 1 ? 'product' : 'products' ?>
                    · <?= (int) $inStock ?> in stock
                    <?php if ($priceFrom !== null): ?>
                        · from <span class="font-semibold text-gray-900"><?= e(naira($priceFrom)) ?></span>
                    <?php endif; ?>
                </p>
                <p class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-400">
                    <span class="inline-flex items-center gap-1">
                        <?= svg_icon('clock', 'h-3.5 w-3.5') ?> Since <?= e(date('M Y', strtotime((string) $vendor['created_at']))) ?>
                    </span>
                    <?php if (trim((string) ($vendor['address'] ?? '')) !== ''): ?>
                        <span class="inline-flex items-center gap-1">
                            <?= svg_icon('pin', 'h-3.5 w-3.5') ?> <?= e((string) $vendor['address']) ?>
                        </span>
                    <?php endif; ?>
                </p>

                <div class="mt-5 flex flex-col gap-3 border-t border-gray-100 pt-4 sm:flex-row sm:items-center sm:justify-between sm:gap-6">
                    <p class="max-w-2xl text-sm leading-relaxed text-slate-600">
                        <?= e(truncate((string) ($vendor['ai_persona'] ?: 'Ask our AI sales rep anything about the catalogue, availability or delivery. It replies instantly on WhatsApp.'), 320)) ?>
                    </p>
                    <div class="flex shrink-0 flex-wrap gap-2">
                        <?php if ($chatEnabled): ?>
                            <a href="<?= e((string) $chatBase) ?>" target="_blank" rel="noopener noreferrer" class="btn-primary">
                                <?= svg_icon('whatsapp', 'h-4 w-4') ?> Chat with AI
                            </a>
                        <?php else: ?>
                            <span class="btn-ghost cursor-not-allowed opacity-60" title="<?= $entitlement['active'] ? 'This store has not connected a WhatsApp number yet' : 'The store subscription is inactive' ?>">
                                <?= svg_icon('whatsapp', 'h-4 w-4') ?> Chat unavailable
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <div class="mx-auto mt-6 max-w-6xl px-4 sm:px-6 lg:px-8">
        <?php if ($paymentSuccess): ?>
            <div class="flex items-start gap-3 rounded-xl border border-brand-200 bg-brand-50 px-4 py-3.5 text-sm text-brand-800">
                <span class="mt-0.5 shrink-0 text-brand-600"><?= svg_icon('check', 'h-5 w-5') ?></span>
                <div>
                    <p class="font-semibold">Payment received — thank you!</p>
                    <p class="mt-0.5 text-brand-700/80">Paystack is confirming it now. A receipt and order update will arrive on WhatsApp shortly.</p>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!$entitlement['active']): ?>
            <div class="mt-2 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3.5 text-sm text-amber-800">
                <span class="mt-0.5 shrink-0 text-amber-600"><?= svg_icon('clock', 'h-5 w-5') ?></span>
                <div>
                    <p class="font-semibold">This store’s AI assistant is paused</p>
                    <p class="mt-0.5 text-amber-700/80">You can browse the catalogue, but the sales rep is offline while the merchant renews their plan.</p>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Catalogue -->
    <section class="mx-auto mt-8 max-w-6xl px-4 sm:px-6 lg:px-8">
        <div class="flex items-end justify-between gap-4">
            <div>
                <p class="eyebrow">Catalogue</p>
                <h2 class="mt-1.5 h-section text-xl sm:text-2xl">Available now</h2>
            </div>
            <?php if ($chatEnabled): ?>
                <span class="hidden items-center gap-1.5 text-xs text-slate-500 sm:flex">
                    <?= svg_icon('bolt', 'h-3.5 w-3.5 text-brand-600') ?> Prices update live in chat
                </span>
            <?php endif; ?>
        </div>

        <?php if ($products === []): ?>
            <div class="panel mt-6 px-6 py-14 text-center">
                <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-gray-100 text-slate-400"><?= svg_icon('box', 'h-6 w-6') ?></span>
                <h3 class="mt-4 font-display text-lg font-bold text-gray-900">No products listed yet</h3>
                <p class="mx-auto mt-2 max-w-sm text-sm text-slate-500">This merchant is still setting up their catalogue. Check back soon.</p>
            </div>
        <?php else: ?>
            <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                <?php foreach ($products as $product): ?>
                    <?php
                    $stock = (int) $product['stock'];
                    $waText = 'Hi ' . $vendor['store_name'] . '! I want to buy *' . $product['name'] . '* (' . naira((float) $product['price']) . ') from your ' . $platformName . ' store.';
                    $productChat = wa_link($chatNumber, $waText);
                    $canBuy = $chatEnabled && $stock > 0 && $productChat !== null;
                    ?>
                    <article class="group panel flex flex-col overflow-hidden transition duration-300 hover:-translate-y-0.5 hover:border-brand-200 hover:shadow-lift">
                        <div class="relative aspect-[4/3] overflow-hidden bg-brand-50/60">
                            <?= product_thumb($product) ?>
                            <span class="absolute left-3 top-3 rounded-full border border-white/70 bg-white/95 px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider text-slate-600 shadow-card backdrop-blur">
                                <?= e((string) ($product['category'] ?: 'General')) ?>
                            </span>
                            <?php if ($stock <= 0): ?>
                                <span class="absolute inset-0 flex items-center justify-center bg-white/75 text-xs font-bold uppercase tracking-widest text-slate-600">Sold out</span>
                            <?php endif; ?>
                        </div>

                        <div class="flex flex-1 flex-col p-4">
                            <h3 class="font-display text-sm font-bold leading-snug text-gray-900"><?= e((string) $product['name']) ?></h3>
                            <?php if (!empty($product['description'])): ?>
                                <p class="mt-1.5 line-clamp-2 text-xs leading-relaxed text-slate-500"><?= e(truncate((string) $product['description'], 110)) ?></p>
                            <?php endif; ?>

                            <div class="mt-auto pt-4">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="font-display text-lg font-bold text-gray-900"><?= e(naira((float) $product['price'])) ?></p>
                                    <?php if ($stock > 0): ?>
                                        <span class="flex items-center gap-1.5 text-[11px] font-medium text-brand-700">
                                            <span class="h-1.5 w-1.5 rounded-full bg-brand-500"></span>
                                            <?= $stock <= 5 ? 'Only ' . $stock . ' left' : 'In stock' ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-[11px] font-medium text-red-600">Out of stock</span>
                                    <?php endif; ?>
                                </div>

                                <?php if ($canBuy): ?>
                                    <a href="<?= e((string) $productChat) ?>" target="_blank" rel="noopener noreferrer"
                                       class="mt-3 flex w-full items-center justify-center gap-2 rounded-lg border border-brand-300 bg-brand-50 px-3 py-2 text-xs font-semibold text-brand-700 transition hover:bg-brand-600 hover:text-white">
                                        <?= svg_icon('whatsapp', 'h-4 w-4') ?> Chat to buy
                                    </a>
                                <?php elseif ($chatEnabled): ?>
                                    <span class="mt-3 flex w-full items-center justify-center gap-2 rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-xs text-slate-500">
                                        <?= $stock <= 0 ? 'Back in stock soon' : 'Chat unavailable' ?>
                                    </span>
                                <?php else: ?>
                                    <span class="mt-3 flex w-full items-center justify-center gap-2 rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-xs text-slate-500" title="<?= $entitlement['active'] ? 'The merchant has not connected WhatsApp yet' : 'Store subscription inactive' ?>">
                                        <?= svg_icon('clock', 'h-3.5 w-3.5') ?> AI rep offline
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Trust strip -->
    <section class="mx-auto mt-16 max-w-6xl px-4 sm:px-6 lg:px-8">
        <div class="panel grid gap-5 p-6 sm:grid-cols-3">
            <div class="flex items-start gap-3">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-700"><?= svg_icon('shield', 'h-4 w-4') ?></span>
                <div>
                    <p class="text-sm font-semibold text-gray-900">Secure Paystack checkout</p>
                    <p class="mt-1 text-xs leading-relaxed text-slate-500">Card, transfer or USSD. Confirmation is automatic.</p>
                </div>
            </div>
            <div class="flex items-start gap-3">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-700"><?= svg_icon('whatsapp', 'h-4 w-4') ?></span>
                <div>
                    <p class="text-sm font-semibold text-gray-900">Order updates in chat</p>
                    <p class="mt-1 text-xs leading-relaxed text-slate-500">Receipts and delivery updates arrive on WhatsApp.</p>
                </div>
            </div>
            <div class="flex items-start gap-3">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-gray-100 text-slate-600"><?= svg_icon('store', 'h-4 w-4') ?></span>
                <div>
                    <p class="text-sm font-semibold text-gray-900">Verified merchant</p>
                    <p class="mt-1 text-xs leading-relaxed text-slate-500">Selling on <?= e($platformName) ?> since <?= e(date('M Y', strtotime((string) $vendor['created_at']))) ?>.</p>
                </div>
            </div>
        </div>
    </section>
</main>
<?php require __DIR__ . '/../partials/footer.php'; ?>
