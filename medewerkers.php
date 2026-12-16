<?php
require_once __DIR__ . '/config.php';

$user = require_login();
require_admin($user);

$error = '';

$allDepartments = db()->query('SELECT id, name FROM departments ORDER BY name')->fetchAll();

$departmentsPerPage = 5;
$totalDepartments = count($allDepartments);
$totalDepartmentPages = max(1, (int)ceil($totalDepartments / $departmentsPerPage));
$departmentPage = filter_input(INPUT_GET, 'department_page', FILTER_VALIDATE_INT);
$departmentPage = $departmentPage && $departmentPage > 0 ? $departmentPage : 1;
$departmentPage = min($departmentPage, $totalDepartmentPages);
$departmentOffset = ($departmentPage - 1) * $departmentsPerPage;
$departments = array_slice($allDepartments, $departmentOffset, $departmentsPerPage);

$currentYear = (int)date('Y');
$yearStart = $currentYear . '-01-01';
$nextYearStart = ($currentYear + 1) . '-01-01';

$scheduleFields = [
    'monday' => 'Maandag',
    'tuesday' => 'Dinsdag',
    'wednesday' => 'Woensdag',
    'thursday' => 'Donderdag',
    'friday' => 'Vrijdag',
    'saturday' => 'Zaterdag',
    'sunday' => 'Zondag'
];

/*
|--------------------------------------------------------------------------
| Formulieren verwerken
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = $_POST['action'] ?? '';

    $workNumber = trim($_POST['work_number'] ?? '');

    if ($workNumber === '') {
        $workNumber = null;
    }

    if ($workNumber !== null && mb_strlen($workNumber) > 50) {
        $error = 'Het werknummer mag maximaal 50 tekens bevatten.';
    }

    if ($action === 'create_department' && !$error) {
        $departmentName = trim($_POST['department_name'] ?? '');
        if ($departmentName === '' || mb_strlen($departmentName) > 100) {
            $error = 'Vul een afdelingsnaam in van maximaal 100 tekens.';
        } else {
            try {
                db()->prepare('INSERT INTO departments (name) VALUES (?)')->execute([$departmentName]);
                set_flash('Afdeling is toegevoegd.');
                redirect('medewerkers.php');
            } catch (PDOException $e) {
                $error = $e->getCode() === '23000' ? 'Deze afdeling bestaat al.' : 'Afdeling toevoegen is niet gelukt.';
            }
        }
    }

    if ($action === 'update_department' && !$error) {
        $departmentId = filter_var($_POST['department_id'] ?? null, FILTER_VALIDATE_INT);
        $departmentName = trim($_POST['department_name'] ?? '');
        if (!$departmentId || $departmentId <= 0 || $departmentName === '' || mb_strlen($departmentName) > 100) {
            $error = 'Vul een geldige afdelingsnaam in.';
        } else {
            try {
                db()->prepare('UPDATE departments SET name = ? WHERE id = ?')->execute([$departmentName, $departmentId]);
                set_flash('Afdeling is bijgewerkt.');
                redirect('medewerkers.php');
            } catch (PDOException $e) {
                $error = $e->getCode() === '23000' ? 'Deze afdelingsnaam bestaat al.' : 'Afdeling wijzigen is niet gelukt.';
            }
        }
    }

    if ($action === 'delete_department' && !$error) {
        $departmentId = filter_var($_POST['department_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$departmentId || $departmentId <= 0) {
            $error = 'Ongeldige afdeling geselecteerd.';
        } else {
            try {
                db()->beginTransaction();
                db()->prepare('UPDATE users SET department_id = NULL WHERE department_id = ?')->execute([$departmentId]);
                db()->prepare('DELETE FROM departments WHERE id = ?')->execute([$departmentId]);
                db()->commit();
                set_flash('Afdeling verwijderd. Medewerkers zijn niet verwijderd.');
                redirect('medewerkers.php');
            } catch (Throwable $e) {
                if (db()->inTransaction()) db()->rollBack();
                $error = 'Afdeling verwijderen is niet gelukt.';
            }
        }
    }

    if ($action === 'create' && !$error) {
        $name = trim($_POST['name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';
        $departmentId = filter_var($_POST['department_id'] ?? '', FILTER_VALIDATE_INT);
        $departmentId = $departmentId && $departmentId > 0 ? $departmentId : null;
        if ($departmentId !== null) {
            $checkDepartment = db()->prepare('SELECT COUNT(*) FROM departments WHERE id = ?');
            $checkDepartment->execute([$departmentId]);
            if (!(int)$checkDepartment->fetchColumn()) $error = 'Selecteer een geldige afdeling.';
        }

        $allowance = filter_var(
            $_POST['allowance_hours'] ?? null,
            FILTER_VALIDATE_FLOAT
        );

        $leaveDayHours = filter_var(
            $_POST['leave_day_hours'] ?? null,
            FILTER_VALIDATE_FLOAT
        );

        if ($name === '' || mb_strlen($name) > 120) {
            $error = 'Vul een geldige naam in.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Vul een geldig e-mailadres in.';
        } elseif (strlen($password) < 10) {
            $error = 'Het wachtwoord moet minimaal 10 tekens bevatten.';
        } elseif ($allowance === false || $allowance < 0 || $allowance > 5000) {
            $error = 'Vul een geldig jaarlijks verlofrecht in.';
        } elseif (
            $leaveDayHours === false ||
            $leaveDayHours <= 0 ||
            $leaveDayHours > 24
        ) {
            $error = 'Vul een geldig aantal uren per verlofdag in.';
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
                    ) VALUES (
                        ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
                    )'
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

    if ($action === 'update' && !$error) {
        $id = filter_var(
            $_POST['id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $allowance = filter_var(
            $_POST['allowance_hours'] ?? null,
            FILTER_VALIDATE_FLOAT
        );

        $leaveDayHours = filter_var(
            $_POST['leave_day_hours'] ?? null,
            FILTER_VALIDATE_FLOAT
        );
        $departmentId = filter_var($_POST['department_id'] ?? '', FILTER_VALIDATE_INT);
        $departmentId = $departmentId && $departmentId > 0 ? $departmentId : null;
        if ($departmentId !== null) {
            $checkDepartment = db()->prepare('SELECT COUNT(*) FROM departments WHERE id = ?');
            $checkDepartment->execute([$departmentId]);
            if (!(int)$checkDepartment->fetchColumn()) $error = 'Selecteer een geldige afdeling.';
        }

        if (!$id || $id <= 0) {
            $error = 'Ongeldige medewerker geselecteerd.';
        } elseif ($id === (int)$user['id']) {
            $error = 'Je kunt je eigen instellingen hier niet wijzigen.';
        } elseif ($allowance === false || $allowance < 0 || $allowance > 5000) {
            $error = 'Vul een geldig jaarlijks verlofrecht in.';
        } elseif (
            $leaveDayHours === false ||
            $leaveDayHours <= 0 ||
            $leaveDayHours > 24
        ) {
            $error = 'Vul een geldig aantal uren per verlofdag in.';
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
                    'UPDATE users
                     SET department_id = ?,
                         work_number = ?,
                         allowance_hours = ?,
                         leave_day_hours = ?,
                         monday_hours = ?,
                         tuesday_hours = ?,
                         wednesday_hours = ?,
                         thursday_hours = ?,
                         friday_hours = ?,
                         saturday_hours = ?,
                         sunday_hours = ?
                     WHERE id = ?'
                );

                $stmt->execute([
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
                    $schedule['sunday_hours'],
                    $id
                ]);

                set_flash('Medewerker is succesvol bijgewerkt.');
                redirect('medewerkers.php');

            } catch (PDOException $e) {
                $error = 'Er ging iets mis bij het wijzigen van de medewerker.';
            }
        }
    }

    if (!in_array($action, ['create', 'update', 'create_department', 'update_department', 'delete_department'], true) && !$error) {
        $error = 'Ongeldige actie.';
    }
}

/*
|--------------------------------------------------------------------------
| Brugdag berekenen
|--------------------------------------------------------------------------
*/

function get_bridge_day(int $year): string
{
    $easter = new DateTimeImmutable('@' . easter_date($year));

    $easter = $easter->setTimezone(
        new DateTimeZone('Europe/Amsterdam')
    );

    return $easter
        ->modify('+41 days')
        ->format('Y-m-d');
}

$bridgeDate = get_bridge_day($currentYear);

/*
|--------------------------------------------------------------------------
| Medewerkers ophalen met jaarberekening
|--------------------------------------------------------------------------
*/

$employeesStmt = db()->prepare("
    SELECT
        u.*,
        d.name AS department_name,

        COALESCE(
            (
                SELECT SUM(l.hours)
                FROM leave_entries l
                WHERE l.user_id = u.id
                  AND l.booking_type = 'leave'
                  AND l.start_date >= ?
                  AND l.start_date < ?
            ),
            0
        ) AS used_hours,

        COALESCE(
            (
                SELECT SUM(tc.minutes)
                FROM time_credits tc
                WHERE tc.user_id = u.id
                  AND tc.work_date >= ?
                  AND tc.work_date < ?
            ),
            0
        ) AS credit_minutes,

        (
            SELECT COUNT(*)
            FROM leave_entries l
            WHERE l.user_id = u.id
              AND l.booking_type = 'leave'
              AND l.start_date <= ?
              AND l.end_date >= ?
        ) AS bridge_already_booked

    FROM users u
    LEFT JOIN departments d ON d.id = u.department_id
    ORDER BY role DESC, name
");

$employeesStmt->execute([
    $yearStart,
    $nextYearStart,
    $yearStart,
    $nextYearStart,
    $bridgeDate,
    $bridgeDate
]);

$employees = $employeesStmt->fetchAll();

$csrf = csrf_token();
?>

<!doctype html>
<html lang="nl">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">

    <title>Medewerkers - Verlofuren</title>

    <link rel="stylesheet" href="assets/style.css">
</head>

<body>

<header class="topbar">

    <a class="brand" href="index.php">
        <span class="brand-mark small-mark">V</span>
        Verlofuren
    </a>

    <nav>
        <a href="index.php">Kalender</a>
        <a href="export.php">Export CSV</a>
        <a href="logout.php">Uitloggen</a>
    </nav>

</header>

<main class="container narrow-container">

    <div class="page-heading">
        <div>
            <p class="eyebrow">BEHEER</p>
            <h1>Medewerkers</h1>
            <p class="muted">
                Maak accounts aan en stel saldo, werknummer en werkrooster in.
            </p>
        </div>
    </div>

    <?= flash_html() ?>

    <?php if ($error): ?>
        <div class="alert error">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <!-- Afdelingen beheren -->
    <section class="panel departments-panel">
        <div class="departments-heading">
            <div>
                <h2>Afdelingen beheren</h2>
                <p class="muted small">Voeg afdelingen toe of wijzig en verwijder bestaande afdelingen.</p>
            </div>
            <span class="department-count">
                <?= $totalDepartments ?> afdelingen
            </span>
        </div>

        <form method="post" class="department-create-form">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="create_department">

            <label>
                Nieuwe afdeling
                <input name="department_name" maxlength="100" required placeholder="Bijvoorbeeld: Verkoop">
            </label>

            <button class="button" type="submit">+ Afdeling toevoegen</button>
        </form>

        <div class="department-list">
            <?php foreach ($departments as $department): ?>
                <div class="department-row">
                    <form method="post" class="department-edit-form">
                        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                        <input type="hidden" name="action" value="update_department">
                        <input type="hidden" name="department_id" value="<?= (int)$department['id'] ?>">

                        <label>
                            Afdelingsnaam
                            <input name="department_name" maxlength="100" required value="<?= e($department['name']) ?>">
                        </label>

                        <button class="button small-button department-save" type="submit">Opslaan</button>
                    </form>

                    <form method="post" class="department-delete-form" onsubmit="return confirm('Afdeling verwijderen? Medewerkers blijven bestaan, maar krijgen geen afdeling.');">
                        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                        <input type="hidden" name="action" value="delete_department">
                        <input type="hidden" name="department_id" value="<?= (int)$department['id'] ?>">
                        <button class="button small-button department-delete" type="submit">Verwijderen</button>
                    </form>
                </div>
            <?php endforeach; ?>

            <?php if (empty($allDepartments)): ?>
                <p class="department-empty">Er zijn nog geen afdelingen aangemaakt.</p>
            <?php endif; ?>
        </div>

        <?php if ($totalDepartmentPages > 1): ?>
            <nav class="department-pagination" aria-label="Navigatie afdelingen">
                <span class="department-pagination-info">
                    Pagina <?= $departmentPage ?> van <?= $totalDepartmentPages ?>
                </span>

                <div class="department-pagination-pages">
                    <?php if ($departmentPage > 1): ?>
                        <a class="department-page-link department-page-arrow"
                           href="?department_page=<?= $departmentPage - 1 ?>"
                           aria-label="Vorige pagina">&lsaquo;</a>
                    <?php endif; ?>

                    <?php for ($page = 1; $page <= $totalDepartmentPages; $page++): ?>
                        <a class="department-page-link <?= $page === $departmentPage ? 'active' : '' ?>"
                           href="?department_page=<?= $page ?>"
                           <?= $page === $departmentPage ? 'aria-current="page"' : '' ?>>
                            <?= $page ?>
                        </a>
                    <?php endfor; ?>

                    <?php if ($departmentPage < $totalDepartmentPages): ?>
                        <a class="department-page-link department-page-arrow"
                           href="?department_page=<?= $departmentPage + 1 ?>"
                           aria-label="Volgende pagina">&rsaquo;</a>
                    <?php endif; ?>
                </div>
            </nav>
        <?php endif; ?>
    </section>

    <!-- Nieuwe medewerker -->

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
                            <option value="<?= (int)$department['id'] ?>"><?= e($department['name']) ?></option>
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

    <!-- Bestaande medewerkers -->

    <section class="panel">

        <h2>Saldo en werkrooster</h2>

        <p class="muted small">
            Saldo voor kalenderjaar <?= $currentYear ?>.
        </p>

        <div class="table-wrap">

            <table>

                <thead>
                    <tr>
                        <th>Medewerker</th>
                        <th>Rol</th>
                        <th>Verlof gebruikt</th>
                        <th>Tijd-voor-tijd</th>
                        <th>Resterend saldo</th>
                        <th>Instellingen</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($employees as $emp): ?>

                        <?php
                        $allowance = (float)$emp['allowance_hours'];
                        $usedHours = (float)$emp['used_hours'];
                        $creditHours = (int)$emp['credit_minutes'] / 60;

                        $leaveDayHours = (float)$emp['leave_day_hours'];

                        if ($leaveDayHours <= 0) {
                            $leaveDayHours = 7.75;
                        }

                        if ((int)$emp['bridge_already_booked'] === 0) {
                            $usedHours += $leaveDayHours;
                        }

                        $remaining = $allowance + $creditHours - $usedHours;

                        $roleLabel = $emp['role'] === 'admin'
                            ? 'Beheerder'
                            : 'Medewerker';
                        ?>

                        <tr>

                            <td>
                                <strong>
                                    <?= e($emp['name']) ?>
                                </strong>
                                <br>
                                <span class="muted small">
                                    <?= !empty($emp['department_name']) ? e($emp['department_name']) : 'Geen afdeling' ?>
                                </span>

                                <br>

                                <span class="muted small">
                                    <?= e($emp['email']) ?>
                                </span>

                                <br>

                                <span class="muted small">
                                    Werknummer:
                                    <?= !empty($emp['work_number'])
                                        ? e($emp['work_number'])
                                        : 'Niet ingevuld' ?>
                                </span>
                            </td>

                            <td>
                                <?= e($roleLabel) ?>
                            </td>

                            <td>
                                <?= number_format($usedHours, 2, ',', '.') ?> u
                            </td>

                            <td>
                                <?= number_format($creditHours, 2, ',', '.') ?> u
                            </td>

                            <td>
                                <strong class="<?= $remaining < 0 ? 'negative' : '' ?>">
                                    <?= number_format($remaining, 2, ',', '.') ?> u
                                </strong>
                            </td>

                            <td>

                                <?php if ((int)$emp['id'] === (int)$user['id']): ?>

                                    <span class="muted small">
                                        Eigen account
                                    </span>

                                <?php else: ?>

                                    <details>

                                        <summary>Wijzigen</summary>

                                        <form
                                            method="post"
                                            class="compact-form"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf"
                                                value="<?= e($csrf) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="update"
                                            >

                                            <input
                                                type="hidden"
                                                name="id"
                                                value="<?= (int)$emp['id'] ?>"
                                            >

                                            <label>
                                                Afdeling
                                                <select name="department_id">
                                                    <option value="">Geen afdeling</option>
                                                    <?php foreach ($allDepartments as $department): ?>
                                                        <option value="<?= (int)$department['id'] ?>" <?= (int)($emp['department_id'] ?? 0) === (int)$department['id'] ? 'selected' : '' ?>><?= e($department['name']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>

                                            <label>
                                                Werknummer

                                                <input
                                                    type="text"
                                                    name="work_number"
                                                    maxlength="50"
                                                    value="<?= e($emp['work_number'] ?? '') ?>"
                                                    placeholder="Bijvoorbeeld 1024"
                                                >
                                            </label>

                                            <label>
                                                Jaarlijks verlofrecht

                                                <input
                                                    type="number"
                                                    name="allowance_hours"
                                                    min="0"
                                                    max="5000"
                                                    step="0.25"
                                                    value="<?= e((string)$emp['allowance_hours']) ?>"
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
                                                    value="<?= e((string)$emp['leave_day_hours']) ?>"
                                                    required
                                                >
                                            </label>

                                            <div class="week-grid">

                                                <?php foreach ($scheduleFields as $field => $label): ?>

                                                    <label>
                                                        <?= e(substr($label, 0, 2)) ?>

                                                        <input
                                                            type="number"
                                                            name="<?= e($field) ?>_hours"
                                                            min="0"
                                                            max="24"
                                                            step="0.25"
                                                            value="<?= e((string)$emp[$field . '_hours']) ?>"
                                                            required
                                                        >
                                                    </label>

                                                <?php endforeach; ?>

                                            </div>

                                            <button
                                                class="button small-button"
                                                type="submit"
                                            >
                                                Opslaan
                                            </button>

                                        </form>

                                    </details>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

</body>
</html>
