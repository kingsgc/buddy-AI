<?php
declare(strict_types=1);

require __DIR__ . '/app/config.php';

$platformName = setting('platform_name', 'Buddy');

/* ---------------------------------------------------------------------------
 |  Live numbers (real rows, not decoration)
 ------------------------------------------------------------------------- */
$stats = db()->query(
    "SELECT
        (SELECT COUNT(*) FROM vendors WHERE subscription_status = 'ACTIVE') AS stores,
        (SELECT COUNT(*) FROM products) AS products,
        (SELECT COUNT(*) FROM orders WHERE status = 'PAID') AS paid_orders"
)->fetch() ?: ['stores' => 0, 'products' => 0, 'paid_orders' => 0];

$featuredStores = db()->query(
    "SELECT v.id, v.store_name, v.slug, v.ai_persona, v.logo_url, v.address, v.whatsapp_display_phone, v.plan_tier,
            (SELECT COUNT(*) FROM products p WHERE p.vendor_id = v.id) AS product_count,
            (SELECT MIN(p.price) FROM products p WHERE p.vendor_id = v.id AND p.stock > 0) AS min_price
     FROM vendors v
     WHERE v.subscription_status = 'ACTIVE'
       AND EXISTS (SELECT 1 FROM products p WHERE p.vendor_id = v.id)
     ORDER BY (v.plan_tier = 'PREMIUM_AI') DESC, product_count DESC, v.created_at DESC
     LIMIT 6"
)->fetchAll();

$price = subscription_price();
$freeLimit = (int) setting('free_product_limit', '10');
$commission = commission_rate();
$commissionText = rtrim(rtrim(number_format($commission, 2, '.', ''), '0'), '.');

$pageTitle = $platformName . ' — your AI sales buddy on WhatsApp';
$pageDescription = 'Buddy gives every merchant a WhatsApp storefront with a friendly AI sales rep that answers customers, recommends products and takes payment through Paystack.';
require __DIR__ . '/partials/head.php';
?>
<main>
    <!-- ============================ Hero ============================ -->
    <section class="relative overflow-hidden">
        <div class="pointer-events-none absolute inset-0" aria-hidden="true">
            <div class="liquid-glow -right-28 -top-32 h-[34rem] w-[34rem] bg-gradient-to-br from-brand-300/55 via-brand-200/45 to-brand-50/0"></div>
            <div class="liquid-glow -left-32 top-40 h-[24rem] w-[24rem] bg-gradient-to-tr from-cyan-200/45 via-brand-100/40 to-transparent"></div>
            <div class="absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent via-brand-200 to-transparent"></div>
        </div>

        <div class="relative mx-auto grid max-w-6xl items-center gap-12 px-4 pb-16 pt-12 sm:px-6 lg:grid-cols-[1.04fr_0.96fr] lg:gap-8 lg:px-8 lg:pb-24 lg:pt-16">
            <div class="fade-up">
                <span class="inline-flex items-center gap-2 rounded-full border border-brand-200 bg-white/80 px-3.5 py-1.5 text-xs font-semibold text-brand-700 shadow-card backdrop-blur">
                    <span class="relative flex h-1.5 w-1.5">
                        <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-brand-500 opacity-75"></span>
                        <span class="relative inline-flex h-1.5 w-1.5 rounded-full bg-brand-500"></span>
                    </span>
                    Your AI sales buddy, live on WhatsApp
                </span>

                <h1 class="mt-6 max-w-xl font-display text-4xl font-bold leading-[1.04] tracking-[-0.035em] text-gray-900 sm:text-5xl lg:text-[3.5rem]">
                    Your store answers
                    <span class="liquid-text">every customer</span>.
                    <span class="block text-slate-400">Even at 2am.</span>
                </h1>

                <p class="mt-5 max-w-lg text-[16.5px] leading-relaxed text-slate-500">
                    <?= e($platformName) ?> is the friendly AI sales buddy inside every WhatsApp storefront. It knows
                    the catalogue, recommends products, holds the cart and collects payment straight to your
                    Paystack account.
                </p>

                <div class="mt-8 flex flex-wrap gap-3">
                    <a href="<?= e(app_url('auth/register.php')) ?>" class="btn-primary !px-5 !py-3 text-[15px]">
                        Open a store free <?= svg_icon('arrow-right', 'h-4 w-4') ?>
                    </a>
                    <a href="<?= e(app_url('shop/marketplace.php')) ?>" class="btn-secondary !px-5 !py-3 text-[15px]">
                        Browse the marketplace
                    </a>
                </div>

                <dl class="mt-9 flex flex-wrap gap-x-8 gap-y-3 border-t border-gray-200 pt-6">
                    <?php foreach ([
                        ['Live stores', $stats['stores'], ''],
                        ['Products listed', $stats['products'], ''],
                        ['Paid WhatsApp orders', $stats['paid_orders'], 'text-brand-600'],
                    ] as [$label, $value, $tone]): ?>
                        <div>
                            <dt class="text-[11px] font-medium uppercase tracking-[0.08em] text-slate-400"><?= e($label) ?></dt>
                            <dd class="mt-0.5 font-display text-xl font-bold tracking-tight <?= $tone !== '' ? $tone : 'text-gray-900' ?>">
                                <?= number_format((int) $value) ?>
                            </dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
            </div>

            <!-- Mascot stage -->
            <div class="fade-up relative" style="animation-delay:.08s">
                <div class="relative mx-auto flex aspect-square w-full max-w-[26rem] items-center justify-center">
                    <span class="absolute inset-3 rounded-[46%_54%_58%_42%/50%_44%_56%_50%] bg-gradient-to-br from-brand-100 via-white to-brand-200/80 shadow-[inset_0_1px_0_rgba(255,255,255,.9)]" aria-hidden="true"></span>
                    <span class="absolute inset-12 rounded-[54%_46%_42%_58%/44%_56%_44%_56%] bg-gradient-to-tr from-brand-400/25 via-cyan-200/30 to-transparent blur-2xl" aria-hidden="true"></span>

                    <div class="mascot-float relative w-[76%] drop-shadow-[0_28px_38px_rgba(37,99,235,.22)]">
                        <?= buddy_mascot('h-full w-full') ?>
                    </div>

                    <div class="absolute left-0 top-5 max-w-[9.5rem] rounded-2xl border border-brand-100 bg-white/90 px-3 py-2 shadow-[0_16px_30px_-20px_rgba(37,99,235,.55)] backdrop-blur sm:-left-2">
                        <p class="text-[11px] font-semibold leading-snug text-gray-900">Hi! Looking for a gift?</p>
                        <p class="mt-0.5 text-[10px] text-slate-400"><?= e($platformName) ?> · replies instantly</p>
                    </div>

                    <div class="absolute bottom-4 right-0 rounded-2xl border border-brand-100 bg-white/90 px-3 py-2 shadow-[0_16px_30px_-20px_rgba(37,99,235,.55)] backdrop-blur sm:-right-1">
                        <p class="flex items-center gap-1.5 text-[11px] font-semibold text-gray-900">
                            <span class="flex h-4 w-4 items-center justify-center rounded-full bg-emerald-50 text-emerald-600"><?= svg_icon('check', 'h-2.5 w-2.5') ?></span>
                            Added to cart
                        </p>
                        <p class="mt-0.5 text-[10px] text-slate-400">Checkout inside WhatsApp</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================ Features ============================ -->
    <section id="features" class="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:px-8 lg:py-20">
        <div class="max-w-2xl">
            <p class="eyebrow">What you get</p>
            <h2 class="mt-2 h-section text-3xl sm:text-4xl">Everything a WhatsApp store needs</h2>
            <p class="mt-3 text-[15px] leading-relaxed text-slate-500">
                Four things <?= e($platformName) ?> does for every merchant — no add-ons, no setup wizard.
            </p>
        </div>

        <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            <?php
            $features = [
                [
                    'icon'  => 'whatsapp',
                    'title' => 'A sales buddy on WhatsApp',
                    'copy'  => 'It answers instantly, recommends from the live catalogue and keeps the conversation moving.',
                ],
                [
                    'icon'  => 'store',
                    'title' => 'Your own storefront',
                    'copy'  => 'A public catalogue with live stock and Naira prices, plus a one-tap WhatsApp link.',
                ],
                [
                    'icon'  => 'wallet',
                    'title' => 'Money that splits itself',
                    'copy'  => 'Paystack split settlement pays you directly and routes commission per settled order.',
                ],
                [
                    'icon'  => 'card',
                    'title' => 'Plans that grow with you',
                    'copy'  => 'Start free with up to ' . $freeLimit . ' products; Premium AI removes the cap.',
                ],
            ];
            foreach ($features as $feature): ?>
                <article class="panel group flex flex-col p-6 transition duration-300 hover:-translate-y-1 hover:border-brand-300 hover:shadow-lift">
                    <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-brand-50 text-brand-700 transition group-hover:bg-brand-600 group-hover:text-white">
                        <?= svg_icon($feature['icon'], 'h-5 w-5') ?>
                    </span>
                    <h3 class="mt-5 font-display text-[16px] font-semibold leading-snug tracking-tight text-gray-900"><?= e($feature['title']) ?></h3>
                    <p class="mt-2 text-[13.5px] leading-relaxed text-slate-500"><?= e($feature['copy']) ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- ============================ How it works ============================ -->
    <section id="how" class="relative overflow-hidden border-y border-gray-200 bg-white/70">
        <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:px-8 lg:py-20">
            <div class="max-w-2xl">
                <p class="eyebrow">How it works</p>
                <h2 class="mt-2 h-section text-3xl sm:text-4xl">Three steps from “hello” to paid</h2>
                <p class="mt-3 text-[15px] leading-relaxed text-slate-500">
                    No checkout pages to build, no abandoned carts. The conversation is the storefront.
                </p>
            </div>

            <ol class="mt-10 grid gap-5 md:grid-cols-3">
                <?php
                $steps = [
                    ['search', 'Discover a store', 'Search the marketplace, open a storefront and see real prices and live stock in Naira.'],
                    ['whatsapp', 'Chat with your buddy', 'It knows the catalogue, answers instantly and builds the cart right inside WhatsApp.'],
                    ['card', 'Pay with Paystack', 'A secure split-payment link settles the merchant instantly and the platform takes its cut automatically.'],
                ];
                foreach ($steps as $i => [$icon, $title, $copy]): ?>
                    <li class="panel relative overflow-hidden p-6">
                        <span class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-brand-500 via-brand-400 to-cyan-300" aria-hidden="true"></span>
                        <div class="flex items-center justify-between">
                            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-700"><?= svg_icon($icon, 'h-5 w-5') ?></span>
                            <span class="font-display text-3xl font-bold text-brand-100">0<?= $i + 1 ?></span>
                        </div>
                        <h3 class="mt-5 font-display text-base font-semibold tracking-tight text-gray-900"><?= e($title) ?></h3>
                        <p class="mt-2 text-[13.5px] leading-relaxed text-slate-500"><?= e($copy) ?></p>
                    </li>
                <?php endforeach; ?>
            </ol>
        </div>
    </section>

    <!-- ============================ Marketplace ============================ -->
    <section class="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:px-8 lg:py-20">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="eyebrow">Marketplace</p>
                <h2 class="mt-2 h-section text-3xl sm:text-4xl">Stores selling right now</h2>
            </div>
            <a href="<?= e(app_url('shop/marketplace.php')) ?>" class="btn-secondary">
                Browse all stores <?= svg_icon('arrow-right', 'h-4 w-4') ?>
            </a>
        </div>

        <?php if ($featuredStores === []): ?>
            <div class="panel mt-8 px-6 py-14 text-center">
                <span class="mx-auto block w-fit"><?= buddy_mark('h-12 w-12') ?></span>
                <h3 class="mt-4 font-display text-lg font-semibold text-gray-900">The marketplace is warming up</h3>
                <p class="mx-auto mt-2 max-w-sm text-sm leading-relaxed text-slate-500">
                    No stores are live yet. Open one and it appears here — catalogue, prices and AI buddy included.
                </p>
                <a href="<?= e(app_url('auth/register.php')) ?>" class="btn-primary mt-6">Open the first store</a>
            </div>
        <?php else: ?>
            <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <?php foreach ($featuredStores as $store): ?>
                    <?php
                    $wa = wa_link($store['whatsapp_display_phone'], 'Hi ' . $store['store_name'] . "! I'm browsing your store on " . $platformName . '.');
                    $productCount = (int) $store['product_count'];
                    ?>
                    <article class="panel flex flex-col overflow-hidden transition duration-300 hover:-translate-y-1 hover:border-brand-300 hover:shadow-lift">
                        <div class="flex items-center gap-3 border-b border-gray-100 px-5 py-4">
                            <?= store_badge($store, 'h-11 w-11 rounded-xl text-base') ?>
                            <div class="min-w-0">
                                <h3 class="truncate font-display text-[15px] font-semibold tracking-tight text-gray-900">
                                    <a href="<?= e(store_url($store)) ?>" class="hover:text-brand-600"><?= e($store['store_name']) ?></a>
                                </h3>
                                <p class="mt-0.5 flex items-center gap-1.5 text-[11px] font-medium <?= $store['plan_tier'] === 'PREMIUM_AI' ? 'text-brand-600' : 'text-slate-400' ?>">
                                    <?= svg_icon('sparkles', 'h-3 w-3') ?>
                                    <?= $store['plan_tier'] === 'PREMIUM_AI' ? 'Premium AI buddy' : 'Free plan' ?>
                                </p>
                            </div>
                        </div>
                        <div class="flex flex-1 flex-col p-5">
                            <p class="line-clamp-2 flex-1 text-[13px] leading-relaxed text-slate-500">
                                <?= e(truncate((string) ($store['ai_persona'] ?: 'Independent store on ' . $platformName . ', ready to help you shop on WhatsApp.'), 110)) ?>
                            </p>
                            <div class="mt-4 flex items-center justify-between border-t border-gray-100 pt-3.5 text-xs text-slate-500">
                                <span class="flex items-center gap-1.5"><?= svg_icon('box', 'h-3.5 w-3.5') ?> <?= $productCount ?> <?= $productCount === 1 ? 'product' : 'products' ?></span>
                                <?php if ($store['min_price'] !== null): ?>
                                    <span>from <span class="font-semibold text-gray-900"><?= e(naira((float) $store['min_price'])) ?></span></span>
                                <?php else: ?>
                                    <span>catalogue</span>
                                <?php endif; ?>
                            </div>
                            <div class="mt-4 flex gap-2">
                                <a href="<?= e(store_url($store)) ?>" class="btn-primary flex-1 !py-2 text-xs">Visit store</a>
                                <?php if ($wa !== null): ?>
                                    <a href="<?= e($wa) ?>" target="_blank" rel="noopener noreferrer" title="Chat with the AI sales buddy"
                                       class="btn-secondary !px-3 !py-2 text-brand-600">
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
    </section>

    <!-- ============================ Pricing ============================ -->
    <section id="pricing" class="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:px-8 lg:py-20">
        <div class="max-w-2xl">
            <p class="eyebrow">Pricing</p>
            <h2 class="mt-2 h-section text-3xl sm:text-4xl">Start free. Upgrade when the catalogue grows.</h2>
            <p class="mt-3 text-[15px] leading-relaxed text-slate-500">
                The platform only makes money when merchants get paid: a <?= e($commissionText) ?>% commission on each
                settled order, plus the optional Premium AI plan.
            </p>
        </div>

        <div class="mt-10 grid gap-5 md:grid-cols-2">
            <div class="panel p-7">
                <p class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-400">Starter</p>
                <p class="mt-3 font-display text-4xl font-bold tracking-tight text-gray-900">Free</p>
                <p class="mt-2 text-sm text-slate-500">Everything a new store needs to take its first WhatsApp order.</p>
                <ul class="mt-6 space-y-3 border-t border-gray-100 pt-5 text-sm text-slate-600">
                    <?php foreach ([
                        $freeLimit . ' product listings',
                        'AI sales buddy on WhatsApp',
                        'Public storefront page',
                        'Paystack split settlement',
                    ] as $perk): ?>
                        <li class="flex gap-2.5"><?= svg_icon('check', 'h-4 w-4 shrink-0 text-brand-600') ?> <?= e($perk) ?></li>
                    <?php endforeach; ?>
                </ul>
                <a href="<?= e(app_url('auth/register.php')) ?>" class="btn-secondary mt-7 w-full">Open a free store</a>
            </div>

            <div class="liquid-card relative p-7">
                <span class="absolute right-0 top-0 rounded-bl-xl bg-brand-600 px-3 py-1.5 text-[10px] font-bold uppercase tracking-wider text-white">Most popular</span>
                <p class="text-xs font-semibold uppercase tracking-[0.14em] text-brand-600">Premium AI</p>
                <p class="mt-3 font-display text-4xl font-bold tracking-tight text-gray-900">
                    <?= e(naira($price)) ?><span class="text-sm font-medium text-slate-500">/month</span>
                </p>
                <p class="mt-2 text-sm text-slate-500">For stores with a full inventory and no time for caps.</p>
                <ul class="mt-6 space-y-3 border-t border-brand-100 pt-5 text-sm text-slate-600">
                    <?php foreach ([
                        'Unlimited product listings',
                        'Priority AI with full catalogue context',
                        'WhatsApp alerts on every paid order',
                        'Automated 30-day Paystack billing',
                    ] as $perk): ?>
                        <li class="flex gap-2.5"><?= svg_icon('check', 'h-4 w-4 shrink-0 text-brand-600') ?> <?= e($perk) ?></li>
                    <?php endforeach; ?>
                </ul>
                <a href="<?= e(app_url('auth/register.php')) ?>" class="btn-primary mt-7 w-full">Start free, upgrade later</a>
            </div>
        </div>

        <p class="mt-6 text-center text-xs text-slate-400">
            Commission is deducted automatically at settlement — no charge on refunds or failed payments.
        </p>
    </section>

    <!-- ============================ Closing CTA ============================ -->
    <section id="sell" class="mx-auto max-w-6xl px-4 pb-2 sm:px-6 lg:px-8">
        <div class="footer-liquid relative overflow-hidden rounded-3xl px-7 py-10 sm:px-10">
            <div class="liquid-blob -right-20 -top-24 !h-72 !w-72 !opacity-40" aria-hidden="true"></div>
            <div class="relative flex flex-col items-start justify-between gap-6 sm:flex-row sm:items-center">
                <div>
                    <h2 class="max-w-lg font-display text-2xl font-bold leading-tight tracking-[-0.02em] text-white sm:text-3xl">
                        You bring the products. Your buddy does the waiting.
                    </h2>
                    <p class="mt-2 max-w-xl text-sm leading-relaxed text-blue-100/70">
                        Free plan, no card required. Connect WhatsApp, upload the catalogue and let <?= e($platformName) ?>
                        handle discovery, questions and checkout.
                    </p>
                </div>
                <div class="flex shrink-0 flex-wrap gap-3">
                    <a href="<?= e(app_url('auth/register.php')) ?>" class="btn-primary !px-5 !py-3 text-[15px]">
                        Start selling free <?= svg_icon('arrow-right', 'h-4 w-4') ?>
                    </a>
                    <a href="<?= e(app_url('auth/login.php')) ?>" class="btn-secondary !border-white/25 !bg-transparent !px-5 !py-3 text-[15px] !text-white hover:!bg-white/10">
                        Sign in
                    </a>
                </div>
            </div>
        </div>
    </section>
</main>
<?php require __DIR__ . '/partials/footer.php'; ?>
