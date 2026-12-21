<?php

declare(strict_types=1);

// Read-only broker endpoint for SSO's on-demand catalog import.
require_once dirname(__DIR__, 2) . '/conf/config.php';
require_once dirname(__DIR__, 2) . '/web_src/sso/PermissionCatalog.php';

function catalogReply(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        catalogReply(['error' => 'Method not allowed'], 405);
    }

    $brokerId = (string)($_SERVER['HTTP_X_SSO_CATALOG_BROKER'] ?? '');
    $timestamp = (string)($_SERVER['HTTP_X_SSO_CATALOG_TIMESTAMP'] ?? '');
    $nonce = (string)($_SERVER['HTTP_X_SSO_CATALOG_NONCE'] ?? '');
    $signature = (string)($_SERVER['HTTP_X_SSO_CATALOG_SIGNATURE'] ?? '');

    if (!preg_match('/^[A-Za-z0-9_]{1,64}$/D', $brokerId)
        || !preg_match('/^\d{10}$/D', $timestamp)
        || abs(time() - (int)$timestamp) > 300
        || !preg_match('/^[a-f0-9]{32}$/D', $nonce)
        || !preg_match('/^[a-f0-9]{64}$/D', $signature)) {
        catalogReply(['error' => 'Invalid catalog authentication'], 401);
    }

    $config = require dirname(__DIR__, 2) . '/conf/sso.php';
    if (!hash_equals((string)$config['broker_id'], $brokerId)) {
        catalogReply(['error' => 'Unknown broker'], 403);
    }
    $expected = hash_hmac('sha256', "pull\n$brokerId\n$timestamp\n$nonce", $config['broker_secret']);
    if (!hash_equals($expected, $signature)) {
        catalogReply(['error' => 'Invalid signature'], 403);
    }

    $db = new mysqli(_DATABASE_HOST_, _DATABASE_USERNAME_, _DATABASE_PASSWORD_, _DATABASE_NAME_);
    $db->set_charset('utf8mb4');

    // A unique insert rejects replayed requests, including concurrent attempts.
    $db->query('DELETE FROM sso_permission_catalog_nonce WHERE created_at < NOW() - INTERVAL 1 DAY');
    $insert = $db->prepare('INSERT INTO sso_permission_catalog_nonce (broker_id, nonce) VALUES (?, ?)');
    $insert->bind_param('ss', $brokerId, $nonce);
    try {
        $insert->execute();
    } catch (mysqli_sql_exception $exception) {
        if ($exception->getCode() === 1062) {
            catalogReply(['error' => 'Request already processed'], 409);
        }
        throw $exception;
    }

    $permissions = \App\SSO\PermissionCatalog::fromDatabase($db);
    $db->close();
    $response = json_encode(['broker_id' => $brokerId, 'permissions' => $permissions], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    header('X-SSO-Catalog-Signature: ' . hash_hmac('sha256', "response\n$brokerId\n$timestamp\n$nonce\n$response", $config['broker_secret']));
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo $response;
} catch (Throwable $exception) {
    error_log('QL CSCL permission catalog failed: ' . $exception->getMessage());
    catalogReply(['error' => 'Catalog unavailable'], 503);
}

