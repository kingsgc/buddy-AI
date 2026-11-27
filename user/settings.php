<?php
declare(strict_types=1);

require __DIR__ . '/../app/config.php';

$vendor = require_vendor();
$platformName = setting('platform_name', 'Buddy');

/* ---------------------------------------------------------------------------
 |  Actions
 ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $vendorId = (int) $vendor['id'];

    if ($action === 'update_settings') {
        $storeName = trim((string) ($_POST['store_name'] ?? ''));
        $displayPhone = trim((string) ($_POST['whatsapp_display_phone'] ?? ''));
        $phoneId = trim((string) ($_POST['whatsapp_phone_id'] ?? ''));
        $subaccount = trim((string) ($_POST['paystack_subaccount_code'] ?? ''));
        $persona = trim((string) ($_POST['ai_persona'] ?? ''));

        $errors = [];
        if (mb_strlen($storeName) < 2 || mb_strlen($storeName) > 160) {
            $errors[] = 'Store name must be 2–160 characters.';
        }
        if ($displayPhone !== '' && !preg_match('/^\+?[0-9]{7,15}$/', $displayPhone)) {
            $errors[] = 'WhatsApp number must be digits in international format (e.g. 2348012345678).';
        }
        if ($phoneId !== '' && !preg_match('/^[A-Za-z0-9_-]{1,64}$/', $phoneId)) {
            $errors[] = 'Phone Number ID format looks invalid.';
        }
        if ($subaccount !== '' && !preg_match('/^ACCT_[A-Za-z0-9]+$/', $subaccount)) {
            $errors[] = 'Paystack subaccount codes start with ACCT_.';
        }
        if (mb_strlen($persona) > 1200) {
            $errors[] = 'AI persona must be under 1,200 characters.';
        }

        if ($errors !== []) {
            flash('error', implode(' ', $errors));
            redirect(app_url('user/settings.php'));
        }

        // Generate / update slug if changed or missing
        $currentSlug = trim((string) ($vendor['slug'] ?? ''));
        if ($currentSlug === '' || $storeName !== (string) $vendor['store_name']) {
            $baseSlug = slugify($storeName) ?: ('store-' . $vendorId);
            $slugCandidate = $baseSlug;
            $counter = 1;
            while (true) {
                $cStmt = db()->prepare('SELECT id FROM vendors WHERE slug = ? AND id != ? LIMIT 1');
                $cStmt->execute([$slugCandidate, $vendorId]);
                if (!$cStmt->fetch()) {
                    break;
                }
                $counter++;
                $slugCandidate = $baseSlug . '-' . $counter;
            }
            $newSlug = $slugCandidate;
        } else {
            $newSlug = $currentSlug;
        }

        $sql = 'UPDATE vendors
                SET store_name = ?, slug = ?, whatsapp_display_phone = ?, whatsapp_phone_id = ?,
                    paystack_subaccount_code = ?, ai_persona = ?
                WHERE id = ?';
        $params = [
            $storeName,
            $newSlug,
            $displayPhone !== '' ? preg_replace('/\D+/', '', $displayPhone) : null,
            $phoneId !== '' ? $phoneId : null,
            $subaccount !== '' ? $subaccount : null,
            $persona !== '' ? $persona : null,
            $vendorId,
        ];

        try {
            db()->prepare($sql)->execute($params);
            flash('success', 'Store settings saved successfully.');
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                flash('error', 'That WhatsApp Phone Number ID is already linked to another store.');
            } else {
                log_event('vendor', 'Settings update failed: ' . $e->getMessage(), ['vendor_id' => $vendorId]);
                flash('error', 'We couldn’t save those settings right now.');
            }
        }

        redirect(app_url('user/settings.php'));
    }

    if ($action === 'disconnect_whatsapp') {
        try {
            db()->prepare('UPDATE vendors SET whatsapp_phone_id = NULL, whatsapp_waba_id = NULL, whatsapp_token = NULL WHERE id = ?')
                ->execute([$vendorId]);
            flash('success', 'WhatsApp account disconnected.');
        } catch (Throwable $e) {
            flash('error', 'Could not disconnect WhatsApp.');
        }
        redirect(app_url('user/settings.php'));
    }

    redirect(app_url('user/index.php'));
}

/* ---------------------------------------------------------------------------
 |  Data
 ------------------------------------------------------------------------- */
$vendor = current_vendor(true) ?? $vendor;
$entitlement = vendor_entitlement($vendor);
$phoneConnected = trim((string) ($vendor['whatsapp_phone_id'] ?? '')) !== '';
$displayPhoneSet = trim((string) ($vendor['whatsapp_display_phone'] ?? '')) !== '';
$subaccountConnected = trim((string) ($vendor['paystack_subaccount_code'] ?? '')) !== '';

$metaAppId = trim((string) setting('meta_app_id', ''));
$metaConfigId = trim((string) setting('meta_config_id', ''));
$hasEmbeddedSignup = $metaAppId !== '';

$checklist = [
    ['AI plan active', $entitlement['active'], $entitlement['active'] ? 'Subscription in good standing' : $entitlement['reason']],
    ['WhatsApp connection', $phoneConnected || $displayPhoneSet, $phoneConnected ? 'Live & receiving customer messages' : ($displayPhoneSet ? 'Number saved (direct chat enabled)' : 'Connect via WhatsApp below')],
    ['Paystack subaccount', $subaccountConnected, 'Required for split settlement'],
];

$area = 'user';
$active = 'settings';
$pageTitle = 'Store settings — ' . $vendor['store_name'];
$hideNav = true;
$hideFooter = true;
require __DIR__ . '/../partials/head.php';
require __DIR__ . '/../partials/console-nav.php';
?>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="eyebrow">Configuration</p>
            <h1 class="mt-1.5 h-section text-2xl sm:text-3xl">Store settings</h1>
            <p class="mt-1.5 text-sm text-slate-500">Store identity, seamless WhatsApp connection and Paystack settlement.</p>
        </div>
        <a href="<?= e(store_url($vendor)) ?>" target="_blank" class="btn-secondary text-xs">
            <?= svg_icon('external', 'h-4 w-4') ?> Preview store
        </a>
    </div>

    <div class="mt-6 grid items-start gap-6 lg:grid-cols-[1fr_320px]">
        <div class="space-y-6">

            <!-- 1. WhatsApp Connection Panel (Embedded Signup + One-Click Connect) -->
            <section class="panel overflow-hidden border-2 <?= $phoneConnected ? 'border-brand-200' : 'border-gray-200' ?> p-6">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span class="flex h-10 w-10 items-center justify-center rounded-xl <?= $phoneConnected ? 'bg-brand-100 text-brand-700' : 'bg-gray-100 text-slate-500' ?>">
                            <?= svg_icon('whatsapp', 'h-5 w-5') ?>
                        </span>
                        <div>
                            <div class="flex items-center gap-2">
                                <h2 class="font-display text-base font-bold text-gray-900">WhatsApp Connection</h2>
                                <?php if ($phoneConnected): ?>
                                    <span class="inline-flex items-center gap-1 rounded-full border border-brand-200 bg-brand-50 px-2 py-0.5 text-[10px] font-bold text-brand-700">
                                        <span class="h-1.5 w-1.5 rounded-full bg-brand-500"></span> Connected
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex items-center gap-1 rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-[10px] font-bold text-amber-700">
                                        <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span> Not connected
                                    </span>
                                <?php endif; ?>
                            </div>
                            <p class="text-xs text-slate-500">All Meta API developer credentials and webhooks are handled by the platform developer.</p>
                        </div>
                    </div>

                    <?php if ($phoneConnected): ?>
                        <form method="post" onsubmit="return confirm('Disconnect WhatsApp from your store? Customer messages will stop routing here.');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="disconnect_whatsapp">
                            <button type="submit" class="btn-ghost text-xs text-red-600 hover:bg-red-50 hover:text-red-700">
                                <?= svg_icon('trash', 'h-3.5 w-3.5') ?> Disconnect
                            </button>
                        </form>
                    <?php endif; ?>
                </div>

                <!-- Embedded Signup Status / Button Area -->
                <div class="mt-6 rounded-2xl border border-brand-200 bg-brand-50 p-5">
                    <?php if ($phoneConnected): ?>
                        <div class="flex flex-wrap items-center justify-between gap-4">
                            <div>
                                <p class="text-xs font-semibold text-slate-500">Active WhatsApp Store Number</p>
                                <p class="mt-0.5 font-display text-lg font-bold text-gray-900">
                                    +<?= e((string) ($vendor['whatsapp_display_phone'] ?? 'Connected')) ?>
                                </p>
                                <p class="mt-1 text-[11px] text-brand-700 flex items-center gap-1">
                                    <?= svg_icon('check', 'h-3 w-3') ?>
                                    AI Sales Representative is live and replying to customers automatically.
                                </p>
                            </div>
                            <?php if ($hasEmbeddedSignup): ?>
                                <button type="button" onclick="launchWhatsAppSignup()"
                                        class="btn-secondary text-xs !bg-white">
                                    <?= svg_icon('refresh', 'h-3.5 w-3.5') ?> Reconnect or Switch Number
                                </button>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="space-y-4">
                            <div>
                                <h3 class="font-display text-sm font-bold text-gray-900">Connect with WhatsApp</h3>
                                <p class="mt-1 text-xs leading-relaxed text-slate-600">
                                    Connect your business or personal WhatsApp number. Customers browse your products on the marketplace and chat with your AI sales rep directly.
                                </p>
                            </div>

                            <div class="flex flex-wrap items-center gap-3 pt-1">
                                <?php if ($hasEmbeddedSignup): ?>
                                    <!-- Meta Embedded Signup Button -->
                                    <button type="button" id="meta-signup-btn" onclick="launchWhatsAppSignup()"
                                            class="inline-flex items-center gap-2 rounded-xl bg-[#1877F2] px-4 py-2.5 text-xs font-semibold text-white shadow-sm hover:bg-[#166fe5] focus:outline-none focus:ring-2 focus:ring-[#1877F2]/40 active:scale-[0.98] transition">
                                        <?= svg_icon('whatsapp', 'h-4 w-4 text-white') ?>
                                        <span>Connect with WhatsApp (Embedded Login)</span>
                                    </button>
                                <?php endif; ?>

                                <button type="button" onclick="document.getElementById('manual-phone-section').scrollIntoView({behavior:'smooth'}); document.getElementById('whatsapp_display_phone').focus();"
                                        class="btn-secondary text-xs">
                                    <?= svg_icon('phone', 'h-3.5 w-3.5') ?> Enter Phone Number Manually
                                </button>
                            </div>

                            <div id="connection-status-msg" class="hidden rounded-lg p-3 text-xs"></div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="mt-4 flex items-start gap-2 text-[11px] text-slate-500">
                    <span class="mt-0.5 text-brand-600 shrink-0"><?= svg_icon('shield', 'h-3.5 w-3.5') ?></span>
                    <span>
                        <strong>Zero Developer Configuration Required:</strong> You don't need Meta developer accounts, API tokens, or server setup. Platform administrators manage all cloud infrastructure securely behind the scenes.
                    </span>
                </div>
            </section>

            <!-- 2. Store Configuration Form -->
            <form method="post" id="settings-form" class="space-y-6">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_settings">

                <section class="panel p-6">
                    <div class="flex items-center gap-2.5">
                        <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-brand-50 text-brand-700"><?= svg_icon('store', 'h-4 w-4') ?></span>
                        <div>
                            <h2 class="font-display text-base font-bold text-gray-900">Store identity</h2>
                            <p class="text-[11px] text-slate-500">How your store appears to customers</p>
                        </div>
                    </div>
                    <div class="mt-5 space-y-4">
                        <div>
                            <label for="store_name" class="label">Store name</label>
                            <input id="store_name" name="store_name" type="text" required maxlength="160" value="<?= e((string) $vendor['store_name']) ?>" class="field">
                        </div>
                        <div>
                            <label class="label">Public Store Link</label>
                            <div class="flex items-center gap-2 rounded-lg border border-gray-200 bg-gray-50 px-3 py-2">
                                <code class="min-w-0 flex-1 truncate font-mono text-xs font-semibold text-brand-700"><?= e(store_url($vendor)) ?></code>
                                <a href="<?= e(store_url($vendor)) ?>" target="_blank" class="shrink-0 text-xs font-semibold text-brand-600 hover:text-brand-700">Open</a>
                            </div>
                            <p class="mt-1 text-[11px] text-slate-500">Your unique storefront URL. Updates automatically based on your store name.</p>
                        </div>
                        <div>
                            <label for="ai_persona" class="label">AI persona &amp; tone</label>
                            <textarea id="ai_persona" name="ai_persona" rows="3" maxlength="1200" class="field resize-none"
                                      placeholder="Warm, stylish and concise. Speaks like a personal shopper; uses friendly Nigerian English; never pushy."><?= e((string) ($vendor['ai_persona'] ?? '')) ?></textarea>
                            <p class="mt-1.5 text-[11px] leading-relaxed text-slate-500">
                                This is the personality your AI sales rep uses on WhatsApp when speaking with customers.
                            </p>
                        </div>
                    </div>
                </section>

                <section id="manual-phone-section" class="panel p-6">
                    <div class="flex items-center gap-2.5">
                        <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-brand-50 text-brand-700"><?= svg_icon('phone', 'h-4 w-4') ?></span>
                        <div>
                            <h2 class="font-display text-base font-bold text-gray-900">WhatsApp Phone Details</h2>
                            <p class="text-[11px] text-slate-500">Your customer contact and WhatsApp routing details</p>
                        </div>
                    </div>
                    <div class="mt-5 space-y-4">
                        <div>
                            <label for="whatsapp_display_phone" class="label">WhatsApp Phone Number</label>
                            <div class="relative">
                                <input id="whatsapp_display_phone" name="whatsapp_display_phone" type="text" maxlength="20"
                                       value="<?= e((string) ($vendor['whatsapp_display_phone'] ?? '')) ?>" placeholder="2348012345678" class="field">
                            </div>
                            <p class="mt-1.5 text-[11px] text-slate-500">International format (e.g., 2348012345678). Customers tap this number to buy or chat with your store.</p>
                        </div>

                        <!-- Optional Advanced: Phone ID for Meta Cloud routing -->
                        <div>
                            <label for="whatsapp_phone_id" class="label">
                                Meta Phone Number ID <span class="font-normal text-slate-400">(Auto-filled by Embedded Signup)</span>
                            </label>
                            <input id="whatsapp_phone_id" name="whatsapp_phone_id" type="text" maxlength="64"
                                   value="<?= e((string) ($vendor['whatsapp_phone_id'] ?? '')) ?>" placeholder="Auto-populated upon connecting, or paste if provided by admin" class="field font-mono text-xs">
                            <p class="mt-1.5 text-[11px] text-slate-500">Identifies your store for incoming WhatsApp webhooks.</p>
                        </div>
                    </div>
                </section>

                <section class="panel p-6">
                    <div class="flex items-center gap-2.5">
                        <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-brand-50 text-brand-700"><?= svg_icon('card', 'h-4 w-4') ?></span>
                        <div>
                            <h2 class="font-display text-base font-bold text-gray-900">Paystack settlement</h2>
                            <p class="text-[11px] text-slate-500">Where your earnings settle directly to your bank account</p>
                        </div>
                    </div>
                    <div class="mt-5">
                        <label for="paystack_subaccount_code" class="label">Paystack Subaccount code</label>
                        <input id="paystack_subaccount_code" name="paystack_subaccount_code" type="text" maxlength="64"
                               value="<?= e((string) ($vendor['paystack_subaccount_code'] ?? '')) ?>" placeholder="ACCT_xxxxxxxxxxxx" class="field">
                        <p class="mt-1.5 text-[11px] leading-relaxed text-slate-500">
                            Create a free subaccount in your Paystack dashboard with your bank details. Payments automatically settle straight to your account minus the platform fee.
                        </p>
                    </div>
                </section>

                <button type="submit" class="btn-primary">
                    <?= svg_icon('check', 'h-4 w-4') ?> Save store settings
                </button>
            </form>
        </div>

        <aside class="space-y-4">
            <div class="panel p-5">
                <h3 class="text-xs font-bold uppercase tracking-[0.12em] text-gray-900">Connection checklist</h3>
                <ul class="mt-4 space-y-3 text-sm">
                    <?php foreach ($checklist as [$label, $ok, $hint]): ?>
                        <li class="flex items-start gap-2.5">
                            <span class="mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full <?= $ok ? 'bg-brand-100 text-brand-700' : 'bg-amber-100 text-amber-600' ?>">
                                <?= svg_icon($ok ? 'check' : 'clock', 'h-3 w-3') ?>
                            </span>
                            <div>
                                <p class="text-xs font-semibold <?= $ok ? 'text-gray-900' : 'text-amber-700' ?>"><?= e($label) ?></p>
                                <p class="text-[11px] leading-relaxed text-slate-500"><?= e($hint) ?></p>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <div class="panel p-5">
                <h3 class="text-xs font-bold uppercase tracking-[0.12em] text-gray-900">How WhatsApp Works</h3>
                <ol class="mt-3 space-y-2.5 text-[11px] leading-relaxed text-slate-600 list-decimal pl-4">
                    <li>Customers visit your store or marketplace page.</li>
                    <li>They tap <strong>Chat to buy</strong> or open WhatsApp.</li>
                    <li>Your AI sales representative greets them, answers questions, checks inventory, and sends Paystack checkout links.</li>
                    <li>Orders settle to your bank account automatically.</li>
                </ol>
            </div>
        </aside>
    </div>
</main>
</div>

<!-- Meta JavaScript SDK for WhatsApp Embedded Signup -->
<?php if ($hasEmbeddedSignup): ?>
<script>
window.fbAsyncInit = function () {
    FB.init({
        appId: '<?= e($metaAppId) ?>',
        autoLogAppEvents: true,
        xfbml: true,
        version: 'v21.0'
    });
};

(function (d, s, id) {
    var js, fjs = d.getElementsByTagName(s)[0];
    if (d.getElementById(id)) return;
    js = d.createElement(s); js.id = id;
    js.src = "https://connect.facebook.net/en_US/sdk.js";
    fjs.parentNode.insertBefore(js, fjs);
}(document, 'script', 'facebook-jssdk'));

// Response callback from Meta Embedded Signup
function sessionInfoListener(event) {
    if (event.origin !== "https://www.facebook.com" && event.origin !== "https://web.facebook.com") {
        return;
    }
    try {
        var data = JSON.parse(event.data);
        if (data.type === 'WA_EMBEDDED_SIGNUP') {
            if (data.event === 'FINISH') {
                var phoneId = data.data.phone_number_id;
                var wabaId = data.data.waba_id;
                saveWhatsAppConnection({
                    phone_number_id: phoneId,
                    waba_id: wabaId
                });
            } else if (data.event === 'CANCEL') {
                showStatusMsg('WhatsApp signup was cancelled.', 'amber');
            } else if (data.event === 'ERROR') {
                showStatusMsg('WhatsApp signup encountered an error. Please try again or enter details manually.', 'red');
            }
        }
    } catch (e) {
        // Not a JSON message or unrelated event
    }
}
window.addEventListener('message', sessionInfoListener);

function launchWhatsAppSignup() {
    if (typeof FB === 'undefined') {
        alert('Meta SDK is still loading. Please check your internet connection or enter your WhatsApp number manually below.');
        return;
    }

    showStatusMsg('Opening Meta WhatsApp connection popup...', 'blue');

    var fbLoginParams = {
        config_id: '<?= e($metaConfigId) ?>',
        response_type: 'code',
        override_default_response_type: true,
        extras: {
            setup: {},
            featureType: '',
            sessionInfoVersion: '3'
        }
    };

    // If no specific config_id configured by admin, request standard WhatsApp permissions
    if (!fbLoginParams.config_id) {
        delete fbLoginParams.config_id;
        fbLoginParams.scope = 'whatsapp_business_management,whatsapp_business_messaging';
    }

    FB.login(function (response) {
        if (response.authResponse) {
            var code = response.authResponse.code;
            saveWhatsAppConnection({
                code: code
            });
        } else {
            showStatusMsg('WhatsApp connection window closed without completing.', 'amber');
        }
    }, fbLoginParams);
}

function saveWhatsAppConnection(payload) {
    payload.action = 'connect';
    payload.csrf_token = '<?= e($_SESSION['csrf_token'] ?? '') ?>';

    showStatusMsg('Saving WhatsApp connection to your store...', 'blue');

    fetch('<?= e(app_url('user/whatsapp-callback.php')) ?>', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': '<?= e($_SESSION['csrf_token'] ?? '') ?>'
        },
        body: JSON.stringify(payload)
    })
    .then(function (res) { return res.json(); })
    .then(function (res) {
        if (res.ok) {
            showStatusMsg('WhatsApp connected successfully! Reloading...', 'green');
            setTimeout(function () {
                window.location.reload();
            }, 1200);
        } else {
            showStatusMsg('Error: ' + (res.error || 'Failed to connect WhatsApp.'), 'red');
        }
    })
    .catch(function (err) {
        showStatusMsg('Network error while saving connection. Please try again.', 'red');
    });
}

function showStatusMsg(msg, color) {
    var box = document.getElementById('connection-status-msg');
    if (!box) return;
    box.classList.remove('hidden', 'bg-amber-50', 'text-amber-800', 'border-amber-200', 'bg-blue-50', 'text-blue-800', 'border-blue-200', 'bg-red-50', 'text-red-800', 'border-red-200', 'bg-brand-50', 'text-brand-800', 'border-brand-200');

    var colorClasses = {
        amber: ['bg-amber-50', 'text-amber-800', 'border', 'border-amber-200'],
        blue:  ['bg-blue-50', 'text-blue-800', 'border', 'border-blue-200'],
        red:   ['bg-red-50', 'text-red-800', 'border', 'border-red-200'],
        green: ['bg-brand-50', 'text-brand-800', 'border', 'border-brand-200']
    }[color] || ['bg-gray-50', 'text-gray-800', 'border', 'border-gray-200'];

    box.classList.add.apply(box.classList, colorClasses);
    box.textContent = msg;
}
</script>
<?php endif; ?>

<?php require __DIR__ . '/../partials/footer.php'; ?>
