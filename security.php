

<?php

// ==========================================
// SESSIEBEVEILIGING
// ==========================================

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.use_trans_sid', '0');
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_samesite', 'Lax');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('verlofuren_session');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}


// ==========================================
// BEVEILIGINGSHEADERS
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

function csrf_token(): string
{
    if (
        empty($_SESSION['csrf_token']) ||
        !is_string($_SESSION['csrf_token'])
    ) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf(?string $submittedToken = null): void
{
    if ($submittedToken === null) {
        $submittedToken = $_POST['csrf'] ?? '';
    }

    $sessionToken = $_SESSION['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !is_string($sessionToken) ||
        $submittedToken === '' ||
        $sessionToken === '' ||
        !hash_equals($sessionToken, $submittedToken)
    ) {
        http_response_code(403);
        exit('Beveiligingscontrole mislukt. Vernieuw de pagina en probeer opnieuw.');
    }
}


// ==========================================
// HTTP-METHODE CONTROLEREN
// ==========================================

function require_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        exit('Deze actie is niet toegestaan.');
    }
}


// ==========================================
// COOKIEBEVEILIGING
// ==========================================

function security_cookie_options(int $expires): array
{
    $params = session_get_cookie_params();

    return [
        'expires' => $expires,
        'path' => $params['path'] ?: '/',
        'domain' => $params['domain'],
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax'
    ];
}

function security_delete_cookie(string $name): void
{
    setcookie($name, '', security_cookie_options(time() - 3600));
    unset($_COOKIE[$name]);
}


// ==========================================
// VEILIG INLOGGEN
// ==========================================

function security_login(int $userId): void
{
    if ($userId <= 0) {
        throw new InvalidArgumentException('Ongeldig gebruikersaccount.');
    }

    session_regenerate_id(true);

    $_SESSION = [];
    $_SESSION['user_id'] = $userId;

    // Een nieuwe CSRF-token na het inloggen.
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}


// ==========================================
// ONTHOUDEN VAN GEBRUIKER
// ==========================================

function security_create_remember_token(int $userId): void
{
    if ($userId <= 0) {
        throw new InvalidArgumentException('Ongeldig gebruikersaccount.');
    }

    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);

    db()->prepare(
        'UPDATE users
         SET remember_token_hash = ?,
             remember_expires = DATE_ADD(NOW(), INTERVAL 30 DAY)
         WHERE id = ?'
    )->execute([$tokenHash, $userId]);

    setcookie(
        REMEMBER_COOKIE,
        $token,
        security_cookie_options(time() + (30 * 24 * 60 * 60))
    );
}


// ==========================================
// HUIDIGE GEBRUIKER OPHALEN
// ==========================================

function current_user(): ?array
{
    if (!empty($_SESSION['user_id'])) {
        $stmt = db()->prepare(
            'SELECT id, name, email, role, work_number, allowance_hours,
                    leave_day_hours, monday_hours, tuesday_hours, wednesday_hours,
                    thursday_hours, friday_hours, saturday_hours, sunday_hours
             FROM users
             WHERE id = ?'
        );

        $stmt->execute([(int)$_SESSION['user_id']]);
        $user = $stmt->fetch();

        if ($user) {
            return $user;
        }

        unset($_SESSION['user_id']);
    }

    $cookie = $_COOKIE[REMEMBER_COOKIE] ?? '';

    if (
        is_string($cookie) &&
        preg_match('/^[a-f0-9]{64}$/', $cookie)
    ) {
        $stmt = db()->prepare(
            'SELECT id
             FROM users
             WHERE remember_token_hash = ?
               AND remember_expires > NOW()'
        );

        $stmt->execute([hash('sha256', $cookie)]);
        $row = $stmt->fetch();

        if ($row) {
            session_regenerate_id(true);

            $_SESSION['user_id'] = (int)$row['id'];
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            $stmt = db()->prepare(
                'SELECT id, name, email, role, work_number, allowance_hours,
                        leave_day_hours, monday_hours, tuesday_hours, wednesday_hours,
                        thursday_hours, friday_hours, saturday_hours, sunday_hours
                 FROM users
                 WHERE id = ?'
            );

            $stmt->execute([$_SESSION['user_id']]);
            $user = $stmt->fetch();

            if ($user) {
                return $user;
            }

            unset($_SESSION['user_id']);
        }

        security_delete_cookie(REMEMBER_COOKIE);
    }

    return null;
}


// ==========================================
// INLOGGEN VERPLICHTEN
// ==========================================

function require_login(): array
{
    $user = current_user();

    if (!$user) {
        redirect('login.php');
    }

    return $user;
}


// ==========================================
// BEHEERDERSCONTROLE
// ==========================================

// Voor API-acties: JSON-foutmelding.
function require_admin(array $user): void
{
    if (($user['role'] ?? '') !== 'admin') {
        http_response_code(403);

        header('Content-Type: application/json; charset=utf-8');

        echo json_encode([
            'ok' => false,
            'error' => 'Je hebt geen beheerdersrechten voor deze actie.'
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }
}


// Voor gewone pagina's: normale foutmelding.
function require_admin_page(array $user): void
{
    if (($user['role'] ?? '') !== 'admin') {
        http_response_code(403);
        exit('Je hebt geen toegang tot deze pagina.');
    }
}


// ==========================================
// VEILIG UITLOGGEN
// ==========================================

function logout_user(): void
{
    $userId = $_SESSION['user_id'] ?? null;
    $rememberToken = $_COOKIE[REMEMBER_COOKIE] ?? '';

    if ($userId) {
        db()->prepare(
            'UPDATE users
             SET remember_token_hash = NULL,
                 remember_expires = NULL
             WHERE id = ?'
        )->execute([(int)$userId]);

    } elseif (
        is_string($rememberToken) &&
        preg_match('/^[a-f0-9]{64}$/', $rememberToken)
    ) {
        db()->prepare(
            'UPDATE users
             SET remember_token_hash = NULL,
                 remember_expires = NULL
             WHERE remember_token_hash = ?'
        )->execute([hash('sha256', $rememberToken)]);
    }

    security_delete_cookie(REMEMBER_COOKIE);

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        setcookie(
            session_name(),
            '',
            security_cookie_options(time() - 42000)
        );
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}
