<?php
// INERT TEMPLATE: this file is never loaded automatically.
// After separate approval, merge into config/database.local.php in this workspace only.
// Environment variables take precedence. Never put real secrets in this example.
return [
    'DB_MODE' => 'local',
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => '3306',
    'DB_NAME' => 't4y_codex_test',
    'DB_USER' => 't4y_codex_test_user',
    'DB_PASSWORD' => '', // Supply a private local-only password before future use.
    'DB_SSL_CA' => '',
    'APP_KEY_FILE' => dirname(__DIR__) . '/storage/development/app.key',
    'T4Y_BASE_URL' => 'http://localhost/T4Y_Codex/index.php',
    'T4Y_DEBUG' => '0',
];
