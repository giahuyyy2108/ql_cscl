<?php

declare(strict_types=1);

/**
 * Read the deployment profile without relying on request or proxy headers.
 * The optional array also allows the profile to be tested without changing env.php.
 */
function qlcsclEnvironment(?array $settings = null): array
{
    if ($settings === null) {
        $file = __DIR__ . '/env.php';
        if (!is_file($file)) {
            throw new RuntimeException('Missing conf/env.php. Copy conf/env.example.php to conf/env.php and select the environment.');
        }
        $settings = require $file;
        if (!is_array($settings)) {
            throw new RuntimeException('Invalid conf/env.php configuration.');
        }
    }

    $name = $settings['environment'] ?? null;
    if (!in_array($name, ['local', 'production'], true) || !is_array($settings[$name] ?? null)) {
        throw new RuntimeException('Invalid environment in conf/env.php. Use local or production.');
    }

    $profile = $settings[$name];
    foreach (['base_url', 'sso_url'] as $key) {
        $url = $profile[$key] ?? null;
        $parts = is_string($url) ? parse_url(trim($url)) : false;
        if ($parts === false || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
            || preg_match('/[\x00-\x20\x7f]/', trim($url))) {
            throw new RuntimeException('Invalid ' . $key . ' in conf/env.php.');
        }
        $profile[$key] = rtrim(trim($url), '/') . '/';
    }

    return $profile;
}
