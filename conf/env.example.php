<?php

// Change only this value: 'local' or 'production'.
// Copy env.example.php to env.php on a new installation.
return [
    'environment' => 'local',

    'local' => [
        'base_url' => 'http://192.168.31.8/ql_cscl/',
        'sso_url' => 'http://sso.192.168.31.8.sslip.io/idp/',
    ],

    'production' => [
        'base_url' => 'https://cscl.bvtn.org.vn/',
        'sso_url' => 'http://192.168.0.195:8088/sso/idp/',
    ],
];
