<?php
declare(strict_types=1);

require __DIR__ . '/../app/config.php';

$platformName = setting('platform_name', 'Buddy');
$q = trim((string) ($_GET['q'] ?? ''));
$category = trim((string) ($_GET['category'] ?? ''));

$where = [
    "v.subscription_status = 'ACTIVE'",
    'EXISTS (SELECT 1 FROM products p WHERE p.vendor_id = v.id)',
];
$params = [];

if ($q !== '') {
    $like = '%' . $q . '%';
    $where[] = '(v.store_name LIKE ? OR EXISTS (
        SELECT 1 FROM products sp
        WHERE sp.vendor_id = v.id AND (sp.name LIKE ? OR sp.description LIKE ? OR sp.category LIKE ?)
    ))';
    array_push($params, $like, $like, $like, $like);
}

if ($category !== '') {
    $where[] = 'EXISTS (SELECT 1 FROM products cp WHERE cp.vendor_id = v.id AND cp.category = ?)';
    $params[] = $category;
}

$storesSql = 'SELECT v.id, v.store_name, v.slug, v.ai_persona, v.logo_url, v.address, v.whatsapp_display_phone, v.plan_tier, v.created_at,
        (SELECT COUNT(*) FROM products p WHERE p.vendor_id = v.id AND (p.is_active = 1 OR p.is_active IS NULL)) AS product_count,
        (SELECT MIN(p.price) FROM products p WHERE p.vendor_id = v.id AND p.stock > 0) AS min_price
    FROM vendors v
    WHERE ' . implode(' AND ', $where) . '
    ORDER BY (v.plan_tier = \'PREMIUM_AI\') DESC, product_count DESC, v.created_at DESC
    LIMIT 60';

$stmt = db()->prepare($storesSql);
$stmt->execute($params);
$stores = $stmt->fetchAll();

$categories = db()->query(
    "SELECT p.category, COUNT(DISTINCT p.vendor_id) AS store_count
     FROM products p
     JOIN vendors v ON v.id = p.vendor_id
     WHERE v.subscription_status = 'ACTIVE' AND p.category <> ''
     GROUP BY p.category
     ORDER BY store_count DESC, p.category ASC
     LIMIT 12"
)->fetchAll();

$pageTitle = 'Marketplace — ' . $platformName;
$pageDescription = 'Search independent WhatsApp stores by name, product or category and shop them with an AI sales rep.';
require __DIR__ . '/../partials/head.php';
?>
<main class="mx-auto max-w-6xl px-4 py-10 sm:px-6 lg:px-8">
    <div class="fade-up">
        <p class="eyebrow">Marketplace</p>
        <h1 class="mt-2 h-section text-3xl sm:text-4xl">
            <?php if ($q !== '' || $category !== ''): ?>
                Results for “<?= e($q !== '' ? $q : $category) ?>”
            <?php else: ?>
                Every live storefront
            <?php endif; ?>
        </h1>
        <p class="mt-2 text-sm text-slate-500">
            <?= count($stores) ?> <?= count($stores) === 1 ? 'store' : 'stores' ?> found
            <?= $category !== '' ? 'in ' . e($category) : '' ?>
        </p>

        <form method="get" action="<?= e(app_url('shop/marketplace.php')) ?>" class="mt-6 flex max-w-2xl flex-col gap-2 sm:flex-row">
            <div class="relative flex-1">
                <span class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-slate-400"><?= svg_icon('search', 'h-5 w-5') ?></span>
                <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search stores, products, categories…"
                       class="field !rounded-xl !py-3.5 !pl-12 !pr-4 text-[15px]">
            </div>
            <button type="submit" class="btn-primary justify-center !rounded-xl !px-6 !py-3.5 text-[15px]">
                Search <?= svg_icon('arrow-right', 'h-4 w-4') ?>
            </button>
        </form>
    </div>

    <?php if ($categories !== []): ?>
        <div class="no-scrollbar -mx-4 mt-6 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0">
            <a href="<?= e(app_url('shop/marketplace.php' . ($q !== '' ? '?q=' . urlencode($q) : ''))) ?>"
               class="chip shrink-0 <?= $category === '' ? 'chip-active' : '' ?>">All categories</a>
            <?php foreach ($categories as $cat): ?>
                <a href="<?= e(app_url('shop/marketplace.php?' . http_build_query(array_filter(['q' => $q, 'category' => $cat['category']])))) ?>"
                   class="chip shrink-0 <?= $category === $cat['category'] ? 'chip-active' : '' ?>">
                    <?= e($cat['category']) ?>
                    <span class="text-[10px] text-slate-400"><?= (int) $cat['store_count'] ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($q !== '' || $category !== ''): ?>
        <div class="mt-6">
            <a href="<?= e(app_url('shop/marketplace.php')) ?>" class="btn-secondary text-xs"><?= svg_icon('arrow-left', 'h-4 w-4') ?> Clear filters</a>
        </div>
    <?php endif; ?>

    <?php if ($stores === []): ?>
        <div class="panel mt-8 px-6 py-16 text-center">
            <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-gray-100 text-slate-400"><?= svg_icon('search', 'h-6 w-6') ?></span>
            <h3 class="mt-4 font-display text-lg font-bold text-gray-900">No stores match that search</h3>
            <p class="mx-auto mt-2 max-w-sm text-sm leading-relaxed text-slate-500">
                Try a different product, category or store name — or be the first to open a store in this niche.
            </p>
            <a href="<?= e(app_url('auth/register.php')) ?>" class="btn-primary mt-6">Open a store <?= svg_icon('arrow-right', 'h-4 w-4') ?></a>
        </div>
    <?php else: ?>
        <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            <?php foreach ($stores as $store): ?>
                <?php
                $wa = wa_link($store['whatsapp_display_phone'], 'Hi ' . $store['store_name'] . "! I'm browsing your store on " . $platformName . '.');
                $productCount = (int) $store['product_count'];
                ?>
                <article class="panel flex flex-col overflow-hidden transition hover:-translate-y-0.5 hover:border-brand-200 hover:shadow-lift">
                    <div class="flex items-center gap-3 border-b border-gray-100 px-5 py-4">
                        <?= store_badge($store, 'h-11 w-11 rounded-xl text-base') ?>
                        <div class="min-w-0">
                            <h2 class="truncate font-display text-[15px] font-bold tracking-tight text-gray-900">
                                <a href="<?= e(store_url($store)) ?>" class="hover:text-brand-700"><?= e($store['store_name']) ?></a>
                            </h2>
                            <span class="mt-1.5 badge <?= $store['plan_tier'] === 'PREMIUM_AI' ? 'badge-accent' : 'badge-neutral' ?>">
                                <?= svg_icon('sparkles', 'h-3 w-3') ?>
                                <?= $store['plan_tier'] === 'PREMIUM_AI' ? 'Premium AI rep' : 'Free plan' ?>
                            </span>
                        </div>
                    </div>
                    <div class="flex flex-1 flex-col p-5">
                        <p class="line-clamp-2 flex-1 text-[13px] leading-relaxed text-slate-600">
                            <?= e(truncate((string) ($store['ai_persona'] ?: 'Independent store on ' . $platformName . ', ready to help you shop on WhatsApp.'), 110)) ?>
                        </p>
                        <div class="mt-4 flex items-center justify-between border-t border-gray-100 pt-3.5 text-xs text-slate-500">
                            <span class="flex items-center gap-1.5"><?= svg_icon('box', 'h-3.5 w-3.5') ?> <?= $productCount ?> <?= $productCount === 1 ? 'product' : 'products' ?></span>
                            <?php if ($store['min_price'] !== null): ?>
                                <span>from <span class="font-bold text-gray-900"><?= e(naira((float) $store['min_price'])) ?></span></span>
                            <?php else: ?>
                                <span>catalogue</span>
                            <?php endif; ?>
                        </div>
                        <div class="mt-4 flex gap-2">
                            <a href="<?= e(store_url($store)) ?>" class="btn-primary flex-1 !py-2 text-xs">
                                <?= svg_icon('store', 'h-4 w-4') ?> Visit store
                            </a>
                            <?php if ($wa !== null): ?>
                                <a href="<?= e($wa) ?>" target="_blank" rel="noopener noreferrer" title="Chat with the AI sales rep"
                                   class="btn-secondary !px-3 !py-2 text-brand-700">
                                    <?= svg_icon('whatsapp', 'h-4 w-4') ?>
                                    <span class="sr-only">Chat with AI</span>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/../partials/footer.php'; ?>
