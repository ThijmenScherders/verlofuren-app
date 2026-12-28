
<?php
require_once __DIR__ . '/config.php';

$user = require_login();
require_admin($user);

$error = '';
$departmentsPerPage = 5;

/*
|--------------------------------------------------------------------------
| Acties verwerken
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = $_POST['action'] ?? '';

    /*
    |--------------------------------------------------------------------------
    | Hoofdafdeling toevoegen
    |--------------------------------------------------------------------------
    */

    if ($action === 'create_department') {
        $departmentName = trim($_POST['department_name'] ?? '');

        if ($departmentName === '' || mb_strlen($departmentName) > 100) {
            $error = 'Vul een geldige naam in van maximaal 100 tekens.';
        } else {
            try {
                db()->prepare(
                    'INSERT INTO departments (name, parent_id) VALUES (?, NULL)'
                )->execute([$departmentName]);

                set_flash('Hoofdafdeling is toegevoegd.');
                redirect('afdelingen.php');

            } catch (PDOException $e) {
                $error = $e->getCode() === '23000'
                    ? 'Deze naam bestaat al.'
                    : 'Hoofdafdeling toevoegen is niet gelukt.';
            }
        }

    /*
    |--------------------------------------------------------------------------
    | Subfunctie toevoegen
    |--------------------------------------------------------------------------
    */

    } elseif ($action === 'create_position') {
        $parentId = filter_var(
            $_POST['parent_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $positionName = trim($_POST['position_name'] ?? '');

        if (!$parentId || $parentId <= 0) {
            $error = 'Selecteer een geldige hoofdafdeling.';
        } elseif ($positionName === '' || mb_strlen($positionName) > 100) {
            $error = 'Vul een geldige naam in van maximaal 100 tekens.';
        } else {
            $check = db()->prepare(
                'SELECT COUNT(*) FROM departments
                 WHERE id = ? AND parent_id IS NULL'
            );

            $check->execute([$parentId]);

            if (!(int)$check->fetchColumn()) {
                $error = 'De geselecteerde hoofdafdeling bestaat niet.';
            } else {
                try {
                    db()->prepare(
                        'INSERT INTO departments (name, parent_id)
                         VALUES (?, ?)'
                    )->execute([$positionName, $parentId]);

                    set_flash('Subfunctie is toegevoegd.');
                    redirect('afdelingen.php');

                } catch (PDOException $e) {
                    $error = $e->getCode() === '23000'
                        ? 'Deze naam bestaat al.'
                        : 'Subfunctie toevoegen is niet gelukt.';
                }
            }
        }

    /*
    |--------------------------------------------------------------------------
    | Hoofdafdeling wijzigen
    |--------------------------------------------------------------------------
    */

    } elseif ($action === 'update_department') {
        $departmentId = filter_var(
            $_POST['department_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $departmentName = trim($_POST['department_name'] ?? '');

        if (
            !$departmentId ||
            $departmentId <= 0 ||
            $departmentName === '' ||
            mb_strlen($departmentName) > 100
        ) {
            $error = 'Vul een geldige naam voor de hoofdafdeling in.';
        } else {
            try {
                $stmt = db()->prepare(
                    'UPDATE departments
                     SET name = ?
                     WHERE id = ? AND parent_id IS NULL'
                );

                $stmt->execute([$departmentName, $departmentId]);

                set_flash('Hoofdafdeling is bijgewerkt.');
                redirect('afdelingen.php');

            } catch (PDOException $e) {
                $error = $e->getCode() === '23000'
                    ? 'Deze naam bestaat al.'
                    : 'Hoofdafdeling wijzigen is niet gelukt.';
            }
        }

    /*
    |--------------------------------------------------------------------------
    | Subfunctie wijzigen
    |--------------------------------------------------------------------------
    */

    } elseif ($action === 'update_position') {
        $positionId = filter_var(
            $_POST['position_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $positionName = trim($_POST['position_name'] ?? '');

        if (
            !$positionId ||
            $positionId <= 0 ||
            $positionName === '' ||
            mb_strlen($positionName) > 100
        ) {
            $error = 'Vul een geldige naam voor de subfunctie in.';
        } else {
            try {
                $stmt = db()->prepare(
                    'UPDATE departments
                     SET name = ?
                     WHERE id = ? AND parent_id IS NOT NULL'
                );

                $stmt->execute([$positionName, $positionId]);

                set_flash('Subfunctie is bijgewerkt.');
                redirect('afdelingen.php');

            } catch (PDOException $e) {
                $error = $e->getCode() === '23000'
                    ? 'Deze naam bestaat al.'
                    : 'Subfunctie wijzigen is niet gelukt.';
            }
        }

    /*
    |--------------------------------------------------------------------------
    | Subfunctie verwijderen
    |--------------------------------------------------------------------------
    */

    } elseif ($action === 'delete_position') {
        $positionId = filter_var(
            $_POST['position_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$positionId || $positionId <= 0) {
            $error = 'Ongeldige subfunctie geselecteerd.';
        } else {
            try {
                db()->beginTransaction();

                db()->prepare(
                    'UPDATE users SET position_id = NULL WHERE position_id = ?'
                )->execute([$positionId]);

                db()->prepare(
                    'DELETE FROM departments
                     WHERE id = ? AND parent_id IS NOT NULL'
                )->execute([$positionId]);

                db()->commit();

                set_flash('Subfunctie verwijderd.');
                redirect('afdelingen.php');

            } catch (Throwable $e) {
                if (db()->inTransaction()) {
                    db()->rollBack();
                }

                $error = 'Subfunctie verwijderen is niet gelukt.';
            }
        }

    /*
    |--------------------------------------------------------------------------
    | Hoofdafdeling verwijderen
    |--------------------------------------------------------------------------
    */

    } elseif ($action === 'delete_department') {
        $departmentId = filter_var(
            $_POST['department_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$departmentId || $departmentId <= 0) {
            $error = 'Ongeldige hoofdafdeling geselecteerd.';
        } else {
            try {
                db()->beginTransaction();

                // Medewerkers van deze hoofdafdeling loskoppelen.
                db()->prepare(
                    'UPDATE users
                     SET department_id = NULL, position_id = NULL
                     WHERE department_id = ?'
                )->execute([$departmentId]);

                // Medewerkers met een subfunctie loskoppelen.
                db()->prepare(
                    'UPDATE users
                     SET position_id = NULL
                     WHERE position_id IN (
                         SELECT id FROM (
                             SELECT id
                             FROM departments
                             WHERE parent_id = ?
                         ) AS positions
                     )'
                )->execute([$departmentId]);

                // Eerst de subfuncties verwijderen.
                db()->prepare(
                    'DELETE FROM departments WHERE parent_id = ?'
                )->execute([$departmentId]);

                // Daarna de hoofdafdeling verwijderen.
                db()->prepare(
                    'DELETE FROM departments
                     WHERE id = ? AND parent_id IS NULL'
                )->execute([$departmentId]);

                db()->commit();

                set_flash(
                    'Hoofdafdeling en bijbehorende subfuncties verwijderd. Medewerkers blijven bestaan.'
                );

                redirect('afdelingen.php');

            } catch (Throwable $e) {
                if (db()->inTransaction()) {
                    db()->rollBack();
                }

                $error = 'Hoofdafdeling verwijderen is niet gelukt.';
            }
        }

    } else {
        $error = 'Ongeldige actie.';
    }
}

/*
|--------------------------------------------------------------------------
| Hoofdafdelingen ophalen
|--------------------------------------------------------------------------
*/

$allDepartments = db()->query(
    'SELECT id, name
     FROM departments
     WHERE parent_id IS NULL
     ORDER BY name'
)->fetchAll();

$totalDepartments = count($allDepartments);

$totalDepartmentPages = max(
    1,
    (int)ceil($totalDepartments / $departmentsPerPage)
);

$departmentPage = filter_input(
    INPUT_GET,
    'department_page',
    FILTER_VALIDATE_INT
);

$departmentPage = $departmentPage && $departmentPage > 0
    ? $departmentPage
    : 1;

$departmentPage = min($departmentPage, $totalDepartmentPages);

$departmentOffset = ($departmentPage - 1) * $departmentsPerPage;

$departments = array_slice(
    $allDepartments,
    $departmentOffset,
    $departmentsPerPage
);

/*
|--------------------------------------------------------------------------
| Subfuncties ophalen
|--------------------------------------------------------------------------
*/

$allPositions = db()->query(
    'SELECT id, name, parent_id
     FROM departments
     WHERE parent_id IS NOT NULL
     ORDER BY name'
)->fetchAll();

$positionsPerDepartment = [];

foreach ($allPositions as $position) {
    $positionsPerDepartment[(int)$position['parent_id']][] = $position;
}

$csrf = csrf_token();

?>

<!doctype html>
<html lang="nl">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Afdelingen - Verlofuren</title>

    <link rel="stylesheet" href="assets/style.css">
</head>

<body>

<?php require_once __DIR__ . '/header.php'; ?>

<main class="container narrow-container">

    <div class="page-heading">
        <div>
            <p class="eyebrow">BEHEER</p>
            <h1>Afdelingen</h1>
            <p class="muted">
                Beheer hoofdafdelingen en de bijbehorende subfuncties.
            </p>
        </div>
    </div>

    <?= flash_html() ?>

    <?php if ($error): ?>
        <div class="alert error">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <section class="panel departments-panel">

        <div class="departments-heading">
            <div>
                <h2>Hoofdafdelingen beheren</h2>
                <p class="muted small">
                    Voeg hoofdafdelingen toe, zoals Verkoop, Inkoop en Administratie.
                </p>
            </div>

            <span class="department-count">
                <?= $totalDepartments ?> hoofdafdelingen
            </span>
        </div>

        <form method="post" class="department-create-form">

            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="create_department">

            <label>
                Nieuwe hoofdafdeling

                <input
                    name="department_name"
                    maxlength="100"
                    required
                    placeholder="Bijvoorbeeld: Verkoop"
                >
            </label>

            <button class="button" type="submit">
                + Hoofdafdeling toevoegen
            </button>

        </form>

        <div class="department-list">

            <?php foreach ($departments as $department): ?>

                <?php
                $departmentId = (int)$department['id'];
                $positions = $positionsPerDepartment[$departmentId] ?? [];
                ?>

                <div class="department-row">

                    <div class="department-main">

                        <form method="post" class="department-edit-form">

                            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                            <input type="hidden" name="action" value="update_department">
                            <input type="hidden" name="department_id" value="<?= $departmentId ?>">

                            <label>
                                Hoofdafdeling

                                <input
                                    name="department_name"
                                    maxlength="100"
                                    required
                                    value="<?= e($department['name']) ?>"
                                >
                            </label>

                            <button
                                class="button small-button department-save"
                                type="submit"
                            >
                                Opslaan
                            </button>

                        </form>

                        <form
                            method="post"
                            class="department-delete-form"
                            onsubmit="return confirm('Hoofdafdeling en alle bijbehorende subfuncties verwijderen? Medewerkers blijven bestaan, maar worden losgekoppeld.');"
                        >

                            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                            <input type="hidden" name="action" value="delete_department">
                            <input type="hidden" name="department_id" value="<?= $departmentId ?>">

                            <button
                                class="button small-button department-delete"
                                type="submit"
                            >
                                Verwijderen
                            </button>

                        </form>

                    </div>

                    <div class="department-positions">

                        <h3>Subfuncties van <?= e($department['name']) ?></h3>

                        <?php if ($positions): ?>

                            <?php foreach ($positions as $position): ?>

                                <div class="department-position-row">

                                    <form method="post" class="department-edit-form">

                                        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                                        <input type="hidden" name="action" value="update_position">
                                        <input type="hidden" name="position_id" value="<?= (int)$position['id'] ?>">

                                        <label>
                                            Subfunctie

                                            <input
                                                name="position_name"
                                                maxlength="100"
                                                required
                                                value="<?= e($position['name']) ?>"
                                            >
                                        </label>

                                        <button
                                            class="button small-button department-save"
                                            type="submit"
                                        >
                                            Opslaan
                                        </button>

                                    </form>

                                    <form
                                        method="post"
                                        class="department-delete-form"
                                        onsubmit="return confirm('Deze subfunctie verwijderen? Medewerkers blijven bestaan, maar verliezen deze subfunctie.');"
                                    >

                                        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                                        <input type="hidden" name="action" value="delete_position">
                                        <input type="hidden" name="position_id" value="<?= (int)$position['id'] ?>">

                                        <button
                                            class="button small-button department-delete"
                                            type="submit"
                                        >
                                            Verwijderen
                                        </button>

                                    </form>

                                </div>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <p class="muted small">
                                Nog geen subfuncties toegevoegd.
                            </p>

                        <?php endif; ?>

                        <form method="post" class="department-create-form">

                            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                            <input type="hidden" name="action" value="create_position">
                            <input type="hidden" name="parent_id" value="<?= $departmentId ?>">

                            <label>
                                Nieuwe subfunctie

                                <input
                                    name="position_name"
                                    maxlength="100"
                                    required
                                    placeholder="Bijvoorbeeld: Verkoopmedewerker"
                                >
                            </label>

                            <button class="button small-button" type="submit">
                                + Subfunctie toevoegen
                            </button>

                        </form>

                    </div>

                </div>

            <?php endforeach; ?>

            <?php if ($totalDepartments === 0): ?>

                <p class="department-empty">
                    Er zijn nog geen hoofdafdelingen aangemaakt.
                </p>

            <?php endif; ?>

        </div>

        <?php if ($totalDepartmentPages > 1): ?>

            <nav class="department-pagination" aria-label="Navigatie afdelingen">

                <span class="department-pagination-info">
                    Pagina <?= $departmentPage ?> van <?= $totalDepartmentPages ?>
                </span>

                <div class="department-pagination-pages">

                    <?php if ($departmentPage > 1): ?>

                        <a
                            class="department-page-link department-page-arrow"
                            href="?department_page=<?= $departmentPage - 1 ?>"
                            aria-label="Vorige pagina"
                        >
                            &lsaquo;
                        </a>

                    <?php endif; ?>

                    <?php for ($page = 1; $page <= $totalDepartmentPages; $page++): ?>

                        <a
                            class="department-page-link <?= $page === $departmentPage ? 'active' : '' ?>"
                            href="?department_page=<?= $page ?>"
                            <?= $page === $departmentPage ? 'aria-current="page"' : '' ?>
                        >
                            <?= $page ?>
                        </a>

                    <?php endfor; ?>

                    <?php if ($departmentPage < $totalDepartmentPages): ?>

                        <a
                            class="department-page-link department-page-arrow"
                            href="?department_page=<?= $departmentPage + 1 ?>"
                            aria-label="Volgende pagina"
                        >
                            &rsaquo;
                        </a>

                    <?php endif; ?>

                </div>

            </nav>

        <?php endif; ?>

    </section>

    <a class="button secondary" href="medewerkers.php">
        Terug naar medewerkers
    </a>

</main>

<script src="assets/theme.js"></script>

</body>
</html>
