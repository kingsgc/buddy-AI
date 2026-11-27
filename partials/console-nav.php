<?php
/**
 * Console chrome for the /admin and /user areas.
 *
 * Expects:
 *   $area   string  'admin' or 'user'
 *   $active string  key of the current page
 *   $vendor array   (user area) the signed-in vendor row
 *   $admin  array   (admin area) the signed-in admin row
 *
 * Renders topbar + mobile drawer + fixed sidebar, then opens <main>.
 * Pages must close with </main></div> before including partials/footer.php.
 */
$area = $area ?? 'admin';
$active = $active ?? 'overview';
$consoleVendor = $vendor ?? null;
$consoleAdmin = $admin ?? current_admin();

$menus = [
    'admin' => [
        'overview'  => ['chart',    'Overview',         'admin/index.php'],
        'merchants' => ['users',    'Merchants',        'admin/merchants.php'],
        'orders'    => ['package',  'Orders & Splits',  'admin/orders.php'],
        'analytics' => ['bolt',     'Vendor analytics', 'admin/analytics.php'],
        'settings'  => ['key',      'Platform config',  'admin/settings.php'],
    ],
    'user' => [
        'overview'     => ['chart',     'Dashboard',     'user/index.php'],
        'products'     => ['box',       'Products',      'user/products.php'],
        'orders'       => ['package',   'Orders',        'user/orders.php'],
        'settings'     => ['settings',  'Store settings','user/settings.php'],
        'subscription' => ['card',      'Subscription',  'user/subscription.php'],
    ],
];
$menu = $menus[$area] ?? $menus['admin'];
$areaLabel = $area === 'admin' ? 'Super admin' : 'Merchant console';
$areaHome = $area === 'admin' ? 'admin/index.php' : 'user/index.php';

$renderMenu = static function (array $menu, string $active, string $context) use ($area, $consoleVendor, $consoleAdmin): string {
    $html = '<div class="space-y-1">';
    foreach ($menu as $key => [$icon, $label, $href]) {
        $html .= '<a href="' . e(app_url($href)) . '"'
            . ' class="side-link' . ($key === $active ? ' is-active' : '') . '">'
            . svg_icon($icon, 'h-4 w-4 shrink-0') . '<span>' . e($label) . '</span></a>';
    }
    $html .= '</div>';

    $extras = '';
    if ($area === 'user' && $consoleAdmin !== null) {
        $extras .= '<a href="' . e(app_url('admin/index.php')) . '"'
            . ' class="side-link"><span class="text-brand-500">' . svg_icon('shield', 'h-4 w-4 shrink-0') . '</span><span>Admin console</span></a>';
    }
    if ($context === 'sidebar' && $area === 'user' && $consoleVendor !== null) {
        $extras .= '<a href="' . e(store_url($consoleVendor)) . '" target="_blank"'
            . ' class="side-link">' . svg_icon('external', 'h-4 w-4 shrink-0') . '<span>View public store</span></a>';
    }
    if ($extras !== '') {
        $html .= '<div class="mt-4 border-t border-gray-200 pt-3">' . $extras . '</div>';
    }
    return $html;
};
?>
<header class="sticky top-0 z-40 border-b border-gray-200 bg-white/90 backdrop-blur">
    <div class="flex h-14 items-center justify-between gap-4 px-4 sm:px-6">
        <div class="flex min-w-0 items-center gap-3">
            <button type="button" data-drawer-open="console-nav" aria-label="Open navigation"
                    class="icon-btn lg:hidden">
                <?= svg_icon('menu', 'h-5 w-5') ?>
            </button>
            <a href="<?= e(app_url($areaHome)) ?>" class="flex shrink-0 items-center gap-2.5">
                <?= buddy_mark('h-8 w-8 shrink-0') ?>
                <span class="hidden font-display text-sm font-bold tracking-tight text-gray-900 sm:block"><?= e($platformName ?? setting('platform_name', 'Buddy')) ?></span>
            </a>
            <span class="hidden h-5 w-px bg-gray-200 sm:block"></span>
            <span class="hidden rounded-full <?= $area === 'admin' ? 'bg-brand-50 text-brand-700' : 'bg-purple-50 text-purple-700' ?> px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider sm:block"><?= e($areaLabel) ?></span>
            <?php if ($area === 'user' && $consoleVendor !== null): ?>
                <span class="min-w-0 truncate text-sm font-semibold text-gray-900"><?= e((string) $consoleVendor['store_name']) ?></span>
            <?php endif; ?>
        </div>

        <div class="flex items-center gap-2">
            <a href="<?= e(app_url('shop/marketplace.php')) ?>" class="btn-secondary hidden !px-3 !py-1.5 text-xs md:inline-flex">
                <?= svg_icon('external', 'h-4 w-4') ?> Marketplace
            </a>
            <?php if ($area === 'admin' && $consoleAdmin !== null): ?>
                <div class="hidden text-right lg:block">
                    <p class="text-xs font-semibold text-gray-900"><?= e((string) $consoleAdmin['name']) ?></p>
                    <p class="text-[10px] text-slate-400"><?= e((string) $consoleAdmin['email']) ?></p>
                </div>
            <?php endif; ?>
            <?php if ($area === 'user' && $consoleVendor !== null): ?>
                <a href="<?= e(store_url($consoleVendor)) ?>" target="_blank" class="btn-secondary hidden !px-3 !py-1.5 text-xs sm:inline-flex">
                    <?= svg_icon('external', 'h-4 w-4') ?> View store
                </a>
            <?php endif; ?>
            <button type="button" data-theme-toggle onclick="toggleTheme()" aria-label="Switch to dark mode" class="icon-btn">
                <?= svg_icon('moon', 'ti-moon h-[18px] w-[18px]') ?>
                <?= svg_icon('sun', 'ti-sun h-[18px] w-[18px]') ?>
            </button>
            <form method="post" action="<?= e(app_url('auth/logout.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="scope" value="<?= $area === 'admin' ? 'admin' : 'vendor' ?>">
                <button type="submit" class="icon-btn" title="Sign out" aria-label="Sign out">
                    <?= svg_icon('logout', 'h-[18px] w-[18px]') ?>
                </button>
            </form>
        </div>
    </div>
</header>

<!-- Mobile drawer -->
<div data-drawer="console-nav" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-gray-900/50 backdrop-blur-sm" data-drawer-close></div>
    <div class="absolute left-0 top-0 flex h-full w-[82%] max-w-xs flex-col bg-white shadow-2xl">
        <div class="flex h-14 items-center justify-between border-b border-gray-200 px-4">
            <span class="flex items-center gap-2.5">
                <?= buddy_mark('h-8 w-8 shrink-0') ?>
                <span class="font-display text-sm font-bold text-gray-900"><?= e($areaLabel) ?></span>
            </span>
            <button type="button" data-drawer-close aria-label="Close navigation" class="icon-btn">✕</button>
        </div>
        <nav class="flex-1 space-y-1 overflow-y-auto p-3">
            <?= $renderMenu($menu, $active, 'drawer') ?>
        </nav>
        <div class="border-t border-gray-200 p-3">
            <a href="<?= e(app_url('index.php')) ?>" class="side-link">
                <?= svg_icon('arrow-left', 'h-4 w-4 shrink-0') ?> Back to site
            </a>
        </div>
    </div>
</div>

<!-- Fixed sidebar -->
<aside class="fixed bottom-0 left-0 top-14 z-30 hidden w-[248px] flex-col overflow-y-auto border-r border-gray-200 bg-white lg:flex">
    <nav class="flex-1 p-3">
        <?= $renderMenu($menu, $active, 'sidebar') ?>
    </nav>
    <div class="border-t border-gray-200 p-3">
        <div class="rounded-xl border border-gray-200 bg-gray-50 p-4">
            <p class="text-[11px] font-bold uppercase tracking-[0.12em] text-slate-400">Need help?</p>
            <p class="mt-2 text-xs leading-relaxed text-slate-500">
                <?= $area === 'admin'
                    ? 'Configuration guide and webhook setup are documented in README.md.'
                    : 'Message platform support for onboarding or billing questions.' ?>
            </p>
            <?php if ($area !== 'admin' && trim((string) setting('support_whatsapp', '')) !== ''): ?>
                <a href="<?= e(wa_link(setting('support_whatsapp'), 'Hi ' . ($platformName ?? setting('platform_name', 'Buddy')) . ' support, I need help.') ?? '#') ?>"
                   target="_blank" rel="noopener noreferrer" class="btn-secondary mt-3 w-full justify-center !py-2 text-xs">
                    <?= svg_icon('whatsapp', 'h-4 w-4') ?> Contact support
                </a>
            <?php endif; ?>
        </div>
        <a href="<?= e(app_url('index.php')) ?>" class="side-link mt-2">
            <?= svg_icon('arrow-left', 'h-4 w-4 shrink-0') ?> Back to site
        </a>
    </div>
</aside>

<div class="lg:pl-[248px]">
    <main class="min-w-0 px-4 py-6 sm:px-6 lg:px-8">