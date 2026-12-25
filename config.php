
<?php

// ==========================================
// ALGEMENE APP-INSTELLINGEN
// ==========================================

const APP_NAME = 'Verlofuren';
const REMEMBER_COOKIE = 'verlofuren_remember';

// Standaard werktijden
const APP_DEFAULT_START_TIME = '08:45';
const APP_DEFAULT_END_TIME = '16:30';

// Verlofuren
const APP_ANNUAL_ALLOWANCE = 193.75;
const APP_DEFAULT_LEAVE_DAY_HOURS = 7.75;

// Tijd-voor-tijd
const APP_DEFAULT_CREDIT_MINUTES = 15;
const APP_MIN_CREDIT_MINUTES = 15;

// Uitbetalingen
const APP_MAX_PAYOUT_HOURS = 1000;

// API
const APP_API_URL = 'api.php';

// Taal en kalender
const APP_LOCALE = 'nl';
const APP_DATE_LOCALE = 'nl-NL';
const APP_WEEK_START = 1;
const APP_CALENDAR_VIEW = 'dayGridMonth';
const APP_CALENDAR_HEIGHT = 'auto';


// ==========================================
// CENTRALE BEVEILIGING
// ==========================================

require_once __DIR__ . '/security.php';


// ==========================================
// DATABASE-INSTELLINGEN
// ==========================================

const DB_HOST = '127.0.0.1';
const DB_NAME = 'verlofuren';
const DB_USER = 'root';
const DB_PASS = '';


// ==========================================
// DATABASEVERBINDING
// ==========================================

function db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST .
            ';dbname=' . DB_NAME .
            ';charset=utf8mb4';

        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    return $pdo;
}


// ==========================================
// VEILIGE HTML-UITVOER
// ==========================================

function e(?string $value): string
{
    return htmlspecialchars(
        $value ?? '',
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}


// ==========================================
// MELDINGEN
// ==========================================

function set_flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = [
        'message' => $message,
        'type' => $type
    ];
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function flash_html(): string
{
    if (empty($_SESSION['flash'])) {
        return '';
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);

    return '<div class="alert ' . e($flash['type']) . '">' .
        e($flash['message']) . '</div>';
}

