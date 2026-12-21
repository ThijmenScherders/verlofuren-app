

<?php

require_once __DIR__ . '/config.php';

// ==========================================
// TOEGANGSCONTROLE
// ==========================================

$user = require_login();
require_admin_page($user);

$error = '';
$success = '';


// ==========================================
// AANVRAAG GOEDKEUREN OF AFWIJZEN
// ==========================================

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {

    require_post();
    verify_csrf();

    $requestId = filter_input(
        INPUT_POST,
        'request_id',
        FILTER_VALIDATE_INT
    );

    $action = $_POST['action'] ?? '';

    if (
        !$requestId ||
        !is_string($action) ||
        !in_array($action, ['approve', 'reject'], true)
    ) {
        $error = 'Ongeldige aanvraag.';
    } else {

        $pdo = db();

        try {

            $pdo->beginTransaction();

            // Aanvraag vergrendelen tijdens verwerking.
            $stmt = $pdo->prepare(
                'SELECT *
                 FROM leave_requests
                 WHERE id = ?
                 FOR UPDATE'
            );

            $stmt->execute([$requestId]);
            $request = $stmt->fetch();

            if (!$request) {
                throw new RuntimeException('Aanvraag niet gevonden.');
            }

            if ($request['status'] !== 'pending') {
                throw new RuntimeException('Deze aanvraag is al beoordeeld.');
            }

            $employeeId = (int)$request['user_id'];
            $isPayout = ($request['booking_type'] === 'payout');

            // ==================================
            // AANVRAAG GOEDKEUREN
            // ==================================

            if ($action === 'approve') {

                if ($isPayout) {

                    $insert = $pdo->prepare(
                        'INSERT INTO leave_payouts (
                            user_id,
                            payout_date,
                            hours,
                            note
                        ) VALUES (?, ?, ?, ?)'
                    );

                    $insert->execute([
                        $employeeId,
                        $request['start_date'],
                        $request['hours'],
                        $request['note']
                    ]);

                    $entryId = null;

                    $title = 'Verlofuitbetaling goedgekeurd';

                    $message = 'Je aanvraag voor een verlofuitbetaling van ' .
                        number_format((float)$request['hours'], 2, ',', '.') .
                        ' uur op ' . $request['start_date'] .
                        ' is goedgekeurd.';

                } else {

                    $insert = $pdo->prepare(
                        'INSERT INTO leave_entries (
                            user_id,
                            start_date,
                            end_date,
                            start_time,
                            end_time,
                            hours,
                            calculation_mode,
                            booking_type,
                            note
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );

                    $insert->execute([
                        $employeeId,
                        $request['start_date'],
                        $request['end_date'],
                        $request['start_time'],
                        $request['end_time'],
                        $request['hours'],
                        $request['calculation_mode'],
                        $request['booking_type'],
                        $request['note']
                    ]);

                    $entryId = (int)$pdo->lastInsertId();

                    $title = 'Aanvraag goedgekeurd';

                    $message = 'Je aanvraag voor ' .
                        $request['start_date'] .
                        ' is goedgekeurd.';
                }

                // Status aanvraag aanpassen.
                $update = $pdo->prepare(
                    "UPDATE leave_requests
                     SET status = 'approved',
                         entry_id = ?,
                         reviewed_at = NOW(),
                         reviewed_by = ?
                     WHERE id = ?
                       AND status = 'pending'"
                );

                $update->execute([
                    $entryId,
                    (int)$user['id'],
                    $requestId
                ]);

            } else {

                // ==================================
                // AANVRAAG AFWIJZEN
                // ==================================

                $update = $pdo->prepare(
                    "UPDATE leave_requests
                     SET status = 'rejected',
                         reviewed_at = NOW(),
                         reviewed_by = ?
                     WHERE id = ?
                       AND status = 'pending'"
                );

                $update->execute([
                    (int)$user['id'],
                    $requestId
                ]);

                $title = $isPayout
                    ? 'Verlofuitbetaling afgewezen'
                    : 'Aanvraag afgewezen';

                $message = $isPayout
                    ? 'Je aanvraag voor een verlofuitbetaling is afgewezen. Je verlofsaldo is niet aangepast.'
                    : 'Je aanvraag voor ' . $request['start_date'] . ' is afgewezen.';
            }

            // ==================================
            // MELDING VOOR MEDEWERKER
            // ==================================

            $notification = $pdo->prepare(
                'INSERT INTO notifications (
                    user_id,
                    type,
                    title,
                    message,
                    notification_key
                ) VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    title = VALUES(title),
                    message = VALUES(message),
                    read_at = NULL'
            );

            $notification->execute([
                $employeeId,
                'request',
                $title,
                $message,
                'request-' . $requestId
            ]);

            $pdo->commit();

            $success = $action === 'approve'
                ? 'De aanvraag is goedgekeurd.'
                : 'De aanvraag is afgewezen.';

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Fout bij verwerken verlofaanvraag: ' .
                $e->getMessage()
            );

            $error = 'Er is iets misgegaan bij het verwerken van de aanvraag. Probeer het opnieuw.';
        }
    }
}


// ==========================================
// AANVRAGEN OPHALEN
// ==========================================

try {

    $stmt = db()->query(
        "SELECT
            lr.*,
            u.name AS employee_name
         FROM leave_requests lr
         LEFT JOIN users u ON u.id = lr.user_id
         ORDER BY
            CASE
                WHEN lr.status = 'pending' THEN 0
                WHEN lr.status = 'approved' THEN 1
                ELSE 2
            END,
            lr.created_at DESC"
    );

    $requests = $stmt->fetchAll();

} catch (Throwable $e) {

    error_log(
        'Fout bij ophalen verlofaanvragen: ' .
        $e->getMessage()
    );

    $requests = [];

    $error = 'De aanvragen konden momenteel niet worden opgehaald.';
}


// ==========================================
// AANTALLEN PER STATUS BEREKENEN
// ==========================================

$totalPending = 0;
$totalApproved = 0;
$totalRejected = 0;

foreach ($requests as $request) {

    if ($request['status'] === 'pending') {
        $totalPending++;

    } elseif ($request['status'] === 'approved') {
        $totalApproved++;

    } elseif ($request['status'] === 'rejected') {
        $totalRejected++;
    }
}


// ==========================================
// TYPE LABELS EN KLEUREN
// ==========================================

function request_type_label($type)
{
    return match ($type) {
        'leave' => 'Verlof opnemen',
        'doctor' => 'Doktersbezoek',
        'dentist' => 'Tandartsbezoek',
        'specialist' => 'Specialist',
        'payout' => 'Verlofuren uitbetalen',
        'sick' => 'Ziekmelding',
        'time_credit' => 'Tijdtegoed',
        default => ucfirst(str_replace('_', ' ', $type))
    };
}

function request_type_class($type)
{
    return match ($type) {
        'leave' => 'leave',
        'doctor' => 'doctor',
        'dentist' => 'dentist',
        'specialist' => 'specialist',
        'payout' => 'payout',
        'sick' => 'sick',
        'time_credit' => 'time-credit',
        default => 'other'
    };
}

function request_type_icon($type)
{
    return match ($type) {
        'leave' => '🏖️',
        'doctor' => '🩺',
        'dentist' => '🦷',
        'specialist' => '🏥',
        'payout' => '💶',
        'sick' => '🤒',
        'time_credit' => '⏱️',
        default => '📋'
    };
}

function request_status_label($status)
{
    return match ($status) {
        'pending' => 'In afwachting',
        'approved' => 'Goedgekeurd',
        'rejected' => 'Afgewezen',
        default => ucfirst($status)
    };
}

function request_date_label($date)
{
    if (empty($date)) {
        return '-';
    }

    $timestamp = strtotime($date);

    return $timestamp
        ? date('d-m-Y', $timestamp)
        : $date;
}

?>

<!doctype html>
<html lang="nl">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Aanvragen beheren - Verlofuren</title>

    <link rel="stylesheet" href="assets/style.css">
</head>

<body>

<header class="topbar">
    <a class="brand" href="index.php">
        <span class="brand-mark small-mark">V</span>
        Verlofuren
    </a>

    <nav>
        <span class="user-greeting">
            <span class="user-name"><?= e($user['name']) ?></span>
            <span class="user-role">Beheerder</span>

            <?php if (!empty($user['work_number'])): ?>
                <span class="user-work-number">
                    Werknummer: <?= e($user['work_number']) ?>
                </span>
            <?php endif; ?>
        </span>

        <a href="medewerkers.php">Medewerkers</a>
        <a href="admin.php">Aanvragen</a>
        <a href="afdelingen.php">Afdelingen</a>
        <a href="export.php" class="button secondary">Export CSV</a>
        <a href="logout.php" class="button secondary">Uitloggen</a>
    </nav>
</header>

<main class="container">

    <h1>Aanvragen beheren</h1>

    <p>
        Bekijk hier alle verlof-, afspraak- en uitbetalingsaanvragen
        van medewerkers. Je kunt aanvragen goedkeuren of afwijzen.
    </p>

    <?php if ($error): ?>
        <div class="alert error">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert success">
            <?= e($success) ?>
        </div>
    <?php endif; ?>

    <div class="request-summary">

        <div class="request-summary-card">
            <span class="summary-label">Alle aanvragen</span>
            <span class="summary-number"><?= count($requests) ?></span>
        </div>

        <div class="request-summary-card pending">
            <span class="summary-label">In afwachting</span>
            <span class="summary-number"><?= $totalPending ?></span>
        </div>

        <div class="request-summary-card approved">
            <span class="summary-label">Goedgekeurd</span>
            <span class="summary-number"><?= $totalApproved ?></span>
        </div>

        <div class="request-summary-card rejected">
            <span class="summary-label">Afgewezen</span>
            <span class="summary-number"><?= $totalRejected ?></span>
        </div>

    </div>

    <section class="requests-section">

        <h2>Alle aanvragen</h2>

        <div class="requests-toolbar">

            <div class="request-filters">

                <button type="button" class="request-filter active" data-filter="all">
                    Alles
                </button>

                <button type="button" class="request-filter" data-filter="pending">
                    In afwachting
                </button>

                <button type="button" class="request-filter" data-filter="approved">
                    Goedgekeurd
                </button>

                <button type="button" class="request-filter" data-filter="rejected">
                    Afgewezen
                </button>

            </div>

            <input
                type="search"
                id="requestSearch"
                class="request-search"
                placeholder="Zoek medewerker, type of datum..."
            >

        </div>

        <?php if (!$requests): ?>

            <div class="request-empty">
                Er zijn nog geen aanvragen binnengekomen.
            </div>

        <?php else: ?>

            <div class="requests-table-wrapper">

                <table class="requests-table">

                    <thead>
                        <tr>
                            <th>Medewerker</th>
                            <th>Type</th>
                            <th>Periode</th>
                            <th>Tijd</th>
                            <th>Uren</th>
                            <th>Opmerking</th>
                            <th>Ingediend</th>
                            <th>Status</th>
                            <th>Acties</th>
                        </tr>
                    </thead>

                    <tbody id="requestsTableBody">

                    <?php foreach ($requests as $request): ?>

                        <?php $isPayout = ($request['booking_type'] === 'payout'); ?>

                        <tr data-status="<?= e($request['status']) ?>">

                            <td>
                                <span class="employee-name">
                                    <?= e($request['employee_name'] ?? 'Onbekend') ?>
                                </span>
                            </td>

                            <td>
                                <span class="request-type <?= e(request_type_class($request['booking_type'])) ?>">
                                    <span>
                                        <?= e(request_type_icon($request['booking_type'])) ?>
                                    </span>
                                    <span>
                                        <?= e(request_type_label($request['booking_type'])) ?>
                                    </span>
                                </span>
                            </td>

                            <td>
                                <?= e(request_date_label($request['start_date'])) ?>

                                <?php if (!$isPayout && $request['end_date'] !== $request['start_date']): ?>
                                    <br>
                                    <span class="request-period-end">
                                        t/m <?= e(request_date_label($request['end_date'])) ?>
                                    </span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <?php if ($isPayout): ?>
                                    -
                                <?php elseif (!empty($request['start_time']) && !empty($request['end_time'])): ?>
                                    <?= e(substr($request['start_time'], 0, 5)) ?>
                                    -
                                    <?= e(substr($request['end_time'], 0, 5)) ?>
                                <?php else: ?>
                                    Hele dag
                                <?php endif; ?>
                            </td>

                            <td>
                                <?= number_format((float)($request['hours'] ?? 0), 2, ',', '.') ?>
                                uur
                            </td>

                            <td>
                                <?= !empty($request['note'])
                                    ? e($request['note'])
                                    : '-' ?>
                            </td>

                            <td>
                                <?= e(request_date_label($request['created_at'] ?? '')) ?>
                            </td>

                            <td>
                                <span class="request-status <?= e($request['status']) ?>">
                                    <?= e(request_status_label($request['status'])) ?>
                                </span>
                            </td>

                            <td>

                                <?php if ($request['status'] === 'pending'): ?>

                                    <div class="request-actions">

                                        <form method="post">
                                            <input
                                                type="hidden"
                                                name="csrf"
                                                value="<?= e(csrf_token()) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="request_id"
                                                value="<?= (int)$request['id'] ?>"
                                            >

                                            <button
                                                class="request-action-button approve"
                                                type="submit"
                                                name="action"
                                                value="approve"
                                            >
                                                Goedkeuren
                                            </button>
                                        </form>

                                        <form method="post">
                                            <input
                                                type="hidden"
                                                name="csrf"
                                                value="<?= e(csrf_token()) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="request_id"
                                                value="<?= (int)$request['id'] ?>"
                                            >

                                            <button
                                                class="request-action-button reject"
                                                type="submit"
                                                name="action"
                                                value="reject"
                                            >
                                                Afwijzen
                                            </button>
                                        </form>

                                    </div>

                                <?php else: ?>

                                    <span class="request-reviewed">Beoordeeld</span>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

            <p class="request-count" id="requestCount">
                <?= count($requests) ?> aanvragen weergegeven
            </p>

            <div class="request-empty request-no-results" id="noSearchResults">
                Geen aanvragen gevonden.
            </div>

        <?php endif; ?>

    </section>

    <p class="requests-back-link">
        <a href="index.php" class="button">
            Terug naar dashboard
        </a>
    </p>

</main>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const searchInput = document.getElementById('requestSearch');
    const tableBody = document.getElementById('requestsTableBody');
    const filterButtons = document.querySelectorAll('.request-filter');
    const countElement = document.getElementById('requestCount');
    const noResults = document.getElementById('noSearchResults');

    if (!tableBody) {
        return;
    }

    let activeFilter = 'all';

    function filterRequests() {

        const searchValue = searchInput
            ? searchInput.value.toLowerCase().trim()
            : '';

        const rows = tableBody.querySelectorAll('tr');

        let visibleCount = 0;

        rows.forEach(function (row) {

            const status = row.dataset.status;
            const rowText = row.textContent.toLowerCase();

            const matchesStatus =
                activeFilter === 'all' || status === activeFilter;

            const matchesSearch =
                rowText.includes(searchValue);

            const visible = matchesStatus && matchesSearch;

            row.style.display = visible ? '' : 'none';

            if (visible) {
                visibleCount++;
            }

        });

        if (countElement) {
            countElement.textContent =
                visibleCount + ' aanvragen weergegeven';
        }

        if (noResults) {
            noResults.style.display =
                visibleCount === 0 ? 'block' : 'none';
        }
    }

    filterButtons.forEach(function (button) {

        button.addEventListener('click', function () {

            activeFilter = button.dataset.filter;

            filterButtons.forEach(function (filterButton) {
                filterButton.classList.remove('active');
            });

            button.classList.add('active');

            filterRequests();

        });

    });

    if (searchInput) {
        searchInput.addEventListener('input', filterRequests);
    }

    filterRequests();

});
</script>

</body>
</html>
