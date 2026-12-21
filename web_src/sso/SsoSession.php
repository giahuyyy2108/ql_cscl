<?php
declare(strict_types=1);

namespace App\SSO;

require_once __DIR__ . '/SsoClient.php';

final class SsoSession
{
    /** SSO department IDs and this application's khoa IDs use different catalogs. */
    private static function localDepartmentId(int $ssoId): int
    {
        $map = [
            2 => 24, 3 => 33, 4 => 11, 5 => 36, 6 => 4, 7 => 40,
            8 => 6, 9 => 3, 10 => 9, 11 => 12, 12 => 1,
            14 => 17, 15 => 26, 16 => 27, 17 => 28, 18 => 29,
            19 => 30, 20 => 31, 21 => 32, 22 => 37, 23 => 38,
            24 => 39, 25 => 5, 26 => 25, 27 => 10, 28 => 20,
            29 => 21, 30 => 22, 31 => 19, 32 => 23, 33 => 34,
            34 => 51, 35 => 57, 36 => 52, 37 => 8, 38 => 56,
            39 => 50, 40 => 49, 41 => 41, 42 => 58, 43 => 15,
            44 => 58, 45 => 16, 46 => 14, 47 => 13, 49 => 2,
            50 => 59, 51 => 60, 52 => 61, 53 => 62, 54 => 35,
            56 => 18,
        ];
        return $map[$ssoId] ?? 0;
    }

    /** Keep the legacy user foreign keys valid; SSO remains the identity and permission source. */
    private static function syncLocalReference(array $ssoUser): void
    {
        $id = (int)$ssoUser['id'];
        $username = (string)$ssoUser['username'];
        $referenceName = 'sso:' . $username;
        $name = trim((string)($ssoUser['name'] ?? '')) ?: $username;
        $department = self::localDepartmentId((int)($ssoUser['id_khoaphong'] ?? 0));
        $db = new \mysqli(_DATABASE_HOST_, _DATABASE_USERNAME_, _DATABASE_PASSWORD_, _DATABASE_NAME_);
        try {
            $db->set_charset('utf8mb4');
            // SSO and local department IDs may differ; never insert an invalid foreign key.
            $departmentId = null;
            if ($department > 0) {
                $checkDepartment = $db->prepare('SELECT id FROM khoa WHERE id=? LIMIT 1');
                $checkDepartment->bind_param('i', $department);
                $checkDepartment->execute();
                if ($checkDepartment->get_result()->fetch_assoc()) $departmentId = $department;
            }

            $find = $db->prepare('SELECT username FROM user WHERE id=? LIMIT 1');
            $find->bind_param('i', $id);
            $find->execute();
            $existing = $find->get_result()->fetch_assoc();
            if ($existing && strcasecmp((string)$existing['username'], $username) !== 0
                && strcasecmp((string)$existing['username'], $referenceName) !== 0) {
                throw new \DomainException('ID SSO trùng với tài khoản cũ trong ql_cscl.');
            }
            if ($existing) {
                $update = $db->prepare('UPDATE user SET hoTen=?, MaKhoaPhong=? WHERE id=?');
                $update->bind_param('sii', $name, $departmentId, $id);
                $update->execute();
            } else {
                $insert = $db->prepare("INSERT INTO user (id, username, password, hoTen, diaChi, email, dienThoai, adminType, quyen, maNQ, MaKhoaPhong, nd_block, token) VALUES (?, ?, '', ?, '', '', '', '0', NULL, 0, ?, 0, '')");
                $insert->bind_param('issi', $id, $referenceName, $name, $departmentId);
                $insert->execute();
            }
        } finally {
            $db->close();
        }
    }

    private static function validIdentity(?array $identity): array
    {
        $user = $identity['user'] ?? null;
        $username = is_array($user) ? trim((string)($user['username'] ?? '')) : '';
        if (empty($identity['authorized']) || !is_array($user) || (int)($user['id'] ?? 0) <= 0 || $username === '') {
            throw new \DomainException('Tài khoản SSO chưa được cấp quyền truy cập ứng dụng.');
        }
        return [$user, $username];
    }

    private static function apply(array $ssoUser, array $identity): void
    {
        $_SESSION['sso_user_id'] = (int)$ssoUser['id'];
        $_SESSION['sso_username'] = (string)$ssoUser['username'];
        $_SESSION['sso_permissions_checked_at'] = time();
        $_SESSION['sUserID'] = (int)$ssoUser['id'];
        $_SESSION['sUserName'] = (string)$ssoUser['username'];
        $_SESSION['FullName'] = trim((string)($ssoUser['name'] ?? '')) ?: (string)$ssoUser['username'];
        $_SESSION['AdminType'] = !empty($identity['is_admin']) ? 1 : 0;
        $_SESSION['MaKhoaPhong'] = self::localDepartmentId((int)($ssoUser['id_khoaphong'] ?? 0));
        $permissions = $identity['permissions'] ?? '';
        $_SESSION['quyen'] = array_values(array_filter(array_map('trim', is_array($permissions) ? $permissions : explode(',', (string)$permissions)), 'strlen'));
        $_SESSION['sUserLogin'] = true;
    }

    public static function login(SsoClient $client): void
    {
        $identity = $client->identity();
        [$user] = self::validIdentity($identity);
        self::syncLocalReference($user);
        $previous = session_id();
        session_regenerate_id(true);
        $client->migrateSession($previous);
        self::apply($user, $identity);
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
        self::syncLocalReference($user);
        self::apply($user, $identity);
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
