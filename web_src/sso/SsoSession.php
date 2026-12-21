<?php
declare(strict_types=1);

namespace App\SSO;

require_once __DIR__ . '/SsoClient.php';

final class SsoSession
{
    private static function localUser(string $username): ?array
    {
        $db = new \mysqli(_DATABASE_HOST_, _DATABASE_USERNAME_, _DATABASE_PASSWORD_, _DATABASE_NAME_);
        try {
            $db->set_charset('utf8mb4');
            $stmt = $db->prepare('SELECT id, username, hoTen, adminType, MaKhoaPhong, quyen, nd_block FROM user WHERE username=? LIMIT 1');
            $stmt->bind_param('s', $username);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            return $row && (int)$row['nd_block'] === 0 ? $row : null;
        } finally {
            $db->close();
        }
    }

    private static function validIdentity(?array $identity): array
    {
        $user = $identity['user'] ?? null;
        $username = is_array($user) ? trim((string)($user['username'] ?? '')) : '';
        error_log('QL_CSCL SSO check: authorized='
            . (!empty($identity['authorized']) ? 'true' : 'false')
            . ', username=' . $username);
        if (empty($identity['authorized']) || !is_array($user) || (int)($user['id'] ?? 0) <= 0 || $username === '') {
            throw new \DomainException('Tài khoản SSO chưa được cấp quyền truy cập ứng dụng.');
        }
        return [$user, $username];
    }

    private static function apply(array $ssoUser, array $local, array $identity): void
    {
        $_SESSION['sso_user_id'] = (int)$ssoUser['id'];
        $_SESSION['sso_username'] = (string)$ssoUser['username'];
        $_SESSION['sso_permissions_checked_at'] = time();
        $_SESSION['sUserID'] = (int)$local['id'];
        $_SESSION['sUserName'] = (string)$local['username'];
        $_SESSION['FullName'] = trim((string)($ssoUser['name'] ?? '')) ?: (string)$local['hoTen'];
        $_SESSION['AdminType'] = !empty($identity['is_admin']) ? 1 : 0;
        $_SESSION['MaKhoaPhong'] = (int)$local['MaKhoaPhong'];
        $permissions = $identity['permissions'] ?? '';
        $_SESSION['quyen'] = array_values(array_filter(array_map('trim', is_array($permissions) ? $permissions : explode(',', (string)$permissions)), 'strlen'));
        $_SESSION['sUserLogin'] = true;
    }

    public static function login(SsoClient $client): void
    {
        $identity = $client->identity();
        [$user, $username] = self::validIdentity($identity);
        $local = self::localUser($username);
        if (!$local) throw new \DomainException('Tài khoản SSO chưa có hoặc đã bị khóa trong ql_cscl.');
        $previous = session_id();
        session_regenerate_id(true);
        $client->migrateSession($previous);
        self::apply($user, $local, $identity);
    }

    /** Refresh without browser redirects, including for AJAX requests. */
    public static function refresh(SsoClient $client): void
    {
        if (time() - (int)($_SESSION['sso_permissions_checked_at'] ?? 0) < 60) return;
        $identity = $client->identity(false);
        [$user, $username] = self::validIdentity($identity);
        if ((int)$user['id'] !== (int)($_SESSION['sso_user_id'] ?? 0) || $username !== (string)($_SESSION['sso_username'] ?? '')) {
            throw new \DomainException('Phiên SSO không còn hợp lệ.');
        }
        $local = self::localUser($username);
        if (!$local || (int)$local['id'] !== (int)($_SESSION['sUserID'] ?? 0)) {
            throw new \DomainException('Quyền truy cập ql_cscl đã bị thu hồi.');
        }
        self::apply($user, $local, $identity);
    }

    public static function clear(): void
    {
        $_SESSION = [];
        if (session_status() !== PHP_SESSION_ACTIVE) return;
        $cookie = session_get_cookie_params();
        session_destroy();
        setcookie(session_name(), '', [
            'expires' => time() - 3600,
            'path' => $cookie['path'] ?: '/',
            'domain' => $cookie['domain'],
            'secure' => $cookie['secure'],
            'httponly' => $cookie['httponly'],
            'samesite' => $cookie['samesite'] ?? 'Lax',
        ]);
    }
}
