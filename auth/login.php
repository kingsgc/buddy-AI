<?php
declare(strict_types=1);

require __DIR__ . '/../app/config.php';

if (current_vendor() !== null) {
    redirect(app_url('user/index.php'));
}

$errors = [];
$email = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verify_csrf();

    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $errors[] = 'Enter your store email and password.';
    } else {
        $stmt = db()->prepare('SELECT * FROM vendors WHERE owner_email = ? LIMIT 1');
        $stmt->execute([$email]);
        $vendor = $stmt->fetch();

        if ($vendor && password_verify($password, (string) $vendor['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['vendor_id'] = (int) $vendor['id'];
            unset($_SESSION['csrf_token']);
            flash('success', 'Welcome back, ' . $vendor['store_name'] . '.');
            redirect(app_url('user/index.php'));
        }

        usleep(400000);
        log_event('auth', 'Failed vendor login', ['email' => $email, 'ip' => $_SERVER['REMOTE_ADDR'] ?? '']);
        $errors[] = 'Those credentials don’t match our records.';
    }
}

$pageTitle = 'Merchant sign in — ' . setting('platform_name', 'Buddy');
require __DIR__ . '/../partials/head.php';
?>
<main class="mx-auto grid min-h-[calc(100vh-4rem)] max-w-6xl items-center gap-12 px-4 py-12 sm:px-6 lg:grid-cols-2 lg:px-8">
    <section class="fade-up hidden lg:block">
        <span class="chip chip-active"><?= svg_icon('store', 'h-3.5 w-3.5') ?> Merchant console</span>
        <h1 class="mt-6 h-section text-4xl leading-[1.08]">
            Your shop floor,<br>
            <span class="text-brand-600">open 24/7.</span>
        </h1>
        <p class="mt-4 max-w-md text-sm leading-relaxed text-slate-500">
            Sign in to manage products, tune your AI sales rep and watch orders settle through Paystack — all from one place.
        </p>

        <div class="mt-9 space-y-3">
            <?php
            $highlights = [
                ['box', 'Product catalogue', 'Add, price and retire products in seconds.'],
                ['sparkles', 'AI persona', 'Give your sales rep a voice your customers trust.'],
                ['wallet', 'Split settlements', 'Commission is deducted automatically at payment.'],
            ];
            foreach ($highlights as [$icon, $title, $copy]): ?>
                <div class="panel-soft flex items-start gap-3 p-4">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-700"><?= svg_icon($icon, 'h-4 w-4') ?></span>
                    <div>
                        <p class="text-sm font-semibold text-gray-900"><?= e($title) ?></p>
                        <p class="mt-0.5 text-xs leading-relaxed text-slate-500"><?= e($copy) ?></p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="fade-up panel mx-auto w-full max-w-md p-7 sm:p-8">
        <div class="flex items-center gap-3">
            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-700"><?= svg_icon('key', 'h-5 w-5') ?></span>
            <div>
                <h2 class="font-display text-lg font-bold text-gray-900">Merchant sign in</h2>
                <p class="text-xs text-slate-500">Manage your WhatsApp storefront</p>
            </div>
        </div>

        <?php if ($errors !== []): ?>
            <div class="mt-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                <?php foreach ($errors as $error): ?>
                    <p><?= e($error) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="post" class="mt-6 space-y-4">
            <?= csrf_field() ?>
            <div>
                <label for="email" class="label">Store email</label>
                <input id="email" name="email" type="email" autocomplete="email" required
                       value="<?= e($email) ?>" placeholder="you@store.com" class="field">
            </div>
            <div>
                <div class="flex items-center justify-between">
                    <label for="password" class="label">Password</label>
                    <span class="text-[11px] text-slate-400">Case sensitive</span>
                </div>
                <input id="password" name="password" type="password" autocomplete="current-password" required
                       placeholder="••••••••" class="field">
            </div>

            <button type="submit" class="btn-primary w-full justify-center py-3">
                Sign in <?= svg_icon('arrow-right', 'h-4 w-4') ?>
            </button>
        </form>

        <p class="mt-6 border-t border-gray-100 pt-5 text-center text-sm text-slate-500">
            New to <?= e(setting('platform_name', 'Buddy')) ?>?
            <a href="<?= e(app_url('auth/register.php')) ?>" class="font-semibold text-brand-600 hover:text-brand-700">Create a free store</a>
        </p>
    </section>
</main>
<?php require __DIR__ . '/../partials/footer.php'; ?>