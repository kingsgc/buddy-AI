<?php
declare(strict_types=1);

require __DIR__ . '/../app/config.php';

if (current_vendor() !== null) {
    redirect(app_url('user/index.php'));
}

$errors = [];
$form = ['store_name' => '', 'email' => ''];

$freeLimit = (int) setting('free_product_limit', '10');
$price = subscription_price();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verify_csrf();

    $form['store_name'] = trim((string) ($_POST['store_name'] ?? ''));
    $form['email'] = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['password_confirm'] ?? '');

    if (mb_strlen($form['store_name']) < 2 || mb_strlen($form['store_name']) > 160) {
        $errors[] = 'Store name must be between 2 and 160 characters.';
    }
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }
    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }

    if ($errors === []) {
        try {
            $baseSlug = slugify($form['store_name']) ?: 'store';
            $slug = $baseSlug;
            $counter = 1;
            while (true) {
                $cStmt = db()->prepare('SELECT id FROM vendors WHERE slug = ? LIMIT 1');
                $cStmt->execute([$slug]);
                if (!$cStmt->fetch()) {
                    break;
                }
                $counter++;
                $slug = $baseSlug . '-' . $counter;
            }

            $stmt = db()->prepare(
                "INSERT INTO vendors (store_name, slug, owner_email, password_hash, subscription_status, plan_tier)
                 VALUES (?, ?, ?, ?, 'ACTIVE', 'FREE')"
            );
            $stmt->execute([
                $form['store_name'],
                $slug,
                $form['email'],
                password_hash($password, PASSWORD_DEFAULT),
            ]);

            session_regenerate_id(true);
            $_SESSION['vendor_id'] = (int) db()->lastInsertId();
            unset($_SESSION['csrf_token']);
            flash('success', 'Your store is live. Add your first product or connect WhatsApp in settings.');
            redirect(app_url('user/index.php'));
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $errors[] = 'An account with that email already exists. Try signing in.';
            } else {
                log_event('auth', 'Registration failed: ' . $e->getMessage());
                $errors[] = 'We couldn’t create your store right now. Please try again.';
            }
        }
    }
}

$pageTitle = 'Open a store — ' . setting('platform_name', 'Buddy');
require __DIR__ . '/../partials/head.php';
?>
<main class="mx-auto grid min-h-[calc(100vh-4rem)] max-w-6xl items-center gap-12 px-4 py-12 sm:px-6 lg:grid-cols-[1.05fr_0.95fr] lg:px-8">
    <section class="fade-up order-2 mx-auto w-full max-w-md lg:order-1">
        <div class="panel p-7 sm:p-8">
            <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-brand-600 text-white shadow-card">
                <?= svg_icon('store', 'h-5 w-5') ?>
            </span>
            <h1 class="mt-5 font-display text-2xl font-bold tracking-tight text-gray-900">Open your store</h1>
            <p class="mt-1.5 text-sm text-slate-500">
                Free forever with up to <?= $freeLimit ?> products. Upgrade to Premium AI for unlimited listings.
            </p>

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
                    <label for="store_name" class="label">Store name</label>
                    <input id="store_name" name="store_name" type="text" required maxlength="160"
                           value="<?= e($form['store_name']) ?>" placeholder="Amara’s Closet" class="field">
                </div>
                <div>
                    <label for="email" class="label">Store email</label>
                    <input id="email" name="email" type="email" autocomplete="email" required
                           value="<?= e($form['email']) ?>" placeholder="you@store.com" class="field">
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="password" class="label">Password</label>
                        <input id="password" name="password" type="password" autocomplete="new-password" required minlength="8"
                               placeholder="At least 8 characters" class="field">
                    </div>
                    <div>
                        <label for="password_confirm" class="label">Confirm</label>
                        <input id="password_confirm" name="password_confirm" type="password" autocomplete="new-password" required
                               placeholder="Repeat password" class="field">
                    </div>
                </div>

                <button type="submit" class="btn-primary w-full justify-center py-3">
                    Create my store <?= svg_icon('arrow-right', 'h-4 w-4') ?>
                </button>
                <p class="text-center text-[11px] leading-relaxed text-slate-400">
                    By continuing you agree to <?= e(setting('platform_name', 'Buddy')) ?>’s merchant terms and
                    the <?= e(rtrim(rtrim(number_format(commission_rate(), 2, '.', ''), '0'), '.')) ?>% platform commission on settled orders.
                </p>
            </form>

            <p class="mt-6 border-t border-gray-100 pt-5 text-center text-sm text-slate-500">
                Already selling?
                <a href="<?= e(app_url('auth/login.php')) ?>" class="font-semibold text-brand-600 hover:text-brand-700">Sign in</a>
            </p>
        </div>
    </section>

    <section class="fade-up order-1 hidden lg:order-2 lg:block">
        <span class="chip chip-active"><?= svg_icon('sparkles', 'h-3.5 w-3.5') ?> Free to start</span>
        <h2 class="mt-6 h-section text-4xl leading-[1.1]">
            Set up once.<br>
            <span class="block text-brand-600">Sell on autopilot.</span>
        </h2>
        <p class="mt-4 max-w-md text-sm leading-relaxed text-slate-500">
            Connect your WhatsApp Business number, upload products and the AI takes over the conversation —
            answering questions, building carts and sending secure payment links.
        </p>

        <div class="mt-8 grid gap-3 sm:grid-cols-2">
            <div class="panel-soft p-4">
                <p class="text-xs text-slate-500">Starter</p>
                <p class="mt-1 font-display text-2xl font-bold text-gray-900">Free</p>
                <p class="mt-1 text-xs font-medium text-brand-700">Up to <?= $freeLimit ?> products</p>
            </div>
            <div class="panel-soft border-brand-200 p-4">
                <p class="text-xs text-slate-500">Premium AI</p>
                <p class="mt-1 font-display text-2xl font-bold text-gray-900"><?= e(naira($price)) ?><span class="text-xs font-normal text-slate-400">/mo</span></p>
                <p class="mt-1 text-xs font-medium text-brand-700">Unlimited catalogue</p>
            </div>
        </div>

        <ul class="mt-7 space-y-3 text-sm text-slate-600">
            <li class="flex items-start gap-2.5"><span class="mt-0.5 text-brand-600"><?= svg_icon('check', 'h-4 w-4') ?></span> AI sales rep trained on your catalogue</li>
            <li class="flex items-start gap-2.5"><span class="mt-0.5 text-brand-600"><?= svg_icon('check', 'h-4 w-4') ?></span> Paystack split payouts straight to your account</li>
            <li class="flex items-start gap-2.5"><span class="mt-0.5 text-brand-600"><?= svg_icon('check', 'h-4 w-4') ?></span> Order and payment alerts on WhatsApp</li>
        </ul>
    </section>
</main>
<?php require __DIR__ . '/../partials/footer.php'; ?>
