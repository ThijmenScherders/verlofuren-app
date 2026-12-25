

<?php

require_once __DIR__ . '/config.php';

$user = require_login();

$start = (string)($_GET['start'] ?? date('Y-01-01'));
$end = (string)($_GET['end'] ?? date('Y-12-31'));

/*
|--------------------------------------------------------------------------
| Datums controleren
|--------------------------------------------------------------------------
*/

if (
    !preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) ||
    !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end) ||
    !checkdate(
        (int)substr($start, 5, 2),
        (int)substr($start, 8, 2),
        (int)substr($start, 0, 4)
    ) ||
    !checkdate(
        (int)substr($end, 5, 2),
        (int)substr($end, 8, 2),
        (int)substr($end, 0, 4)
    ) ||
    $end < $start
) {
    http_response_code(400);
    exit('Ongeldige periode.');
}

/*
|--------------------------------------------------------------------------
| CSS uit style.css ophalen
|--------------------------------------------------------------------------
*/

$cssFile = __DIR__ . '/assets/style.css';

if (!is_file($cssFile) || !is_readable($cssFile)) {
    http_response_code(500);
    exit('Het CSS-bestand kon niet worden gevonden.');
}

$allCss = file_get_contents($cssFile);

if ($allCss === false) {
    http_response_code(500);
    exit('De opmaak kon niet worden geladen.');
}

$startMarker = '/* EXPORT START */';
$endMarker = '/* EXPORT END */';

$startPos = strpos($allCss, $startMarker);
$endPos = strpos($allCss, $endMarker);

if (
    $startPos === false ||
    $endPos === false ||
    $endPos <= $startPos
) {
    http_response_code(500);
    exit('De Excel-opmaak ontbreekt in style.css.');
}

$cssStart = $startPos + strlen($startMarker);

$exportCss = substr(
    $allCss,
    $cssStart,
    $endPos - $cssStart
);

/*
|--------------------------------------------------------------------------
| Gegevens ophalen
|--------------------------------------------------------------------------
*/

try {
    $sql = '
        SELECT
            l.start_date,
            l.end_date,
            l.hours,
            l.calculation_mode,
            l.note,
            u.name,
            u.email
        FROM leave_entries l
        JOIN users u ON u.id = l.user_id
        WHERE l.start_date <= ?
        AND l.end_date >= ?
    ';

    $params = [$end, $start];

    // Medewerkers mogen alleen hun eigen gegevens exporteren.
    if (($user['role'] ?? '') !== 'admin') {
        $sql .= ' AND l.user_id = ?';
        $params[] = $user['id'];
    }

    $sql .= ' ORDER BY u.name, l.start_date';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    error_log('Fout bij exporteren verlofuren: ' . $e->getMessage());

    http_response_code(500);
    exit('Het exportbestand kon niet worden aangemaakt.');
}

/*
|--------------------------------------------------------------------------
| Excel-gegevens veilig maken
|--------------------------------------------------------------------------
*/

function excel_escape($value): string
{
    $value = (string)($value ?? '');

    /*
     * Voorkomt dat Excel tekst als een formule uitvoert.
     * Bijvoorbeeld wanneer tekst begint met =, +, - of @.
     */
    if (preg_match('/^[\x00-\x20]*[=+\-@]/', $value)) {
        $value = "'" . $value;
    }

    return htmlspecialchars(
        $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

/*
|--------------------------------------------------------------------------
| Totaal berekenen
|--------------------------------------------------------------------------
*/

$totalHours = 0;

foreach ($results as $r) {
    $totalHours += (float)$r['hours'];
}

/*
|--------------------------------------------------------------------------
| Excelbestand downloaden
|--------------------------------------------------------------------------
*/

$filename = 'verlofuren_' . $start . '_' . $end . '.xls';

// Bestaande outputbuffers leegmaken voordat headers worden verstuurd.
while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

echo "\xEF\xBB\xBF";

?>

<!DOCTYPE html>
<html lang="nl">
<head>
<meta charset="UTF-8">
<title>Overzicht verlofuren</title>

<style>
<?= $exportCss ?>
</style>

</head>

<body>

<table class="export-report">

    <colgroup>
        <col class="export-col-name">
        <col class="export-col-email">
        <col class="export-col-date">
        <col class="export-col-date">
        <col class="export-col-hours">
        <col class="export-col-calculation">
        <col class="export-col-note">
    </colgroup>

    <tr>
        <td class="export-title" colspan="7">
            OVERZICHT VERLOFUREN
        </td>
    </tr>

    <tr>
        <td class="export-period" colspan="7">
            Periode:
            <?= date('d-m-Y', strtotime($start)) ?>
            t/m
            <?= date('d-m-Y', strtotime($end)) ?>
        </td>
    </tr>

    <tr class="export-spacer">
        <td colspan="7"></td>
    </tr>

    <tr>
        <th>Medewerker</th>
        <th>E-mailadres</th>
        <th>Begindatum</th>
        <th>Einddatum</th>
        <th>Verlofuren</th>
        <th>Berekening</th>
        <th>Opmerking</th>
    </tr>

    <?php foreach ($results as $index => $r): ?>

        <tr class="<?= ($index % 2 === 1) ? 'export-row-even' : '' ?>">

            <td>
                <?= excel_escape($r['name']) ?>
            </td>

            <td>
                <?= excel_escape($r['email']) ?>
            </td>

            <td class="export-date">
                <?= date('d-m-Y', strtotime($r['start_date'])) ?>
            </td>

            <td class="export-date">
                <?= date('d-m-Y', strtotime($r['end_date'])) ?>
            </td>

            <td class="export-hours">
                <?= number_format((float)$r['hours'], 2, '.', '') ?>
            </td>

            <td>
                <?= ($r['calculation_mode'] ?? '') === 'automatic'
                    ? 'Automatisch'
                    : 'Handmatig' ?>
            </td>

            <td>
                <?= excel_escape($r['note']) ?>
            </td>

        </tr>

    <?php endforeach; ?>

    <tr class="export-spacer">
        <td colspan="7"></td>
    </tr>

    <tr class="export-total">
        <td>TOTAAL</td>
        <td></td>
        <td></td>
        <td></td>

        <td class="export-hours">
            <?= number_format($totalHours, 2, '.', '') ?>
        </td>

        <td></td>
        <td></td>
    </tr>

</table>

</body>
</html>
