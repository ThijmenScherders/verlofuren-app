
<?php
require_once __DIR__ . '/config.php';

$user = require_login();
require_admin_page($user);

$error = '';
$departmentsPerPage = 5;

// ==========================================
// AFDELINGEN BEHEREN
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post();
    verify_csrf();

    $action = $_POST['action'] ?? '';

    if (!is_string($action)) {
        $action = '';
    }

    // ======================================
    // AFDELING TOEVOEGEN
    // ======================================

    if ($action === 'create_department') {
        $departmentName = $_POST['department_name'] ?? '';

        if (!is_string($departmentName)) {
            $departmentName = '';
        }

        $departmentName = trim($departmentName);

        if ($departmentName === '' || mb_strlen($departmentName) > 100) {
            $error = 'Vul een afdelingsnaam in van maximaal 100 tekens.';
        } else {
            try {
                db()->prepare(
                    'INSERT INTO departments (name) VALUES (?)'
                )->execute([$departmentName]);

                set_flash('Afdeling is toegevoegd.');
                redirect('afdelingen.php');

            } catch (PDOException $e) {
                error_log('Fout bij toevoegen afdeling: ' . $e->getMessage());

                $error = $e->getCode() === '23000'
                    ? 'Deze afdeling bestaat al.'
                    : 'Afdeling toevoegen is niet gelukt.';
            }
        }

    // ======================================
    // AFDELING WIJZIGEN
    // ======================================

    } elseif ($action === 'update_department') {
        $departmentId = filter_var(
            $_POST['department_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $departmentName = $_POST['department_name'] ?? '';

        if (!is_string($departmentName)) {
            $departmentName = '';
        }

        $departmentName = trim($departmentName);

        if (
            !$departmentId ||
            $departmentId <= 0 ||
            $departmentName === '' ||
            mb_strlen($departmentName) > 100
        ) {
            $error = 'Vul een geldige afdelingsnaam in.';
        } else {
            try {
                db()->prepare(
                    'UPDATE departments SET name = ? WHERE id = ?'
                )->execute([$departmentName, $departmentId]);

                set_flash('Afdeling is bijgewerkt.');
                redirect('afdelingen.php');

            } catch (PDOException $e) {
                error_log('Fout bij wijzigen afdeling: ' . $e->getMessage());

                $error = $e->getCode() === '23000'
                    ? 'Deze afdeling bestaat al.'
                    : 'Afdeling wijzigen is niet gelukt.';
            }
        }

    // ======================================
    // AFDELING VERWIJDEREN
    // ======================================

    } elseif ($action === 'delete_department') {
        $departmentId = filter_var(
            $_POST['department_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$departmentId || $departmentId <= 0) {
            $error = 'Ongeldige afdeling geselecteerd.';
        } else {
            try {
                db()->beginTransaction();

                // Medewerkers behouden, maar afdeling loskoppelen.
                db()->prepare(
                    'UPDATE users SET department_id = NULL WHERE department_id = ?'
                )->execute([$departmentId]);

                db()->prepare(
                    'DELETE FROM departments WHERE id = ?'
                )->execute([$departmentId]);

                db()->commit();

                set_flash('Afdeling verwijderd. Medewerkers zijn niet verwijderd.');
                redirect('afdelingen.php');

            } catch (Throwable $e) {
                if (db()->inTransaction()) {
                    db()->rollBack();
                }

                error_log('Fout bij verwijderen afdeling: ' . $e->getMessage());

                $error = 'Afdeling verwijderen is niet gelukt.';
            }
        }

    } else {
        $error = 'Ongeldige actie.';
    }
}

// ==========================================
// AFDELINGEN OPHALEN
// ==========================================

$allDepartments = db()->query(
    'SELECT id, name FROM departments ORDER BY name'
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

$departmentPage = min(
    $departmentPage,
    $totalDepartmentPages
);

$departmentOffset = ($departmentPage - 1) * $departmentsPerPage;

$departments = array_slice(
    $allDepartments,
    $departmentOffset,
    $departmentsPerPage
);

$csrf = csrf_token();

?>
<!doctype html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Afdelingen - Verlofuren</title>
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
        <a href="medewerkers.php">Medewerkers</a>
        <a href="afdelingen.php">Afdelingen</a>
        <a href="export.php" class="button secondary">Export CSV</a>
        <a href="logout.php" class="button secondary">Uitloggen</a>
    </nav>
</header>

<main class="container narrow-container">

    <div class="page-heading">
        <div>
            <p class="eyebrow">BEHEER</p>
            <h1>Afdelingen</h1>
            <p class="muted">
                Voeg afdelingen toe en houd bestaande afdelingen bij.
            </p>
        </div>
    </div>

    <?= flash_html() ?>

    <?php if ($error): ?>
        <div class="alert error"><?= e($error) ?></div>
    <?php endif; ?>

    <section class="panel departments-panel">

        <div class="departments-heading">
            <div>
                <h2>Afdelingen beheren</h2>
                <p class="muted small">
                    Je kunt een afdelingsnaam aanpassen of een afdeling verwijderen.
                </p>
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
                <input
                    name="department_name"
                    maxlength="100"
                    required
                    placeholder="Bijvoorbeeld: Verkoop"
                >
            </label>

            <button class="button" type="submit">
                + Afdeling toevoegen
            </button>
        </form>

        <div class="department-list">

            <?php foreach ($departments as $department): ?>

                <div class="department-row">

                    <form method="post" class="department-edit-form">

                        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                        <input type="hidden" name="action" value="update_department">

                        <input
                            type="hidden"
                            name="department_id"
                            value="<?= (int)$department['id'] ?>"
                        >

                        <label>
                            Afdelingsnaam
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
                        onsubmit="return confirm('Afdeling verwijderen? Medewerkers blijven bestaan, maar krijgen geen afdeling.');"
                    >

                        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                        <input type="hidden" name="action" value="delete_department">

                        <input
                            type="hidden"
                            name="department_id"
                            value="<?= (int)$department['id'] ?>"
                        >

                        <button
                            class="button small-button department-delete"
                            type="submit"
                        >
                            Verwijderen
                        </button>

                    </form>

                </div>

            <?php endforeach; ?>

            <?php if ($totalDepartments === 0): ?>
                <p class="department-empty">
                    Er zijn nog geen afdelingen aangemaakt.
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

</body>
</html>
