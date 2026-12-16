

<?php

// ==========================================
// SESSIEBEVEILIGING
// ==========================================

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.use_trans_sid', '0');

session_name('verlofuren_session');

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Lax'
]);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}


// ==========================================
// EXTRA BEVEILIGING
// ==========================================

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');

header('Permissions-Policy: camera=(), microphone=(), geolocation=()');


// ==========================================
// CSRF-BEVEILIGING
// ==========================================

function csrf_token(): string {

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}


function verify_csrf(): void {

    $submittedToken = $_POST['csrf'] ?? '';
    $sessionToken = $_SESSION['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !is_string($sessionToken) ||
        $submittedToken === '' ||
        !hash_equals($sessionToken, $submittedToken)
    ) {
        http_response_code(403);
        exit('Beveiligingscontrole mislukt. Vernieuw de pagina en probeer opnieuw.');
    }
}


// ==========================================
// COOKIE VERWIJDEREN
// ==========================================

function security_delete_cookie(string $name): void {

    setcookie($name, '', [
        'expires' => time() - 3600,
        'path' => '/',
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax'
    ]);

    unset($_COOKIE[$name]);
}


// ==========================================
// POST-CONTROLE
// ==========================================

function require_post(): void {

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        exit('Deze actie is niet toegestaan.');
    }
}
