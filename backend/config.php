<?php
declare(strict_types=1);

/* Local database settings live in config.local.php, which is ignored by git.
 * A protected local file takes precedence, so InfinityFree credentials never
 * need to be committed with the application. */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

$localConfig = __DIR__ . '/config.local.php';
if (is_file($localConfig)) {
    $config = require $localConfig;
    if (is_array($config)) return $config;
}

return [
    'db_host' => '',
    'db_name' => '',
    'db_user' => '',
    'db_password' => '',
    'session_days' => 30,
    'app_origin' => '',
];
