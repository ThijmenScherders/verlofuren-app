
<?php

require_once __DIR__ . '/config.php';

// ==========================================
// TOEGANG CONTROLEREN
// ==========================================

if (current_user()) {
    redirect('index.php');
}

$error = '';

// ==========================================
// REGISTRATIE VERWERKEN
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    require_post();
    verify_csrf();

    $name = $_POST['name'] ?? '';
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $passwordConfirm = $_POST['password_confirm'] ?? '';

    // Controleren of de invoer tekst is.
    if (
        !is_string($name) ||
        !is_string($email) ||
        !is_string($password) ||
        !is_string($passwordConfirm)
    ) {
        $error = 'Ongeldige invoer.';
    } else {

        $name = trim($name);
        $email = strtolower(trim($email));

        // ==================================
        // INVOER CONTROLEREN
        // ==================================

        if (
            $name === '' ||
            $email === '' ||
            $password === ''
        ) {
            $error = 'Vul alle verplichte velden in.';

        } elseif (
            mb_strlen($name) > 100
        ) {
            $error = 'Je naam mag maximaal 100 tekens bevatten.';

        } elseif (
            strlen($email) > 254 ||
            !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {
            $error = 'Vul een geldig e-mailadres in.';

        } elseif (
            strlen($password) < 8
        ) {
            $error = 'Je wachtwoord moet minimaal 8 tekens bevatten.';

        } elseif (
            $password !== $passwordConfirm
        ) {
            $error = 'De wachtwoorden komen niet overeen.';

        } else {

            try {

                // ==================================
                // CONTROLEREN OP BESTAAND ACCOUNT
                // ==================================

                $stmt = db()->prepare(
                    'SELECT id FROM users WHERE email = ? LIMIT 1'
                );

                $stmt->execute([$email]);

                if ($stmt->fetch()) {

                    $error = 'Er bestaat al een account met dit e-mailadres.';

                } else {

                    // ==================================
                    // WACHTWOORD VEILIG OPSLAAN
                    // ==================================

                    $passwordHash = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );

                    if ($passwordHash === false) {
                        throw new RuntimeException(
                            'Wachtwoord kon niet worden beveiligd.'
                        );
                    }

                    // ==================================
                    // ACCOUNT AANMAKEN
                    // ==================================

                    $stmt = db()->prepare(
                        'INSERT INTO users
                        (
                            name,
                            email,
                            password_hash,
                            role,
                            allowance_hours,
                            leave_day_hours
                        )
                        VALUES (?, ?, ?, ?, ?, ?)'
                    );

                    $stmt->execute([
                        $name,
                        $email,
                        $passwordHash,
                        'employee',
                        193.75,
                        7.75
                    ]);

                    set_flash(
                        'Je account is aangemaakt. Je kunt nu inloggen.'
                    );

                    redirect('login.php');
                }

            } catch (PDOException $exception) {

                error_log(
                    'Fout bij gebruikersregistratie: ' .
                    $exception->getMessage()
                );

                if ($exception->getCode() === '23000') {
                    $error = 'Er bestaat al een account met dit e-mailadres.';
                } else {
                    $error = 'Er ging iets mis bij het aanmaken van je account. Probeer het opnieuw.';
                }

            } catch (Throwable $exception) {

                error_log(
                    'Onverwachte fout bij registratie: ' .
                    $exception->getMessage()
                );

                $error = 'Er ging iets mis bij het aanmaken van je account. Probeer het opnieuw.';
            }
        }
    }
}

?>

<!doctype html>
<html lang="nl">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">

    <title>Account aanmaken - Verlofuren</title>

    <link rel="stylesheet" href="assets/style.css">
</head>

<body class="auth-page">

<main class="auth-card">

    <div class="brand-mark">V</div>

    <h1>Account aanmaken</h1>

    <p class="muted">
        Maak een account aan om je verlof te registreren.
    </p>

    <?php if ($error !== ''): ?>
        <div class="alert error">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <form method="post">

        <input
            type="hidden"
            name="csrf"
            value="<?= e(csrf_token()) ?>"
        >

        <label>
            Naam

            <input
                type="text"
                name="name"
                required
                maxlength="100"
                autocomplete="name"
                value="<?= e($_POST['name'] ?? '') ?>"
            >
        </label>

        <label>
            E-mailadres

            <input
                type="email"
                name="email"
                required
                maxlength="254"
                autocomplete="email"
                value="<?= e($_POST['email'] ?? '') ?>"
            >
        </label>

        <label>
            Wachtwoord

            <input
                type="password"
                name="password"
                required
                minlength="8"
                autocomplete="new-password"
            >
        </label>

        <label>
            Wachtwoord bevestigen

            <input
                type="password"
                name="password_confirm"
                required
                minlength="8"
                autocomplete="new-password"
            >
        </label>

        <button class="button" type="submit">
            Account aanmaken
        </button>

    </form>

    <a
        href="login.php"
        class="button"
        style="display: block; text-align: center; text-decoration: none; margin-top: 10px;"
    >
        Terug naar inloggen
    </a>

</main>

</body>
</html>
