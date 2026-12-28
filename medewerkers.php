
<?php

require_once __DIR__ . '/config.php';

$user = require_login();
require_admin($user);

$error = '';

$allDepartments = db()->query(
    'SELECT id, name FROM departments ORDER BY name'
)->fetchAll();

$scheduleFields = [
    'monday' => 'Maandag',
    'tuesday' => 'Dinsdag',
    'wednesday' => 'Woensdag',
    'thursday' => 'Donderdag',
    'friday' => 'Vrijdag',
    'saturday' => 'Zaterdag',
    'sunday' => 'Zondag'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = $_POST['action'] ?? '';

    if ($action !== 'create') {
        $error = 'Ongeldige actie.';
    } else {
        $name = trim($_POST['name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';

        $workNumber = trim($_POST['work_number'] ?? '');
        $workNumber = $workNumber === '' ? null : $workNumber;

        $departmentId = filter_var(
            $_POST['department_id'] ?? '',
            FILTER_VALIDATE_INT
        );

        $departmentId = $departmentId && $departmentId > 0
            ? $departmentId
            : null;

        if ($workNumber !== null && mb_strlen($workNumber) > 50) {
            $error = 'Het werknummer mag maximaal 50 tekens bevatten.';
        }

        if (!$error && $departmentId !== null) {
            $checkDepartment = db()->prepare(
                'SELECT COUNT(*) FROM departments WHERE id = ?'
            );

            $checkDepartment->execute([$departmentId]);

            if (!(int)$checkDepartment->fetchColumn()) {
                $error = 'Selecteer een geldige afdeling.';
            }
        }

        $allowance = filter_var(
            $_POST['allowance_hours'] ?? null,
            FILTER_VALIDATE_FLOAT
        );

        $leaveDayHours = filter_var(
            $_POST['leave_day_hours'] ?? null,
            FILTER_VALIDATE_FLOAT
        );

        if (!$error) {
            if ($name === '' || mb_strlen($name) > 120) {
                $error = 'Vul een geldige naam in.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Vul een geldig e-mailadres in.';
            } elseif (strlen($password) < 10) {
                $error = 'Het wachtwoord moet minimaal 10 tekens bevatten.';
            } elseif (
                $allowance === false ||
                $allowance < 0 ||
                $allowance > 5000
            ) {
                $error = 'Vul een geldig jaarlijks verlofrecht in.';
            } elseif (
                $leaveDayHours === false ||
                $leaveDayHours <= 0 ||
                $leaveDayHours > 24
            ) {
                $error = 'Vul een geldig aantal uren per verlofdag in.';
            }
        }

        $schedule = [];

        foreach ($scheduleFields as $field => $label) {
            $value = filter_var(
                $_POST[$field . '_hours'] ?? null,
                FILTER_VALIDATE_FLOAT
            );

            if ($value === false || $value < 0 || $value > 24) {
                $error = 'Vul geldige werkuren in voor ' . $label . '.';
                break;
            }

            $schedule[$field . '_hours'] = $value;
        }

        if (!$error) {
            try {
                $stmt = db()->prepare(
                    'INSERT INTO users (
                        name,
                        email,
                        password_hash,
                        role,
                        department_id,
                        work_number,
                        allowance_hours,
                        leave_day_hours,
                        monday_hours,
                        tuesday_hours,
                        wednesday_hours,
                        thursday_hours,
                        friday_hours,
                        saturday_hours,
                        sunday_hours
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );

                $stmt->execute([
                    $name,
                    $email,
                    password_hash($password, PASSWORD_DEFAULT),
                    'employee',
                    $departmentId,
                    $workNumber,
                    $allowance,
                    $leaveDayHours,
                    $schedule['monday_hours'],
                    $schedule['tuesday_hours'],
                    $schedule['wednesday_hours'],
                    $schedule['thursday_hours'],
                    $schedule['friday_hours'],
                    $schedule['saturday_hours'],
                    $schedule['sunday_hours']
                ]);

                set_flash('Medewerker is succesvol aangemaakt.');
                redirect('medewerkers.php');

            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    $error = 'Dit e-mailadres is al in gebruik.';
                } else {
                    $error = 'Er ging iets mis bij het aanmaken van de medewerker.';
                }
            }
        }
    }
}

$csrf = csrf_token();

?>

<!doctype html>
<html lang="nl">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Nieuwe medewerker - Verlofuren</title>

    <link rel="stylesheet" href="assets/style.css">
</head>

<body>

<?php require_once __DIR__ . '/header.php'; ?>

<main class="container narrow-container">

    <div class="page-heading">
        <div>
            <p class="eyebrow">BEHEER</p>
            <h1>Nieuwe medewerker</h1>
            <p class="muted">
                Maak een account aan en stel het verlofrecht en werkrooster in.
            </p>
        </div>
    </div>

    <?= flash_html() ?>

    <?php if ($error): ?>
        <div class="alert error">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <section class="panel">

        <h2>Nieuwe medewerker</h2>

        <form method="post">

            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="create">

            <div class="form-grid">

                <label>
                    Naam

                    <input
                        name="name"
                        required
                        maxlength="120"
                    >
                </label>

                <label>
                    Werknummer

                    <input
                        name="work_number"
                        maxlength="50"
                        placeholder="Bijvoorbeeld 1024"
                    >
                </label>

                <label>
                    Afdeling

                    <select name="department_id">
                        <option value="">Geen afdeling</option>

                        <?php foreach ($allDepartments as $department): ?>
                            <option value="<?= (int)$department['id'] ?>">
                                <?= e($department['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

            </div>

            <label>
                E-mailadres

                <input
                    type="email"
                    name="email"
                    required
                    maxlength="190"
                >
            </label>

            <label>
                Tijdelijk wachtwoord (minimaal 10 tekens)

                <input
                    type="password"
                    name="password"
                    minlength="10"
                    required
                >
            </label>

            <label>
                Jaarlijks verlofrecht in uren

                <input
                    type="number"
                    name="allowance_hours"
                    min="0"
                    max="5000"
                    step="0.25"
                    value="193.75"
                    required
                >
            </label>

            <label>
                Uren per verlofdag

                <input
                    type="number"
                    name="leave_day_hours"
                    min="0.01"
                    max="24"
                    step="0.01"
                    value="7.75"
                    required
                >
            </label>

            <h3>Werkuren per dag</h3>

            <p class="muted small">
                Gebruik 0 voor een vrije dag.
                Automatische berekening telt alle dagen volgens dit rooster.
            </p>

            <div class="week-grid">

                <?php foreach ($scheduleFields as $field => $label): ?>

                    <label>
                        <?= e($label) ?>

                        <input
                            type="number"
                            name="<?= e($field) ?>_hours"
                            min="0"
                            max="24"
                            step="0.25"
                            value="<?= in_array(
                                $field,
                                ['saturday', 'sunday'],
                                true
                            ) ? '0' : '7.75' ?>"
                            required
                        >
                    </label>

                <?php endforeach; ?>

            </div>

            <button class="button" type="submit">
                Medewerker aanmaken
            </button>

        </form>

    </section>

    <p class="requests-back-link">
        <a href="medewerkers-bewerken.php" class="button secondary">
            Naar medewerkers aanpassen
        </a>
    </p>

</main>
<script src="assets/theme.js"></script>
</body>
</html>
