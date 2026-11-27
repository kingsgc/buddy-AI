<?php
/**
 * WhatsApp Embedded Signup callback endpoint.
 * Receives the code/event from the Meta Embedded Signup FB SDK popup on the frontend,
 * exchanges it for a permanent system token or registers the phone number ID & WABA ID,
 * and attaches them to the logged-in vendor's account.
 */
declare(strict_types=1);

require __DIR__ . '/../app/config.php';

$vendor = require_vendor();
$vendorId = (int) $vendor['id'];

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
}

// Read JSON or POST input
$input = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

$action = (string) ($input['action'] ?? 'connect');

// Action 1: Disconnect WhatsApp
if ($action === 'disconnect') {
    $csrfToken = (string) ($input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $csrfToken)) {
        json_response(['ok' => false, 'error' => 'Invalid security token.'], 403);
    }

    try {
        db()->prepare('UPDATE vendors SET whatsapp_phone_id = NULL, whatsapp_waba_id = NULL, whatsapp_token = NULL WHERE id = ?')
            ->execute([$vendorId]);

        log_event('whatsapp', 'Vendor disconnected WhatsApp', ['vendor_id' => $vendorId]);
        json_response(['ok' => true, 'message' => 'WhatsApp disconnected successfully.']);
    } catch (Throwable $e) {
        log_event('whatsapp', 'Disconnect failed: ' . $e->getMessage(), ['vendor_id' => $vendorId]);
        json_response(['ok' => false, 'error' => 'Failed to disconnect.'], 500);
    }
}

// Action 2: Connect via Embedded Signup or manual save
$phoneId = trim((string) ($input['phone_number_id'] ?? ''));
$wabaId  = trim((string) ($input['waba_id'] ?? ''));
$displayPhone = trim((string) ($input['display_phone'] ?? ''));
$code    = trim((string) ($input['code'] ?? '')); // OAuth code from Embedded Signup if present

$csrfToken = (string) ($input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!hash_equals($_SESSION['csrf_token'] ?? '', $csrfToken)) {
    json_response(['ok' => false, 'error' => 'Invalid security token. Please refresh the page.'], 403);
}

// Validate basic phone ID format if provided
if ($phoneId !== '' && !preg_match('/^[A-Za-z0-9_-]{1,64}$/', $phoneId)) {
    json_response(['ok' => false, 'error' => 'Phone Number ID format is invalid.'], 422);
}

// If OAuth code is provided, exchange it for access token using Admin's developer credentials
$token = null;
$appId = (string) setting('meta_app_id', '');
$appSecret = (string) setting('meta_app_secret', '');

if ($code !== '' && $appId !== '' && $appSecret !== '') {
    $exchangeUrl = WHATSAPP_BASE . '/oauth/access_token?' . http_build_query([
        'client_id'     => $appId,
        'client_secret' => $appSecret,
        'code'          => $code,
    ]);

    $resp = http_request('GET', $exchangeUrl);
    if ($resp['ok']) {
        $tokenData = json_decode((string) $resp['body'], true);
        if (!empty($tokenData['access_token'])) {
            $token = (string) $tokenData['access_token'];
        }
    } else {
        log_event('whatsapp', 'Embedded signup code exchange notice', [
            'vendor_id' => $vendorId,
            'status'    => $resp['status'],
            'body'      => truncate($resp['body'], 200),
        ]);
    }
}

// If display phone is provided or we can fetch details via Phone Number ID
if ($displayPhone === '' && $phoneId !== '') {
    $metaToken = $token ?: (string) setting('meta_access_token', '');
    if ($metaToken !== '') {
        $phoneUrl = WHATSAPP_BASE . '/' . rawurlencode($phoneId) . '?fields=display_phone_number,verified_name';
        $pResp = http_request('GET', $phoneUrl, ['Authorization: Bearer ' . $metaToken]);
        if ($pResp['ok']) {
            $pData = json_decode((string) $pResp['body'], true);
            if (!empty($pData['display_phone_number'])) {
                $displayPhone = preg_replace('/\D+/', '', (string) $pData['display_phone_number']) ?? '';
            }
        }
    }
}

if ($displayPhone !== '') {
    $displayPhone = preg_replace('/\D+/', '', $displayPhone) ?? '';
}

// Check for uniqueness of phone number ID
if ($phoneId !== '') {
    $checkStmt = db()->prepare('SELECT id FROM vendors WHERE whatsapp_phone_id = ? AND id != ? LIMIT 1');
    $checkStmt->execute([$phoneId, $vendorId]);
    if ($checkStmt->fetch()) {
        json_response(['ok' => false, 'error' => 'This WhatsApp Phone Number ID is already connected to another store.'], 409);
    }
}

try {
    $sql = 'UPDATE vendors SET whatsapp_phone_id = ?, whatsapp_waba_id = ?';
    $params = [
        $phoneId !== '' ? $phoneId : null,
        $wabaId !== '' ? $wabaId : null,
    ];

    if ($displayPhone !== '') {
        $sql .= ', whatsapp_display_phone = ?';
        $params[] = $displayPhone;
    }

    if ($token !== null && $token !== '') {
        $sql .= ', whatsapp_token = ?';
        $params[] = $token;
    }

    $sql .= ' WHERE id = ?';
    $params[] = $vendorId;

    db()->prepare($sql)->execute($params);

    log_event('whatsapp', 'Vendor WhatsApp updated via connection', [
        'vendor_id'       => $vendorId,
        'phone_number_id' => $phoneId,
        'has_token'       => $token !== null,
    ]);

    json_response([
        'ok'            => true,
        'message'       => 'WhatsApp connected successfully!',
        'display_phone' => $displayPhone,
        'phone_id'      => $phoneId,
    ]);
} catch (Throwable $e) {
    log_event('whatsapp', 'Connection save failed: ' . $e->getMessage(), ['vendor_id' => $vendorId]);
    json_response(['ok' => false, 'error' => 'Failed to save WhatsApp connection.'], 500);
}
