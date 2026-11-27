<?php
$hideFooter = $hideFooter ?? false;
$platformName = setting('platform_name', 'Buddy');
$supportPhone = setting('support_whatsapp', '');
$footerVendor = current_vendor();
?>
<?php if (!$hideFooter): ?>
    <footer class="footer-liquid mt-20 border-t border-white/10">
        <div class="mx-auto grid max-w-6xl gap-10 px-4 py-14 sm:px-6 md:grid-cols-[1.5fr_1fr_1fr_1fr] lg:px-8">
            <div>
                <div class="flex items-center gap-2.5">
                    <?= buddy_mark('h-9 w-9 shrink-0') ?>
                    <span class="font-display text-base font-bold tracking-tight text-white"><?= e($platformName) ?></span>
                </div>
                <p class="mt-4 max-w-xs text-sm leading-relaxed text-blue-100/70">
                    WhatsApp storefronts with a friendly AI sales buddy. It answers customers, recommends products
                    and collects payment — while the store sleeps.
                </p>
                <?php if ($supportPhone !== ''): ?>
                    <a href="<?= e(wa_link($supportPhone, 'Hello ' . $platformName . ' support!') ?? '#') ?>" class="mt-5 inline-flex items-center gap-2 text-sm font-medium text-blue-200 hover:text-white">
                        <?= svg_icon('whatsapp', 'h-4 w-4') ?> Chat with support
                    </a>
                <?php endif; ?>
            </div>
            <div>
                <h3 class="text-xs font-semibold uppercase tracking-[0.14em] text-white">Product</h3>
                <ul class="mt-4 space-y-2.5 text-sm text-blue-100/70">
                    <li><a href="<?= e(app_url('shop/marketplace.php')) ?>" class="transition hover:text-white">Browse stores</a></li>
                    <li><a href="<?= e(app_url('index.php#features')) ?>" class="transition hover:text-white">Features</a></li>
                    <li><a href="<?= e(app_url('index.php#how')) ?>" class="transition hover:text-white">How it works</a></li>
                    <li><a href="<?= e(app_url('index.php#pricing')) ?>" class="transition hover:text-white">Pricing</a></li>
                </ul>
            </div>
            <div>
                <h3 class="text-xs font-semibold uppercase tracking-[0.14em] text-white">Merchants</h3>
                <ul class="mt-4 space-y-2.5 text-sm text-blue-100/70">
                    <li><a href="<?= e(app_url('auth/register.php')) ?>" class="transition hover:text-white">Create a free store</a></li>
                    <li><a href="<?= e(app_url('auth/login.php')) ?>" class="transition hover:text-white">Merchant sign in</a></li>
                    <?php if ($footerVendor !== null): ?>
                        <li><a href="<?= e(app_url('user/index.php')) ?>" class="transition hover:text-white">Merchant console</a></li>
                        <li><a href="<?= e(app_url('user/subscription.php')) ?>" class="transition hover:text-white">Subscription</a></li>
                    <?php else: ?>
                        <li><a href="<?= e(app_url('user/subscription.php')) ?>" class="transition hover:text-white">Plans &amp; pricing</a></li>
                    <?php endif; ?>
                </ul>
            </div>
            <div>
                <h3 class="text-xs font-semibold uppercase tracking-[0.14em] text-white">Platform</h3>
                <ul class="mt-4 space-y-2.5 text-sm text-blue-100/70">
                    <li><a href="<?= e(app_url('admin/login.php')) ?>" class="transition hover:text-white">Admin sign in</a></li>
                    <li><a href="<?= e($footerVendor !== null ? store_url($footerVendor) : app_url('shop/marketplace.php')) ?>" class="transition hover:text-white">Browse live stores</a></li>
                    <li><span class="text-blue-200/50">Automated settlement</span></li>
                    <li><span class="text-blue-200/50">WhatsApp Cloud API</span></li>
                </ul>
            </div>
        </div>
        <div class="border-t border-white/10">
            <div class="mx-auto flex max-w-6xl flex-col gap-2 px-4 py-6 text-xs text-blue-200/60 sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
                <p>&copy; <?= date('Y') ?> <?= e($platformName) ?>. All rights reserved.</p>
                <p class="flex items-center gap-1.5">
                    <?= svg_icon('shield', 'h-3.5 w-3.5 text-brand-300') ?>
                    Bank-Grade Paystack Security · Verified WhatsApp Storefronts · Instant Automated Settlement
                </p>
            </div>
        </div>
    </footer>
<?php endif; ?>

<script>
    (function () {
        /* ---- Drawers (public nav + console sidebars) ---- */
        function closeDrawer(drawer) {
            drawer.classList.add('hidden');
            document.body.style.overflow = '';
        }
        function openDrawer(drawer) {
            drawer.classList.remove('hidden');
            document.body.style.overflow = 'hidden';
            var focusable = drawer.querySelector('[data-drawer-close], a, button, input');
            if (focusable) { focusable.focus(); }
        }
        document.querySelectorAll('[data-drawer-open]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var drawer = document.querySelector('[data-drawer="' + btn.getAttribute('data-drawer-open') + '"]');
                if (drawer) { openDrawer(drawer); }
            });
        });
        document.querySelectorAll('[data-drawer]').forEach(function (drawer) {
            drawer.querySelectorAll('[data-drawer-close]').forEach(function (el) {
                el.addEventListener('click', function () { closeDrawer(drawer); });
            });
            drawer.querySelectorAll('a').forEach(function (link) {
                link.addEventListener('click', function () { closeDrawer(drawer); });
            });
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                document.querySelectorAll('[data-drawer]').forEach(function (drawer) {
                    if (!drawer.classList.contains('hidden')) { closeDrawer(drawer); }
                });
            }
        });

        /* ---- Flash messages ---- */
        var stack = document.getElementById('flash-stack');
        if (stack) {
            setTimeout(function () {
                stack.querySelectorAll('.flash-item').forEach(function (el) {
                    el.style.transition = 'opacity .4s, transform .4s';
                    el.style.opacity = '0';
                    el.style.transform = 'translateY(-6px)';
                    setTimeout(function () { el.remove(); }, 420);
                });
            }, 7000);
        }
    })();
</script>
</body>
</html>
