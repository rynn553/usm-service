<?php

declare(strict_types=1);
require __DIR__ . '/includes/auth.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Use the Sign Out button to sign out.');
}
if (!valid_csrf()) {
    http_response_code(403);
    exit('Invalid form session. Refresh the page and try again.');
}
$_SESSION = [];
$params = session_get_cookie_params();
setcookie(session_name(), '', [
    'expires' => time() - 42000,
    'path' => $params['path'],
    'secure' => $params['secure'],
    'httponly' => $params['httponly'],
    'samesite' => $params['samesite'],
]);
session_destroy();
header('Location: ' . APP_BASE . '/login.php?logged_out=1');
exit;
