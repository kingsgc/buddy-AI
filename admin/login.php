<?php
declare(strict_types=1);

require __DIR__ . '/../app/config.php';

$platformName = setting('platform_name', 'Buddy');

/* Already signed in? */
if (current_admin() !== null) {
    redirect(app_url('admin/index.php'));
}

$errors = [];
$email = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'admin_login') {
    verify_csrf();
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    $stmt = db()->prepare('SELECT * FROM admins WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $row = $stmt->fetch();

    if ($row && password_verify($password, (string) $row['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int) $row['id'];
        db()->prepare('UPDATE admins SET last_login_at = NOW() WHERE id = ?')->execute([(int) $row['id']]);
        unset($_SESSION['csrf_token']);
        flash('success', 'Signed in as ' . $row['name'] . '.');
        redirect(app_url('admin/index.php'));
    }

    usleep(500000);
    log_event('auth', 'Failed admin login', ['email' => $email, 'ip' => $_SERVER['REMOTE_ADDR'] ?? '']);
    $errors[] = 'Invalid administrator credentials.';
}

$hideNav = true;
$hideFooter = true;
$pageTitle = 'Admin sign in — ' . $platformName;
require __DIR__ . '/../partials/head.php';
?>
<main class="mx-auto flex min-h-screen max-w-md flex-col justify-center px-4 py-12 sm:px-6">
    <div class="panel fade-up p-7 shadow-lift sm:p-8">
        <div class="flex items-center gap-3">
            <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-brand-600 text-white shadow-card">
                <?= svg_icon('shield', 'h-5 w-5') ?>
            </span>
            <div>
                <h1 class="font-display text-xl font-bold tracking-tight text-gray-900">Admin sign in</h1>
                <p class="text-xs text-slate-500"><?= e($platformName) ?> control room</p>
            </div>
        </div>

        <?php if ($errors !== []): ?>
            <div class="mt-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                <?php foreach ($errors as $error): ?><p><?= e($error) ?></p><?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="post" class="mt-6 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="admin_login">
            <div>
                <label for="email" class="label">Admin email</label>
                <input id="email" name="email" type="email" autocomplete="username" required value="<?= e($email) ?>"
                       placeholder="admin@<?= e(strtolower(preg_replace('/[^a-z0-9]/i', '', $platformName))) ?>.test" class="field">
            </div>
            <div>
                <label for="password" class="label">Password</label>
                <input id="password" name="password" type="password" autocomplete="current-password" required placeholder="••••••••" class="field">
            </div>
            <button type="submit" class="btn-primary w-full justify-center py-3">
                <?= svg_icon('key', 'h-4 w-4') ?> Enter control room
            </button>
        </form>

        <p class="mt-6 flex items-start gap-2 border-t border-gray-100 pt-5 text-[11px] leading-relaxed text-slate-500">
            <span class="mt-0.5 shrink-0 text-slate-400"><?= svg_icon('shield', 'h-4 w-4') ?></span>
            Protected by password hashing, CSRF tokens and signature-verified webhooks. All admin actions are logged.
        </p>
    </div>

    <div class="mx-auto mt-6 flex items-center gap-4 text-xs text-slate-500">
        <a href="<?= e(app_url('index.php')) ?>" class="inline-flex items-center gap-1.5 transition hover:text-brand-700">
            <?= svg_icon('arrow-left', 'h-3.5 w-3.5') ?> Back to marketplace
        </a>
        <span class="h-3 w-px bg-gray-300"></span>
        <a href="<?= e(app_url('auth/login.php')) ?>" class="transition hover:text-brand-700">Merchant sign in</a>
    </div>
</main>
<?php require __DIR__ . '/../partials/footer.php'; ?>
