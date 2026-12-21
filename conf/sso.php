<?php
$secretFile = getenv('QLCSCL_SSO_SECRETS_FILE') ?: dirname(__DIR__) . '/var/sso-secrets/sso.php';
$secrets = is_file($secretFile) ? require $secretFile : [];
$secret = getenv('QLCSCL_SSO_BROKER_SECRET') ?: ($secrets['broker_secret'] ?? '');
if ($secret === '') throw new RuntimeException('Thiếu broker secret của SSO cho ql_cscl.');

require_once __DIR__ . '/environment.php';
$environment = qlcsclEnvironment();

return [
    'server_url' => $environment['sso_url'] . 'attach.php',
    'change_password_url' => $environment['sso_url'] . 'change-password.php',
    'broker_id' => getenv('QLCSCL_SSO_BROKER_ID') ?: 'QL_CSCL',
    'broker_secret' => $secret,
    'token_directory' => dirname(__DIR__) . '/var/sso-tokens',
    'cookie_path' => parse_url(_DEFAULT_URL_, PHP_URL_PATH) ?: '/',
    'session_lifetime' => 28800,
];
