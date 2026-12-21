<?php

declare(strict_types=1);

namespace App\SSO;

require_once __DIR__ . '/PermissionCatalog.php';

final class PermissionSync
{
    public static function run(array $config): array
    {
        $db = new \mysqli(_DATABASE_HOST_, _DATABASE_USERNAME_, _DATABASE_PASSWORD_, _DATABASE_NAME_);
        try {
            $db->set_charset('utf8mb4');
            $permissions = PermissionCatalog::fromDatabase($db);
        } finally {
            $db->close();
        }

        $brokerId = (string)$config['broker_id'];
        $timestamp = (string)time();
        $nonce = bin2hex(random_bytes(16));
        $body = json_encode(['broker_id' => $brokerId, 'permissions' => $permissions], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $signature = hash_hmac('sha256', "$brokerId\n$timestamp\n$nonce\n$body", $config['broker_secret']);
        $url = preg_replace('~[^/]+$~', 'api/permissions/sync.php', $config['server_url']);
        $headers = [
            'Content-Type: application/json',
            'Accept: application/json',
            'X-SSO-Broker: ' . $brokerId,
            'X-SSO-Timestamp: ' . $timestamp,
            'X-SSO-Nonce: ' . $nonce,
            'X-SSO-Signature: ' . $signature,
        ];

        if (extension_loaded('curl')) {
            $handle = curl_init($url);
            curl_setopt_array($handle, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 10,
            ]);
            $response = curl_exec($handle);
            $status = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            if ($response === false) throw new \RuntimeException('SSO sync transport error: ' . curl_error($handle));
            curl_close($handle);
        } else {
            $context = stream_context_create(['http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $headers),
                'content' => $body,
                'timeout' => 10,
                'ignore_errors' => true,
            ]]);
            $response = file_get_contents($url, false, $context);
            $status = preg_match('~HTTP/\S+\s+(\d+)~', $http_response_header[0] ?? '', $matches) ? (int)$matches[1] : 0;
            if ($response === false) throw new \RuntimeException('SSO sync connection unavailable');
        }

        $data = json_decode($response, true);
        if ($status !== 200 || !is_array($data) || empty($data['success'])) {
            throw new \RuntimeException('SSO sync failed (HTTP ' . $status . '): ' . (string)($data['error'] ?? 'Invalid response'));
        }
        return $data;
    }

    /** Only one request per hour synchronizes, even under concurrent logins. */
    public static function syncIfDue(array $config): void
    {
        $path = dirname(__DIR__, 2) . '/var/sso-permission-sync.lock';
        $handle = @fopen($path, 'c+');
        if (!$handle) {
            error_log('QL CSCL SSO sync: unable to open synchronization lock');
            return;
        }
        try {
            if (!flock($handle, LOCK_EX | LOCK_NB)) return;
            $last = (int)stream_get_contents($handle);
            if (time() - $last < 3600) return;
            self::run($config);
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string)time());
            fflush($handle);
        } catch (\Throwable $exception) {
            error_log('QL CSCL SSO sync failed: ' . $exception->getMessage());
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
