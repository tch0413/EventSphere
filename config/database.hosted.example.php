<?php
// Copy to the ignored database.local.php only for an authorised synthetic hosted demo.
// Use values from the hosting control panel, never commit credentials or private keys.
return [
    'DB_MODE' => 'hosted_demo',
    'DB_HOST' => 'sql123.infinityfree.com', // example only
    'DB_PORT' => '3306',
    'DB_NAME' => 'if0_12345678_example', // example only; must match account prefix
    'DB_USER' => 'if0_12345678', // example only
    'DB_PASSWORD' => '', // required, populate privately
    'DB_SSL_CA' => '', // absolute trusted CA path if the provider supports verified MySQL TLS
    'HOSTED_DEMO_INTERNAL_DB_ACK' => '0', // set to 1 only after reviewing internal DB transport limitations
    'APP_KEY_FILE' => '', // retain the existing key; default storage/app.key must remain inaccessible over HTTP
    'T4Y_BASE_URL' => 'https://example.invalid/index.php', // replace with the actual HTTPS website URL
];
