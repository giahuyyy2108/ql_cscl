<?php

declare(strict_types=1);

namespace App\SSO;

use Jasny\SSO\Broker\Broker;
use Jasny\SSO\Broker\RequestException;

final class SsoClient
{
    private Broker $broker;
    private string $tokenDirectory;

    public function __construct(array $config)
    {
        require_once __DIR__ . '/JsonTokenStore.php';
        $this->tokenDirectory = $config['token_directory'] ?? 'C:/xampp/private/ql-test-sso-tokens';
        $this->broker = (new Broker($config['server_url'], $config['broker_id'], $config['broker_secret']))
            ->withTokenIn(new JsonTokenStore($this->tokenDirectory));
        if (extension_loaded('curl')) {
            require_once __DIR__ . '/BoundedCurl.php';
            $this->broker = $this->broker->withCurl(new BoundedCurl());
        } else {
            require_once __DIR__ . '/StreamCurl.php';
            $this->broker = $this->broker->withCurl(new StreamCurl());
        }
    }

    public function user(): ?array
    {
        $identity = $this->identity();
        return $identity && !empty($identity['authorized']) && is_array($identity['user'] ?? null)
            ? $identity['user'] : null;
    }

    /** Full broker-scoped identity, including centrally managed permissions. */
    public function identity(bool $allowAttach = true): ?array
    {
        if (isset($_GET['sso_reset'])) {
            $this->broker->clearToken();
            $this->redirectToCleanUrl();
        }

        if (isset($_GET['sso_verify'])) {
            try {
                $this->broker->verify((string)$_GET['sso_verify']);
            } catch (RequestException $exception) {
                throw new \RuntimeException('Khong the xac minh phien SSO.', 0, $exception);
            }
            unset($_SESSION['sso_attach_tries'], $_SESSION['sso_attach_started_at']);
            $this->redirectToCleanUrl();
        }

        if (!$this->broker->isAttached()) {
            if (!$allowAttach) return null;
            $now = time();
            if ($now - (int)($_SESSION['sso_attach_started_at'] ?? 0) > 90) {
                $_SESSION['sso_attach_started_at'] = $now;
                $_SESSION['sso_attach_tries'] = 0;
            }
            if ((int)($_SESSION['sso_attach_tries'] ?? 0) >= 3) {
                throw new \RuntimeException('Khong the khoi tao phien SSO sau nhieu lan thu.');
            }
            ++$_SESSION['sso_attach_tries'];
            $returnUrl = $this->cleanCurrentUrl();
            header('Location: ' . $this->broker->getAttachUrl(['return_url' => $returnUrl]), true, 302);
            exit;
        }

        try {
            $result = $this->broker->request('GET', 'api/me.php');
            if (is_array($result) && !empty($result['authenticated'])) {
                if (($result['broker'] ?? '') !== $this->broker->getBrokerId()) {
                    throw new \RuntimeException('SSO tra ve broker khong khop.');
                }

                unset($_SESSION['sso_attach_tries'], $_SESSION['sso_attach_started_at']);
                return $result;
            }

            $this->broker->clearToken();
            throw new \RuntimeException('Phien SSO da het han. Vui long thu lai.', 401);
        } catch (RequestException $exception) {
            if (in_array($exception->getCode(), [401, 403], true)) {
                $this->broker->clearToken();
            }
            throw new \RuntimeException('Dich vu SSO tam thoi khong kha dung.', $exception->getCode(), $exception);
        }
    }

    public function logout(): void
    {
        if ($this->broker->isAttached()) {
            try {
                $this->broker->request('POST', 'api/logout.php');
            } catch (RequestException $exception) {
                // Local logout must still complete when the IdP is unavailable.
            }
        }
        $this->broker->clearToken();
    }

    public function migrateSession(string $previousSessionId): void
    {
        (new JsonTokenStore($this->tokenDirectory))->migrateFrom($previousSessionId);
    }

    public function clearLocalToken(): void
    {
        $this->broker->clearToken();
    }

    private function redirectToCleanUrl(): void
    {
        header('Location: ' . $this->cleanCurrentUrl(), true, 302);
        exit;
    }

    private function cleanCurrentUrl(): string
    {
        $baseUrl = rtrim(_DEFAULT_URL_, '/') . '/';
        $parts = parse_url($_SERVER['REQUEST_URI'] ?? '/');
        $path = $parts['path'] ?? '/';

        // The reverse proxy may forward the public root to the legacy /ql_cscl mount.
        $path = preg_replace('~^/ql_cscl(?=/|$)~i', '', $path, 1);
        $basePath = rtrim((string)parse_url($baseUrl, PHP_URL_PATH), '/');
        if ($basePath !== '' && strcasecmp($basePath, '/ql_cscl') !== 0
            && ($path === $basePath || str_starts_with($path, $basePath . '/'))) {
            $path = substr($path, strlen($basePath));
        }

        parse_str($parts['query'] ?? '', $query);
        unset($query['sso_verify'], $query['sso_reset']);

        return $baseUrl . ltrim($path, '/')
            . ($query ? '?' . http_build_query($query) : '');
    }
}
