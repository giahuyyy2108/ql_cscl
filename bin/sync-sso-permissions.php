<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/conf/config.php';
require_once dirname(__DIR__) . '/web_src/sso/PermissionSync.php';

try {
    $result = \App\SSO\PermissionSync::run(require dirname(__DIR__) . '/conf/sso.php');
    echo 'Broker ' . $result['broker_id'] . ': synchronized ' . $result['synced'] . " permissions.\n";
} catch (\Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
    exit(1);
}
