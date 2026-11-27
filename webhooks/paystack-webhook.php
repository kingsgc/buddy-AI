<?php
/**
 * Paystack webhook — charge.success only.
 * Verifies x-paystack-signature (HMAC SHA-512), settles orders atomically,
 * activates AI subscriptions and sends WhatsApp receipts.
 */
declare(strict_types=1);

require __DIR__ . '/../app/config.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    json_response(['status' => 'error', 'message' => 'Method not allowed'], 405);
}

$rawBody = (string) file_get_contents('php://input');
$secret = trim((string) setting('paystack_secret_key', ''));

if ($secret === '') {
    log_event('paystack-webhook', 'Rejected — secret key not configured');
    json_response(['status' => 'error', 'message' => 'Payment provider not configured'], 503);
}

$signature = (string) ($_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? '');
$expected = hash_hmac('sha512', $rawBody, $secret);

if ($signature === '' || !hash_equals($expected, $signature)) {
    log_event('paystack-webhook', 'Invalid signature', ['ip' => $_SERVER['REMOTE_ADDR'] ?? '']);
    json_response(['status' => 'error', 'message' => 'Invalid signature'], 401);
}

$payload = json_decode($rawBody, true);
if (!is_array($payload)) {
    json_response(['status' => 'error', 'message' => 'Malformed payload'], 400);
}

$event = (string) ($payload['event'] ?? '');
if ($event !== 'charge.success') {
    json_response(['status' => 'ok', 'message' => 'Event ignored']);
}

$data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
if (($data['status'] ?? '') !== 'success') {
    json_response(['status' => 'ok', 'message' => 'Charge not successful']);
}

$metadata = $data['metadata'] ?? [];
if (is_string($metadata)) {
    $metadata = json_decode($metadata, true) ?: [];
}
if (!is_array($metadata)) {
    $metadata = [];
}

$reference = (string) ($data['reference'] ?? '');
$amountKobo = (int) ($data['amount'] ?? 0);
$type = (string) ($metadata['type'] ?? 'order');

log_event('paystack-webhook', 'charge.success received', [
    'reference' => $reference,
    'type'      => $type,
    'amount'    => $amountKobo,
]);

/* ---------------------------------------------------------------------------
 |  Platform subscription payments
 | ------------------------------------------------------------------------- */
if ($type === 'subscription') {
    $vendorId = (int) ($metadata['vendor_id'] ?? 0);
    $expectedKobo = (int) round(subscription_price() * 100);

    if ($vendorId <= 0) {
        log_event('paystack-webhook', 'Subscription payment missing vendor_id', ['reference' => $reference]);
        json_response(['status' => 'ok', 'message' => 'Missing vendor']);
    }

    if ($amountKobo < $expectedKobo) {
        log_event('paystack-webhook', 'Subscription amount below price', [
            'reference' => $reference,
            'paid'      => $amountKobo,
            'expected'  => $expectedKobo,
        ]);
        json_response(['status' => 'ok', 'message' => 'Amount mismatch']);
    }

    $stmt = db()->prepare('SELECT * FROM vendors WHERE id = ? LIMIT 1');
    $stmt->execute([$vendorId]);
    $vendor = $stmt->fetch();

    if (!$vendor) {
        log_event('paystack-webhook', 'Subscription vendor not found', ['reference' => $reference, 'vendor_id' => $vendorId]);
        json_response(['status' => 'ok', 'message' => 'Vendor not found']);
    }

    $pdo = db();

    try {
        $pdo->beginTransaction();

        $pdo->prepare(
            'INSERT INTO subscription_payments (vendor_id, reference, amount) VALUES (?, ?, ?)'
        )->execute([$vendorId, $reference, round($amountKobo / 100, 2)]);

        $pdo->prepare(
            "UPDATE vendors
             SET plan_tier = 'PREMIUM_AI',
                 subscription_status = 'ACTIVE',
                 subscription_expires_at = DATE_ADD(
                     GREATEST(COALESCE(subscription_expires_at, NOW()), NOW()),
                     INTERVAL 1 MONTH
                 )
             WHERE id = ?"
        )->execute([$vendorId]);

        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e->getCode() === '23000') {
            log_event('paystack-webhook', 'Duplicate subscription charge ignored', ['reference' => $reference]);
            json_response(['status' => 'ok', 'message' => 'Subscription already processed']);
        }
        log_event('paystack-webhook', 'Subscription activation failed', [
            'reference' => $reference,
            'error'     => $e->getMessage(),
        ]);
        json_response(['status' => 'error', 'message' => 'Activation failed'], 500);
    }

    $stmt = db()->prepare('SELECT * FROM vendors WHERE id = ? LIMIT 1');
    $stmt->execute([$vendorId]);
    $vendor = $stmt->fetch();

    if ($vendor) {
        wa_send(
            $vendor['whatsapp_phone_id'],
            $vendor['whatsapp_token'],
            (string) $vendor['whatsapp_display_phone'],
            "🎉 *Premium AI activated*\n\n"
            . $vendor['store_name'] . " is now on the Premium plan until "
            . date('j M Y', strtotime((string) $vendor['subscription_expires_at'])) . ".\n\n"
            . "✔ Unlimited products\n"
            . "✔ AI sales rep live on WhatsApp\n"
            . "✔ Automated Paystack settlements\n\n"
            . "Manage your store: " . app_url('user/index.php')
        );
    }

    log_event('paystack-webhook', 'Subscription activated', ['vendor_id' => $vendorId, 'reference' => $reference]);
    json_response(['status' => 'ok', 'message' => 'Subscription activated']);
}

/* ---------------------------------------------------------------------------
 |  Product orders
 | ------------------------------------------------------------------------- */
$stmt = db()->prepare('SELECT * FROM orders WHERE reference = ? LIMIT 1');
$stmt->execute([$reference]);
$order = $stmt->fetch();

if (!$order) {
    log_event('paystack-webhook', 'No order for reference', ['reference' => $reference]);
    json_response(['status' => 'ok', 'message' => 'Order not found']);
}

if (($order['status'] ?? '') === 'PAID') {
    json_response(['status' => 'ok', 'message' => 'Already settled']);
}

$expectedKobo = (int) round((float) $order['amount'] * 100);
if ($amountKobo < $expectedKobo) {
    log_event('paystack-webhook', 'Order amount mismatch', [
        'reference' => $reference,
        'paid'      => $amountKobo,
        'expected'  => $expectedKobo,
    ]);
    json_response(['status' => 'ok', 'message' => 'Amount mismatch']);
}

$items = json_decode((string) ($order['items_json'] ?? '[]'), true);
$items = is_array($items) ? $items : [];

$pdo = db();

try {
    $pdo->beginTransaction();

    $lock = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
    $lock->execute([(int) $order['id']]);
    $locked = $lock->fetch();

    if (!$locked || $locked['status'] === 'PAID') {
        $pdo->commit();
        json_response(['status' => 'ok', 'message' => 'Already settled']);
    }

    $deduct = $pdo->prepare(
        'UPDATE products SET stock = GREATEST(stock - ?, 0) WHERE id = ? AND vendor_id = ?'
    );
    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }
        $qty = max(0, (int) ($item['qty'] ?? 0));
        $productId = (int) ($item['product_id'] ?? 0);
        if ($qty > 0 && $productId > 0) {
            $deduct->execute([$qty, $productId, (int) $locked['vendor_id']]);
        }
    }

    $pdo->prepare("UPDATE orders SET status = 'PAID', paid_at = NOW(), fulfillment_status = 'UNFULFILLED' WHERE id = ?")
        ->execute([(int) $locked['id']]);

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    log_event('paystack-webhook', 'Settlement transaction failed', [
        'reference' => $reference,
        'error'     => $e->getMessage(),
    ]);
    json_response(['status' => 'error', 'message' => 'Settlement failed'], 500);
}

/* ---------------------------------------------------------------------------
 |  Notify customer + vendor (best effort, after commit)
 | ------------------------------------------------------------------------- */
$vendorStmt = db()->prepare('SELECT * FROM vendors WHERE id = ? LIMIT 1');
$vendorStmt->execute([(int) $order['vendor_id']]);
$vendor = $vendorStmt->fetch();

$itemLines = [];
foreach ($items as $item) {
    if (!is_array($item)) {
        continue;
    }
    $itemLines[] = (int) ($item['qty'] ?? 0) . ' × ' . (string) ($item['name'] ?? 'Item')
        . ' — ' . naira((float) ($item['line_total'] ?? 0));
}
$itemsText = implode("\n", $itemLines);

if ($vendor) {
    wa_send(
        $vendor['whatsapp_phone_id'],
        $vendor['whatsapp_token'],
        (string) $order['customer_phone'],
        "✅ *Payment confirmed*\n\n"
        . "Thank you for shopping with *" . $vendor['store_name'] . "*!\n"
        . "Order *" . $order['reference'] . "*\n\n"
        . $itemsText . "\n\n"
        . "*Total paid:* " . naira((float) $order['amount']) . "\n\n"
        . "The store will reach out on this chat about delivery. Keep this reference handy."
    );

    $vendorPhone = trim((string) ($vendor['whatsapp_display_phone'] ?? ''));
    if ($vendorPhone !== '') {
        $platformFee = (float) ($order['platform_fee'] ?? 0);
        wa_send(
            $vendor['whatsapp_phone_id'],
            $vendor['whatsapp_token'],
            $vendorPhone,
            "💰 *New paid order*\n\n"
            . "Ref: " . $order['reference'] . "\n"
            . "Customer: +" . preg_replace('/\D+/', '', (string) $order['customer_phone']) . "\n\n"
            . $itemsText . "\n\n"
            . "*Order total:* " . naira((float) $order['amount']) . "\n"
            . "*Platform fee:* " . naira($platformFee) . "\n"
            . "*Your payout:* " . naira((float) $order['amount'] - $platformFee) . "\n\n"
            . "Settlement is handled automatically by Paystack."
        );
    }
}

log_event('paystack-webhook', 'Order marked PAID', [
    'reference' => $order['reference'],
    'order_id'  => (int) $order['id'],
    'vendor_id' => (int) $order['vendor_id'],
    'amount'    => (float) $order['amount'],
]);

json_response(['status' => 'ok', 'message' => 'Order settled']);
