<?php
require_once __DIR__ . '/../sso/SsoSession.php';

class loginAction
{
    public function index()
    {
        try {
            require_once __DIR__ . '/../../vendor/autoload.php';
            $config = require __DIR__ . '/../../conf/sso.php';
            require_once __DIR__ . '/../sso/PermissionSync.php';
            \App\SSO\PermissionSync::syncIfDue($config);
            $client = new \App\SSO\SsoClient($config);
            \App\SSO\SsoSession::login($client);
            header('Location: ' . _DEFAULT_URL_, true, 302);
            exit;
        } catch (DomainException $exception) {
            error_log('QL CSCL SSO access denied: ' . $exception->getMessage());
            http_response_code(403);
            include 'www/admin/ssoAccessDenied.htm';
            return null;
        } catch (Throwable $exception) {
            error_log('QL CSCL SSO login failed: ' . get_class($exception));
            http_response_code(503);
            include 'www/admin/ssoUnavailable.htm';
            return null;
        }
    }

    public function login() { return $this->index(); }

    public function logout()
    {
        try {
            require_once __DIR__ . '/../../vendor/autoload.php';
            (new \App\SSO\SsoClient(require __DIR__ . '/../../conf/sso.php'))->logout();
        } catch (Throwable $exception) {
            error_log('QL CSCL SSO logout failed: ' . get_class($exception));
        }
        \App\SSO\SsoSession::clear();
        header('Location: ' . _DEFAULT_URL_ . 'login/', true, 302);
        exit;
    }

    public function changePass()
    {
        $config = require __DIR__ . '/../../conf/sso.php';
        header('Location: ' . $config['change_password_url'], true, 302);
        exit;
    }

    public function savePass() { return $this->changePass(); }
    public function saveWeakPass() { return $this->changePass(); }
}
