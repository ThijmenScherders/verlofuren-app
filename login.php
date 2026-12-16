
<?php
require_once __DIR__ . '/config.php';

if (current_user()) {
    redirect('index.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');

    $stmt = db()->prepare(
        'SELECT id, password_hash
         FROM users
         WHERE email = ?'
    );

    $stmt->execute([$email]);
    $row = $stmt->fetch();

    if ($row && password_verify($password, $row['password_hash'])) {

        // Centraal en veilig inloggen.
        security_login((int)$row['id']);

        // Optioneel 30 dagen ingelogd blijven.
        if (isset($_POST['remember']) && $_POST['remember'] === '1') {
            security_create_remember_token((int)$row['id']);
        } else {
            security_delete_cookie(REMEMBER_COOKIE);
        }

        redirect('index.php');
    }

    $error = 'E-mailadres of wachtwoord klopt niet.';
}
?>
<!doctype html>
<html lang="nl">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">

    <title>Inloggen - Verlofuren</title>

    <link rel="stylesheet" href="assets/style.css">
</head>

<body class="auth-page">

<main class="auth-card">

    <div class="brand-mark">V</div>

    <h1>Verlofuren</h1>

    <p class="muted">Log in om je verlof te plannen.</p>

    <?= flash_html() ?>

    <?= $error ? '<div class="alert error">' . e($error) . '</div>' : '' ?>

    <form method="post">

        <input
            type="hidden"
            name="csrf"
            value="<?= e(csrf_token()) ?>"
        >

        <label>
            E-mailadres

            <input
                type="email"
                name="email"
                required
                autocomplete="username"
            >
        </label>

        <label>
            Wachtwoord

            <input
                type="password"
                name="password"
                required
                autocomplete="current-password"
            >
        </label>

        <label class="check">
            <input
                type="checkbox"
                name="remember"
                value="1"
            >

            Ingelogd blijven (30 dagen)
        </label>

        <button class="button" type="submit">
            Inloggen
        </button>

    </form>

    <a
        href="registratie.php"
        class="button"
        style="display:block;text-align:center;text-decoration:none;margin-top:10px;"
    >
        Account aanmaken
    </a>

</main>

</body>
</html>
