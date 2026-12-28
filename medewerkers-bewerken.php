
<?php

require_once __DIR__ . '/config.php';

$user = require_login();
require_admin($user);

$error = '';

$allDepartments = db()->query(
    'SELECT id, name FROM departments ORDER BY name'
)->fetchAll();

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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = $_POST['action'] ?? '';

    if ($action !== 'update') {
        $error = 'Ongeldige actie.';
    } else {
        $id = filter_var(
            $_POST['id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $workNumber = trim($_POST['work_number'] ?? '');
        $workNumber = $workNumber === '' ? null : $workNumber;

        $allowance = filter_var(
            $_POST['allowance_hours'] ?? null,
            FILTER_VALIDATE_FLOAT
        );

        $leaveDayHours = filter_var(
            $_POST['leave_day_hours'] ?? null,
            FILTER_VALIDATE_FLOAT
        );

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

        if (!$error) {
            if (!$id || $id <= 0) {
                $error = 'Ongeldige medewerker geselecteerd.';
            } elseif ($id === (int)$user['id']) {
                $error = 'Je kunt je eigen instellingen hier niet wijzigen.';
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
                redirect('medewerkers-bewerken.php');

            } catch (PDOException $e) {
                $error = 'Er ging iets mis bij het wijzigen van de medewerker.';
            }
        }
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
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Medewerkers aanpassen - Verlofuren</title>

    <link rel="stylesheet" href="assets/style.css">
</head>

<body>

<?php require_once __DIR__ . '/header.php'; ?>

<main class="container narrow-container">

    <div class="page-heading">
        <div>
            <p class="eyebrow">BEHEER</p>
            <h1>Medewerkers aanpassen</h1>
            <p class="muted">
                Bekijk medewerkers en pas hun verlofsaldo,
                werknummer, afdeling en werkrooster aan.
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
                                    <?= !empty($emp['department_name'])
                                        ? e($emp['department_name'])
                                        : 'Geen afdeling' ?>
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

                                        <form method="post" class="compact-form">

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
                                                        <option
                                                            value="<?= (int)$department['id'] ?>"
                                                            <?= (int)($emp['department_id'] ?? 0) === (int)$department['id']
                                                                ? 'selected'
                                                                : '' ?>
                                                        >
                                                            <?= e($department['name']) ?>
                                                        </option>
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

    <p class="requests-back-link">
        <a href="medewerkers.php" class="button secondary">
            Nieuwe medewerker aanmaken
        </a>
    </p>

</main>
<script src="assets/theme.js"></script>
</body>
</html>
