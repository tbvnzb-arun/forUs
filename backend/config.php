<?php
declare(strict_types=1);

/* Fill these in from InfinityFree's MySQL Databases page. Do not put a real
 * database password in a public repository. This file is blocked from direct
 * web access by backend/.htaccess and the guard below. */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

return [
    'db_host' => 'sqlXXX.infinityfree.com',
    'db_name' => 'if0_XXXXXXXX_forus',
    'db_user' => 'if0_XXXXXXXX',
    'db_password' => 'PUT_YOUR_DATABASE_PASSWORD_HERE',
    'session_days' => 30,
    'app_origin' => '', // Optional exact origin if you later host the UI elsewhere.
];
