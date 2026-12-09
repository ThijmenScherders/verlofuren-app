
<?php
require_once __DIR__ . '/config.php';

$user = require_login();

header('Content-Type: application/json; charset=utf-8');

/*
|--------------------------------------------------------------------------
| Algemene hulpfuncties
|--------------------------------------------------------------------------
*/

function json_error(string $message, int $code = 400): never
{
    http_response_code($code);
    echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function time_to_minutes(string $time): int
{
    $parts = explode(':', $time);
    return ((int)$parts[0] * 60) + (int)$parts[1];
}

function valid_date(string $date): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }

    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

    return $parsed !== false && $parsed->format('Y-m-d') === $date;
}

/*
|--------------------------------------------------------------------------
| Persoonlijke werktijden
|--------------------------------------------------------------------------
*/

function employee_work_start(array $employee): string
{
    $time = substr(
        (string)($employee['work_start_time'] ?? '08:45:00'),
        0,
        5
    );

    if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time)) {
        return '08:45';
    }

    return $time;
}

function employee_work_end(array $employee): string
{
    $time = substr(
        (string)($employee['work_end_time'] ?? '16:30:00'),
        0,
        5
    );

    if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time)) {
        return '16:30';
    }

    return $time;
}

function working_minutes(
    string $startTime,
    string $endTime,
    string $workStartTime,
    string $workEndTime
): int {
    $end = min(
        time_to_minutes($endTime),
        time_to_minutes($workEndTime)
    );

    // De ingevulde begintijd wordt nu rechtstreeks gebruikt.
    // Hierdoor kan iemand bijvoorbeeld om 08:00 beginnen,
    // ook als de normale begintijd op 08:45 staat.
    $start = time_to_minutes($startTime);

    return max(0, $end - $start);
}

function hours_for_range(
    array $employee,
    string $start,
    string $end,
    string $startTime,
    string $endTime
): float {
    $hoursByDay = [
        1 => (float)$employee['monday_hours'],
        2 => (float)$employee['tuesday_hours'],
        3 => (float)$employee['wednesday_hours'],
        4 => (float)$employee['thursday_hours'],
        5 => (float)$employee['friday_hours'],
        6 => (float)$employee['saturday_hours'],
        7 => (float)$employee['sunday_hours']
    ];

    $workStartTime = employee_work_start($employee);
    $workEndTime = employee_work_end($employee);

    $from = new DateTimeImmutable($start);
    $to = new DateTimeImmutable($end);

    if ($to < $from) {
        throw new InvalidArgumentException(
            'Einddatum ligt vóór de begindatum.'
        );
    }

    $holidays = dutch_holidays(
        (int)$from->format('Y'),
        (int)$to->format('Y')
    );

    $total = 0.0;

    for ($d = $from; $d <= $to; $d = $d->modify('+1 day')) {
        $date = $d->format('Y-m-d');
        $weekday = (int)$d->format('N');

        if (isset($holidays[$date])) {
            continue;
        }

        $scheduledHours = $hoursByDay[$weekday];

        if ($scheduledHours <= 0) {
            continue;
        }

        // Eén verlofdag: bereken volledig op basis van de tijden.
        if ($start === $end) {
            $minutes = working_minutes(
                $startTime,
                $endTime,
                $workStartTime,
                $workEndTime
            );

            $total += $minutes / 60;
            continue;
        }

        // Eerste verlofdag: vanaf de ingevulde begintijd.
        if ($date === $start) {
            $minutes = working_minutes(
                $startTime,
                $workEndTime,
                $workStartTime,
                $workEndTime
            );

            $total += $minutes / 60;
            continue;
        }

        // Laatste verlofdag: vanaf de normale begintijd.
        if ($date === $end) {
            $minutes = working_minutes(
                $workStartTime,
                $endTime,
                $workStartTime,
                $workEndTime
            );

            $total += $minutes / 60;
            continue;
        }

        // Tussenliggende werkdagen: normale geplande uren.
        $total += $scheduledHours;
    }

    return round($total, 2);
}
/*
|--------------------------------------------------------------------------
| Gebruiker- en toegangsfuncties
|--------------------------------------------------------------------------
*/

function get_target_user(array $user, array $input): int
{
    return $user['role'] === 'admin'
        ? (int)($input['user_id'] ?? $user['id'])
        : (int)$user['id'];
}

function check_entry_access(array $user, array $entry): void
{
    if (
        $user['role'] !== 'admin' &&
        (int)$entry['user_id'] !== (int)$user['id']
    ) {
        json_error('Geen toegang.', 403);
    }
}

/*
|--------------------------------------------------------------------------
| Vrijdag na Hemelvaartsdag berekenen
|--------------------------------------------------------------------------
*/

function mandatory_bridge_days(int $year, int $endYear): array
{
    $days = [];

    for ($y = $year; $y <= $endYear; $y++) {
        $easter = new DateTimeImmutable('@' . easter_date($y));

        $easter = $easter->setTimezone(
            new DateTimeZone('Europe/Amsterdam')
        );

        $ascension = $easter->modify('+39 days');
        $bridgeDay = $ascension->modify('+1 day');

        $days[$bridgeDay->format('Y-m-d')] =
            'Verplichte vrije dag na Hemelvaartsdag';
    }

    return $days;
}

/*
|--------------------------------------------------------------------------
| Nederlandse feestdagen
|--------------------------------------------------------------------------
*/

function dutch_holidays(int $year, int $endYear): array
{
    $all = [];

    for ($y = $year; $y <= $endYear; $y++) {
        $easter = new DateTimeImmutable('@' . easter_date($y));

        $easter = $easter->setTimezone(
            new DateTimeZone('Europe/Amsterdam')
        );

        $add = function (
            DateTimeImmutable $d,
            string $name
        ) use (&$all) {
            $all[$d->format('Y-m-d')] = $name;
        };

        $add(new DateTimeImmutable("$y-01-01"), 'Nieuwjaarsdag');
        $add(new DateTimeImmutable("$y-04-27"), 'Koningsdag');
        $add($easter->modify('-2 days'), 'Goede Vrijdag');
        $add($easter, 'Eerste paasdag');
        $add($easter->modify('+1 day'), 'Tweede paasdag');
        $add($easter->modify('+39 days'), 'Hemelvaartsdag');
        $add($easter->modify('+49 days'), 'Eerste pinksterdag');
        $add($easter->modify('+50 days'), 'Tweede pinksterdag');
        $add(new DateTimeImmutable("$y-12-25"), 'Eerste kerstdag');
        $add(new DateTimeImmutable("$y-12-26"), 'Tweede kerstdag');

        if ($y % 5 === 0) {
            $add(new DateTimeImmutable("$y-05-05"), 'Bevrijdingsdag');
        }

        if ((int)(new DateTimeImmutable("$y-04-27"))->format('N') === 7) {
            unset($all["$y-04-27"]);

            $add(
                new DateTimeImmutable("$y-04-26"),
                'Koningsdag'
            );
        }
    }

    return $all;
}

/*
|--------------------------------------------------------------------------
| Saldo van een medewerker berekenen
|--------------------------------------------------------------------------
*/

function calculate_employee_balance(
    int $userId,
    int $year,
    array $employee
): array {
    $yearStart = $year . '-01-01';
    $nextYearStart = ($year + 1) . '-01-01';
    $marchEnd = $year . '-04-01';

    $annualAllowance = (float)$employee['allowance_hours'];

    $hoursPerDay = (float)$employee['leave_day_hours'];

    if ($hoursPerDay <= 0) {
        $hoursPerDay = 7.75;
    }

    /*
    |--------------------------------------------------------------------------
    | Opgenomen verlof
    |--------------------------------------------------------------------------
    */

    $balanceStmt = db()->prepare(
        'SELECT COALESCE(SUM(hours), 0)
         FROM leave_entries
         WHERE user_id = ?
           AND booking_type = ?
           AND start_date >= ?
           AND start_date < ?'
    );

    $balanceStmt->execute([
        $userId,
        'leave',
        $yearStart,
        $nextYearStart
    ]);

    $used = (float)$balanceStmt->fetchColumn();

    /*
    |--------------------------------------------------------------------------
    | Automatische brugdag
    |--------------------------------------------------------------------------
    */

    $bridgeDays = mandatory_bridge_days($year, $year);
    $bridgeDate = array_key_first($bridgeDays);

    $bridgeCheck = db()->prepare(
        'SELECT COUNT(*)
         FROM leave_entries
         WHERE user_id = ?
           AND booking_type = ?
           AND start_date <= ?
           AND end_date >= ?'
    );

    $bridgeCheck->execute([
        $userId,
        'leave',
        $bridgeDate,
        $bridgeDate
    ]);

    $bridgeAlreadyBooked = (int)$bridgeCheck->fetchColumn() > 0;

    if (!$bridgeAlreadyBooked) {
        $used += $hoursPerDay;
    }

    /*
    |--------------------------------------------------------------------------
    | Tijd voor tijd
    |--------------------------------------------------------------------------
    */

    $creditStmt = db()->prepare(
        'SELECT COALESCE(SUM(minutes), 0)
         FROM time_credits
         WHERE user_id = ?
           AND work_date >= ?
           AND work_date < ?'
    );

    $creditStmt->execute([
        $userId,
        $yearStart,
        $nextYearStart
    ]);

    $creditHours = (int)$creditStmt->fetchColumn() / 60;

    /*
    |--------------------------------------------------------------------------
    | Uitbetaalde uren
    |--------------------------------------------------------------------------
    */

    $payoutStmt = db()->prepare(
        'SELECT COALESCE(SUM(hours), 0)
         FROM leave_payouts
         WHERE user_id = ?
           AND payout_date >= ?
           AND payout_date < ?'
    );

    $payoutStmt->execute([
        $userId,
        $yearStart,
        $nextYearStart
    ]);

    $payoutHours = (float)$payoutStmt->fetchColumn();

    /*
    |--------------------------------------------------------------------------
    | Verlof opgenomen in januari, februari en maart
    |--------------------------------------------------------------------------
    */

    $earlyLeaveStmt = db()->prepare(
        'SELECT COALESCE(SUM(hours), 0)
         FROM leave_entries
         WHERE user_id = ?
           AND booking_type = ?
           AND start_date >= ?
           AND start_date < ?'
    );

    $earlyLeaveStmt->execute([
        $userId,
        'leave',
        $yearStart,
        $marchEnd
    ]);

    $earlyLeaveHours = (float)$earlyLeaveStmt->fetchColumn();

    /*
    |--------------------------------------------------------------------------
    | Uitbetalingen in januari, februari en maart
    |--------------------------------------------------------------------------
    */

    $earlyPayoutStmt = db()->prepare(
        'SELECT COALESCE(SUM(hours), 0)
         FROM leave_payouts
         WHERE user_id = ?
           AND payout_date >= ?
           AND payout_date < ?'
    );

    $earlyPayoutStmt->execute([
        $userId,
        $yearStart,
        $marchEnd
    ]);

    $earlyPayoutHours = (float)$earlyPayoutStmt->fetchColumn();

    $earlyUsage = $earlyLeaveHours + $earlyPayoutHours;

    /*
    |--------------------------------------------------------------------------
    | Overgebleven uren van het vorige jaar
    |--------------------------------------------------------------------------
    */

    $carryoverHours = 0.0;
    $excessHours = 0.0;

    if ($year >= 2027) {
        $previousYearBalance = calculate_employee_balance(
            $userId,
            $year - 1,
            $employee
        );

        $previousRemaining = max(
            0,
            (float)$previousYearBalance['remaining']
        );

        $maximumCarryover = $hoursPerDay * 5;

        $carryoverHours = min(
            $previousRemaining,
            $maximumCarryover
        );

        $excessHours = max(
            0,
            $previousRemaining - $maximumCarryover
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Oud overschot eerst gebruiken
    |--------------------------------------------------------------------------
    */

    $excessUsed = min($earlyUsage, $excessHours);

    $excessRemaining = max(
        0,
        $excessHours - $excessUsed
    );

    /*
    |--------------------------------------------------------------------------
    | Vanaf 1 april vervalt het resterende overschot
    |--------------------------------------------------------------------------
    */

    $today = date('Y-m-d');

    if ($year < (int)date('Y') || $today >= $year . '-04-01') {
        $excessRemaining = 0.0;
    }

    /*
    |--------------------------------------------------------------------------
    | Nieuw jaarsaldo berekenen
    |--------------------------------------------------------------------------
    */

    $totalAvailable = $annualAllowance
        + $creditHours
        + $carryoverHours;

    $remaining = $totalAvailable
        - $used
        - $payoutHours
        + $excessUsed;

    return [
        'annual_allowance' => round($annualAllowance, 2),
        'credit_hours' => round($creditHours, 2),
        'carryover_hours' => round($carryoverHours, 2),
        'excess_hours' => round($excessHours, 2),
        'excess_used' => round($excessUsed, 2),
        'excess_remaining' => round($excessRemaining, 2),
        'used' => round($used, 2),
        'payout_hours' => round($payoutHours, 2),
        'total_available' => round($totalAvailable, 2),
        'remaining' => round($remaining, 2),
        'hours_per_day' => round($hoursPerDay, 2)
    ];
}

/*
|--------------------------------------------------------------------------
| Maximale uitbetaling berekenen
|--------------------------------------------------------------------------
*/

function maximum_payout_hours(
    int $userId,
    string $payoutDate,
    array $employee
): float {
    $payoutYear = (int)substr($payoutDate, 0, 4);

    $balance = calculate_employee_balance(
        $userId,
        $payoutYear,
        $employee
    );

    $maximumPayout = (float)$balance['remaining'];

    if ($payoutDate < $payoutYear . '-04-01') {
        $maximumPayout += (float)$balance['excess_remaining'];
    }

    return max(0, round($maximumPayout, 2));
}

/*
|--------------------------------------------------------------------------
| Automatische meldingen voor oude verlofuren
|--------------------------------------------------------------------------
*/

function create_carryover_notification(
    int $userId,
    array $employee
): void {
    $currentDate = date('Y-m-d');

    $date = new DateTimeImmutable($currentDate);
    $year = (int)$date->format('Y');
    $month = (int)$date->format('n');

    if ($year < 2027 || !in_array($month, [1, 2, 3], true)) {
        $stmt = db()->prepare(
            'DELETE FROM notifications
             WHERE user_id = ?
               AND type = ?'
        );

        $stmt->execute([
            $userId,
            'carryover'
        ]);

        return;
    }

    $previousYear = $year - 1;
    $notificationKey = "carryover-{$year}";

    $balance = calculate_employee_balance(
        $userId,
        $year,
        $employee
    );

    $excessRemaining = (float)$balance['excess_remaining'];

    if ($excessRemaining <= 0) {
        $stmt = db()->prepare(
            'DELETE FROM notifications
             WHERE user_id = ?
               AND type = ?'
        );

        $stmt->execute([
            $userId,
            'carryover'
        ]);

        return;
    }

    $hours = number_format(
        $excessRemaining,
        2,
        ',',
        '.'
    );

    $title = match ($month) {
        1 => 'Verlofuren uit ' . $previousYear . ' gebruiken',
        2 => 'Herinnering: oude verlofuren',
        3 => 'Laatste herinnering: oude verlofuren'
    };

    $message = match ($month) {
        1 => "Je hebt nog {$hours} uur aan overtollige verlofuren uit {$previousYear} openstaan. "
            . "Gebruik deze uren of laat ze uitbetalen vóór 1 april {$year}.",

        2 => "Je hebt nog {$hours} uur aan overtollige verlofuren uit {$previousYear} over. "
            . "Vergeet niet deze uren uiterlijk 31 maart {$year} op te nemen of te laten uitbetalen.",

        3 => "Laatste herinnering! Je hebt nog {$hours} uur aan overtollige verlofuren uit {$previousYear} openstaan. "
            . "Gebruik of laat deze uren uiterlijk 31 maart {$year} uitbetalen. "
            . "Vanaf 1 april vervalt het resterende overschot."
    };

    $cleanupStmt = db()->prepare(
        'DELETE FROM notifications
         WHERE user_id = ?
           AND type = ?
           AND notification_key <> ?'
    );

    $cleanupStmt->execute([
        $userId,
        'carryover',
        $notificationKey
    ]);

    $stmt = db()->prepare(
        'INSERT INTO notifications
            (user_id, type, title, message, notification_key)
         VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
            title = VALUES(title),
            message = VALUES(message)'
    );

    $stmt->execute([
        $userId,
        'carryover',
        $title,
        $message,
        $notificationKey
    ]);
}

/*
|--------------------------------------------------------------------------
| Meldingen na een wijziging opnieuw berekenen
|--------------------------------------------------------------------------
*/

function refresh_carryover_notification(int $userId): void
{
    $stmt = db()->prepare(
        'SELECT * FROM users WHERE id = ?'
    );

    $stmt->execute([$userId]);

    $employee = $stmt->fetch();

    if (!$employee) {
        return;
    }

    create_carryover_notification(
        $userId,
        $employee
    );
}

/*
|--------------------------------------------------------------------------
| GET: gegevens ophalen
|--------------------------------------------------------------------------
*/

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {

    /*
    |--------------------------------------------------------------------------
    | Aanvragen ophalen voor de admin
    |--------------------------------------------------------------------------
    */

    if (isset($_GET['requests'])) {
        if ($user['role'] !== 'admin') {
            json_error('Geen toegang.', 403);
        }

        $stmt = db()->query(
            "SELECT
                r.*,
                u.name AS employee_name
             FROM leave_requests r
             JOIN users u ON u.id = r.user_id
             WHERE r.status = 'pending'
             ORDER BY r.created_at ASC"
        );

        echo json_encode([
            'requests' => $stmt->fetchAll()
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | Meldingen ophalen
    |--------------------------------------------------------------------------
    */

    if (isset($_GET['notifications'])) {
        refresh_carryover_notification((int)$user['id']);

        $notificationStmt = db()->prepare(
            'SELECT
                id,
                type,
                title,
                message,
                created_at,
                read_at
             FROM notifications
             WHERE user_id = ?
             ORDER BY created_at DESC, id DESC'
        );

        $notificationStmt->execute([$user['id']]);

        $notifications = $notificationStmt->fetchAll();

        $unreadCount = 0;

        foreach ($notifications as $notification) {
            if ($notification['read_at'] === null) {
                $unreadCount++;
            }
        }

        echo json_encode([
            'notifications' => $notifications,
            'unread_count' => $unreadCount
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | Jaarsaldo ophalen
    |--------------------------------------------------------------------------
    */

    if (isset($_GET['balance_year'])) {
        $year = filter_var(
            $_GET['balance_year'],
            FILTER_VALIDATE_INT
        );

        if ($year === false || $year < 2000 || $year > 2200) {
            json_error('Ongeldig kalenderjaar.');
        }

        $balance = calculate_employee_balance(
            (int)$user['id'],
            $year,
            $user
        );

        echo json_encode([
            'year' => $year,
            'annual_allowance' => $balance['annual_allowance'],
            'credit_hours' => $balance['credit_hours'],
            'carryover_hours' => $balance['carryover_hours'],
            'excess_hours' => $balance['excess_hours'],
            'excess_used' => $balance['excess_used'],
            'excess_remaining' => $balance['excess_remaining'],
            'total_available' => $balance['total_available'],
            'used' => $balance['used'],
            'payout_hours' => $balance['payout_hours'],
            'remaining' => $balance['remaining'],
            'hours_per_day' => $balance['hours_per_day'],
            'available_days' => round(
                $balance['total_available'] / $balance['hours_per_day'],
                2
            ),
            'used_days' => round(
                $balance['used'] / $balance['hours_per_day'],
                2
            ),
            'remaining_days' => round(
                $balance['remaining'] / $balance['hours_per_day'],
                2
            )
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | Uitbetalingen voor een bepaald jaar ophalen
    |--------------------------------------------------------------------------
    */

    if (isset($_GET['payouts_year'])) {
        $year = filter_var(
            $_GET['payouts_year'],
            FILTER_VALIDATE_INT
        );

        if ($year === false || $year < 2000 || $year > 2200) {
            json_error('Ongeldig kalenderjaar.');
        }

        $yearStart = $year . '-01-01';
        $nextYearStart = ($year + 1) . '-01-01';

        $sql = 'SELECT
                    p.id,
                    p.user_id,
                    p.payout_date,
                    p.hours,
                    p.note,
                    u.name
                FROM leave_payouts p
                JOIN users u ON u.id = p.user_id
                WHERE p.payout_date >= ?
                  AND p.payout_date < ?';

        $params = [$yearStart, $nextYearStart];

        if ($user['role'] !== 'admin') {
            $sql .= ' AND p.user_id = ?';
            $params[] = $user['id'];
        } elseif (isset($_GET['user_id'])) {
            $sql .= ' AND p.user_id = ?';
            $params[] = (int)$_GET['user_id'];
        }

        $sql .= ' ORDER BY p.payout_date DESC, p.id DESC';

        $stmt = db()->prepare($sql);
        $stmt->execute($params);

        echo json_encode(
            $stmt->fetchAll(),
            JSON_UNESCAPED_UNICODE
        );

        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | Kalenderdatums controleren
    |--------------------------------------------------------------------------
    */

    $start = (string)($_GET['start'] ?? date('Y-m-01'));
    $end = (string)($_GET['end'] ?? date('Y-m-t'));

    if (!valid_date($start) || !valid_date($end)) {
        json_error('Ongeldige kalenderdatums.');
    }

    if ($end < $start) {
        json_error('De einddatum ligt vóór de begindatum.');
    }

    $isAdmin = $user['role'] === 'admin';

    /*
    |--------------------------------------------------------------------------
    | Definitieve boekingen ophalen
    |--------------------------------------------------------------------------
    */

    $sql = 'SELECT
                l.id,
                l.user_id,
                l.start_date,
                l.end_date,
                l.start_time,
                l.end_time,
                l.hours,
                l.calculation_mode,
                l.booking_type,
                l.note,
                u.name
            FROM leave_entries l
            JOIN users u ON u.id = l.user_id
            WHERE l.start_date <= ? AND l.end_date >= ?';

    $params = [$end, $start];

    if (!$isAdmin) {
        $sql .= ' AND l.user_id = ?';
        $params[] = $user['id'];
    }

    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    $events = [];

    foreach ($stmt->fetchAll() as $r) {
        $bookingType = $r['booking_type'];

        $prefix = $isAdmin ? $r['name'] . ' — ' : '';
        $noteText = $r['note'] ? ' · ' . $r['note'] : '';

        switch ($bookingType) {
            case 'sick':
                $title = $prefix . 'Ziek' . $noteText;
                $backgroundColor = '#000000';
                $borderColor = '#000000';
                break;

            case 'doctor':
                $title = $prefix . 'Doktersafspraak' . $noteText;
                $backgroundColor = '#2563eb';
                $borderColor = '#1d4ed8';
                break;

            case 'dentist':
                $title = $prefix . 'Tandartsafspraak' . $noteText;
                $backgroundColor = '#0f766e';
                $borderColor = '#115e59';
                break;

            case 'specialist':
                $title = $prefix . 'Specialistafspraak' . $noteText;
                $backgroundColor = '#7c3aed';
                $borderColor = '#6d28d9';
                break;

            case 'leave':
            default:
                $title = $prefix .
                    number_format((float)$r['hours'], 2, ',', '.') .
                    ' uur verlof' .
                    $noteText;

                $backgroundColor = '#dc2626';
                $borderColor = '#b91c1c';
                break;
        }

        $classNames = [];

        if ($bookingType === 'sick') {
            $classNames[] = 'sick-event';
        } elseif ($bookingType === 'doctor') {
            $classNames[] = 'doctor-event';
        } elseif ($bookingType === 'dentist') {
            $classNames[] = 'dentist-event';
        } elseif ($bookingType === 'specialist') {
            $classNames[] = 'specialist-event';
        }

        $events[] = [
            'id' => (string)$r['id'],
            'title' => $title,
            'start' => $r['start_date'],
            'end' => (new DateTimeImmutable($r['end_date']))
                ->modify('+1 day')
                ->format('Y-m-d'),
            'allDay' => true,
            'backgroundColor' => $backgroundColor,
            'borderColor' => $borderColor,
            'textColor' => '#ffffff',
            'classNames' => $classNames,
            'extendedProps' => [
                'entry_type' => $bookingType,
                'user_id' => (int)$r['user_id'],
                'hours' => (float)$r['hours'],
                'mode' => $r['calculation_mode'],
                'note' => $r['note'],
                'name' => $r['name'],
                'start_time' => $r['start_time'],
                'end_time' => $r['end_time'],
                'request_status' => 'approved'
            ]
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Aanvragen in afwachting ophalen voor de kalender
    |--------------------------------------------------------------------------
    | Uitbetalingsaanvragen worden hier bewust uitgesloten.
    */

    $requestSql = 'SELECT
                    r.*,
                    u.name
                   FROM leave_requests r
                   JOIN users u ON u.id = r.user_id
                   WHERE r.status = ?
                     AND r.booking_type <> ?
                     AND r.start_date <= ?
                     AND r.end_date >= ?';

    $requestParams = [
        'pending',
        'payout',
        $end,
        $start
    ];

    if (!$isAdmin) {
        $requestSql .= ' AND r.user_id = ?';
        $requestParams[] = $user['id'];
    }

    $requestSql .= ' ORDER BY r.start_date ASC';

    $requestStmt = db()->prepare($requestSql);
    $requestStmt->execute($requestParams);

    foreach ($requestStmt->fetchAll() as $r) {
        $bookingType = $r['booking_type'];

        $prefix = $isAdmin ? $r['name'] . ' — ' : '';
        $noteText = $r['note'] ? ' · ' . $r['note'] : '';

        switch ($bookingType) {
            case 'doctor':
                $title = $prefix . 'Doktersafspraak' . $noteText;
                $backgroundColor = '#60a5fa';
                $borderColor = '#2563eb';
                break;

            case 'dentist':
                $title = $prefix . 'Tandartsafspraak' . $noteText;
                $backgroundColor = '#5eead4';
                $borderColor = '#0f766e';
                break;

            case 'specialist':
                $title = $prefix . 'Specialistafspraak' . $noteText;
                $backgroundColor = '#c4b5fd';
                $borderColor = '#7c3aed';
                break;

            case 'leave':
            default:
                $title = $prefix .
                    number_format((float)$r['hours'], 2, ',', '.') .
                    ' uur verlof';

                $backgroundColor = '#fca5a5';
                $borderColor = '#dc2626';
                break;
        }

        $events[] = [
            'id' => 'request-' . $r['id'],
            'title' => '⏳ In afwachting — ' . $title,
            'start' => $r['start_date'],
            'end' => (new DateTimeImmutable($r['end_date']))
                ->modify('+1 day')
                ->format('Y-m-d'),
            'allDay' => true,
            'backgroundColor' => $backgroundColor,
            'borderColor' => $borderColor,
            'textColor' => '#1e293b',
            'classNames' => ['pending-request-event'],
            'editable' => false,
            'extendedProps' => [
                'entry_type' => $bookingType,
                'request_id' => (int)$r['id'],
                'request_status' => 'pending',
                'pending_request' => true,
                'user_id' => (int)$r['user_id'],
                'hours' => (float)$r['hours'],
                'mode' => $r['calculation_mode'],
                'note' => $r['note'],
                'name' => $r['name'],
                'start_time' => $r['start_time'],
                'end_time' => $r['end_time']
            ]
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Tijd-voor-tijdboekingen ophalen
    |--------------------------------------------------------------------------
    */

    $creditSql = 'SELECT
                    t.id,
                    t.user_id,
                    t.work_date,
                    t.minutes,
                    t.note,
                    u.name
                  FROM time_credits t
                  JOIN users u ON u.id = t.user_id
                  WHERE t.work_date >= ? AND t.work_date <= ?';

    $creditParams = [$start, $end];

    if (!$isAdmin) {
        $creditSql .= ' AND t.user_id = ?';
        $creditParams[] = $user['id'];
    }

    $creditStmt = db()->prepare($creditSql);
    $creditStmt->execute($creditParams);

    foreach ($creditStmt->fetchAll() as $r) {
        $creditHours = (int)$r['minutes'] / 60;

        $events[] = [
            'id' => 'credit-' . $r['id'],
            'title' =>
                ($isAdmin ? $r['name'] . ' — ' : '') .
                '+' .
                number_format($creditHours, 2, ',', '.') .
                ' uur tijd-voor-tijd' .
                ($r['note'] ? ' · ' . $r['note'] : ''),
            'start' => $r['work_date'],
            'end' => (new DateTimeImmutable($r['work_date']))
                ->modify('+1 day')
                ->format('Y-m-d'),
            'allDay' => true,
            'backgroundColor' => '#26965b',
            'borderColor' => '#26965b',
            'textColor' => '#ffffff',
            'classNames' => ['time-credit-event'],
            'extendedProps' => [
                'entry_type' => 'time_credit',
                'user_id' => (int)$r['user_id'],
                'minutes' => (int)$r['minutes'],
                'note' => $r['note'],
                'name' => $r['name']
            ]
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Nationale feestdagen toevoegen
    |--------------------------------------------------------------------------
    */

    $holidays = dutch_holidays(
        (int)substr($start, 0, 4),
        (int)substr($end, 0, 4)
    );

    foreach ($holidays as $date => $name) {
        if ($date >= $start && $date <= $end) {
            $events[] = [
                'title' => $name,
                'start' => $date,
                'allDay' => true,
                'classNames' => ['holiday-event'],
                'editable' => false,
                'extendedProps' => [
                    'holiday' => true
                ]
            ];
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Verplichte brugdagen toevoegen
    |--------------------------------------------------------------------------
    */

    $bridgeDays = mandatory_bridge_days(
        (int)substr($start, 0, 4),
        (int)substr($end, 0, 4)
    );

    if ($isAdmin) {
        $employeeStmt = db()->query(
            'SELECT id, name FROM users ORDER BY name'
        );

        $calendarEmployees = $employeeStmt->fetchAll();
    } else {
        $calendarEmployees = [[
            'id' => $user['id'],
            'name' => $user['name']
        ]];
    }

    foreach ($bridgeDays as $date => $name) {
        if ($date < $start || $date > $end) {
            continue;
        }

        foreach ($calendarEmployees as $employee) {
            $events[] = [
                'id' => 'bridge-' . $employee['id'] . '-' . $date,
                'title' =>
                    ($isAdmin ? $employee['name'] . ' — ' : '') .
                    $name,
                'start' => $date,
                'end' => (new DateTimeImmutable($date))
                    ->modify('+1 day')
                    ->format('Y-m-d'),
                'allDay' => true,
                'backgroundColor' => '#7c3aed',
                'borderColor' => '#6d28d9',
                'textColor' => '#ffffff',
                'classNames' => ['mandatory-bridge-event'],
                'editable' => false,
                'extendedProps' => [
                    'holiday' => true,
                    'mandatory_bridge' => true,
                    'user_id' => (int)$employee['id']
                ]
            ];
        }
    }

    echo json_encode($events, JSON_UNESCAPED_UNICODE);
    exit;
}

/*
|--------------------------------------------------------------------------
| POST: wijzigingen verwerken
|--------------------------------------------------------------------------
*/

if ($method !== 'POST') {
    json_error('Methode niet toegestaan.', 405);
}

/*
|--------------------------------------------------------------------------
| Invoer uitlezen en CSRF controleren
|--------------------------------------------------------------------------
*/

$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    $input = $_POST;
}

if (!hash_equals(
    csrf_token(),
    (string)($input['csrf'] ?? '')
)) {
    json_error('Sessie verlopen. Vernieuw de pagina.', 419);
}

$action = (string)($input['action'] ?? '');

/*
|--------------------------------------------------------------------------
| Eigen aanvraag verwijderen zolang deze in afwachting is
|--------------------------------------------------------------------------
*/

if ($action === 'delete_request') {
    if ($user['role'] === 'admin') {
        json_error(
            'Een admin kan deze aanvraag niet op deze manier verwijderen.',
            403
        );
    }

    $requestId = (int)($input['request_id'] ?? 0);

    if ($requestId <= 0) {
        json_error('Ongeldige aanvraag.');
    }

    $stmt = db()->prepare(
        "DELETE FROM leave_requests
         WHERE id = ?
           AND user_id = ?
           AND status = 'pending'"
    );

    $stmt->execute([
        $requestId,
        $user['id']
    ]);

    if ($stmt->rowCount() === 0) {
        json_error(
            'Deze aanvraag bestaat niet meer of is al beoordeeld.',
            404
        );
    }

    echo json_encode([
        'ok' => true,
        'success' => true
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

/*
|--------------------------------------------------------------------------
| Aanvraag goedkeuren of afwijzen
|--------------------------------------------------------------------------
*/

if (in_array($action, ['approve_request', 'reject_request'], true)) {
    if ($user['role'] !== 'admin') {
        json_error('Alleen een admin kan aanvragen beoordelen.', 403);
    }

    $requestId = (int)($input['request_id'] ?? $input['id'] ?? 0);

    if ($requestId <= 0) {
        json_error('Ongeldige aanvraag.');
    }

    $pdo = db();

    try {
        $pdo->beginTransaction();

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
            throw new RuntimeException(
                'Deze aanvraag is al beoordeeld.'
            );
        }

        $employeeId = (int)$request['user_id'];

        if ($action === 'approve_request') {

            /*
            |--------------------------------------------------------------------------
            | Uitbetalingsaanvraag goedkeuren
            |--------------------------------------------------------------------------
            */

            if ($request['booking_type'] === 'payout') {

                // Medewerker vergrendelen om gelijktijdige uitbetalingen te voorkomen.
                $employeeStmt = $pdo->prepare(
                    'SELECT * FROM users WHERE id = ? FOR UPDATE'
                );

                $employeeStmt->execute([$employeeId]);
                $employee = $employeeStmt->fetch();

                if (!$employee) {
                    throw new RuntimeException(
                        'Medewerker niet gevonden.'
                    );
                }

                $payoutDate = $request['start_date'];
                $payoutHours = round((float)$request['hours'], 2);

                if (
                    !valid_date($payoutDate) ||
                    $payoutHours <= 0
                ) {
                    throw new RuntimeException(
                        'De uitbetalingsaanvraag bevat ongeldige gegevens.'
                    );
                }

                // Saldo opnieuw controleren op het moment van goedkeuren.
                $maximumPayout = maximum_payout_hours(
                    $employeeId,
                    $payoutDate,
                    $employee
                );

                if ($payoutHours > $maximumPayout) {
                    throw new RuntimeException(
                        'Onvoldoende verlofsaldo om deze uitbetaling goed te keuren. '
                        . 'Er kan maximaal '
                        . number_format($maximumPayout, 2, ',', '.')
                        . ' uur worden uitbetaald.'
                    );
                }

                // Definitieve uitbetaling opslaan.
                $insert = $pdo->prepare(
                    'INSERT INTO leave_payouts
                        (user_id, payout_date, hours, note)
                     VALUES (?, ?, ?, ?)'
                );

                $insert->execute([
                    $employeeId,
                    $payoutDate,
                    $payoutHours,
                    $request['note']
                ]);

                // Aanvraag goedkeuren. Geen kalenderboeking aanmaken.
                $update = $pdo->prepare(
                    "UPDATE leave_requests
                     SET status = 'approved',
                         reviewed_at = NOW(),
                         reviewed_by = ?
                     WHERE id = ?"
                );

                $update->execute([
                    $user['id'],
                    $requestId
                ]);

                $title = 'Uitbetalingsaanvraag goedgekeurd';

                $message = 'Je aanvraag om '
                    . number_format($payoutHours, 2, ',', '.')
                    . ' uur te laten uitbetalen is goedgekeurd.';

            } else {

                /*
                |--------------------------------------------------------------------------
                | Gewone verlof- of afspraakaanvraag goedkeuren
                |--------------------------------------------------------------------------
                */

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

                $update = $pdo->prepare(
                    "UPDATE leave_requests
                     SET status = 'approved',
                         entry_id = ?,
                         reviewed_at = NOW(),
                         reviewed_by = ?
                     WHERE id = ?"
                );

                $update->execute([
                    $entryId,
                    $user['id'],
                    $requestId
                ]);

                $title = 'Aanvraag goedgekeurd';

                $message = 'Je aanvraag voor '
                    . $request['start_date']
                    . ' is goedgekeurd.';
            }

        } else {

            /*
            |--------------------------------------------------------------------------
            | Aanvraag afwijzen
            |--------------------------------------------------------------------------
            */

            $update = $pdo->prepare(
                "UPDATE leave_requests
                 SET status = 'rejected',
                     reviewed_at = NOW(),
                     reviewed_by = ?
                 WHERE id = ?"
            );

            $update->execute([
                $user['id'],
                $requestId
            ]);

            if ($request['booking_type'] === 'payout') {
                $title = 'Uitbetalingsaanvraag afgewezen';

                $message = 'Je aanvraag om '
                    . number_format((float)$request['hours'], 2, ',', '.')
                    . ' uur te laten uitbetalen is afgewezen.';
            } else {
                $title = 'Aanvraag afgewezen';

                $message = 'Je aanvraag voor '
                    . $request['start_date']
                    . ' is afgewezen.';
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Medewerker informeren
        |--------------------------------------------------------------------------
        */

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

        if (
            $action === 'approve_request' ||
            $request['booking_type'] === 'payout'
        ) {
            refresh_carryover_notification($employeeId);
        }

        echo json_encode([
            'ok' => true,
            'success' => true,
            'status' => $action === 'approve_request'
                ? 'approved'
                : 'rejected',
            'booking_type' => $request['booking_type']
        ], JSON_UNESCAPED_UNICODE);

        exit;

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        json_error($e->getMessage());
    }
}

/*
|--------------------------------------------------------------------------
| Alle meldingen als gelezen markeren
|--------------------------------------------------------------------------
*/

if ($action === 'mark_notifications_read') {
    $stmt = db()->prepare(
        'UPDATE notifications
         SET read_at = NOW()
         WHERE user_id = ?
           AND read_at IS NULL'
    );

    $stmt->execute([$user['id']]);

    echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    exit;
}

/*
|--------------------------------------------------------------------------
| Uitbetaling opslaan of aanvragen
|--------------------------------------------------------------------------
*/

if ($action === 'save_payout') {

    $targetUser = get_target_user($user, $input);

    // Medewerkers mogen alleen voor zichzelf een aanvraag indienen.
    if ($user['role'] !== 'admin') {
        $targetUser = (int)$user['id'];
    }

    $payoutDate = (string)($input['payout_date'] ?? '');

    $hours = filter_var(
        $input['hours'] ?? null,
        FILTER_VALIDATE_FLOAT
    );

    $note = trim((string)($input['note'] ?? ''));

    if (!valid_date($payoutDate)) {
        json_error('Kies een geldige uitbetalingsdatum.');
    }

    if ($hours === false || $hours <= 0 || $hours > 1000) {
        json_error('Vul een geldig aantal uit te betalen uren in.');
    }

    $hours = round((float)$hours, 2);

    if ($hours <= 0) {
        json_error('Het aantal uren moet groter zijn dan 0.');
    }

    $targetStmt = db()->prepare(
        'SELECT * FROM users WHERE id = ?'
    );

    $targetStmt->execute([$targetUser]);
    $target = $targetStmt->fetch();

    if (!$target) {
        json_error('Medewerker niet gevonden.');
    }

    // Controleer of er voldoende saldo is.
    $maximumPayout = maximum_payout_hours(
        $targetUser,
        $payoutDate,
        $target
    );

    if ($hours > $maximumPayout) {
        json_error(
            'Er is onvoldoende verlofsaldo. '
            . 'Je kunt maximaal '
            . number_format($maximumPayout, 2, ',', '.')
            . ' uur uitbetalen.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Medewerker: aanvraag aanmaken
    |--------------------------------------------------------------------------
    */

    if ($user['role'] !== 'admin') {

        $stmt = db()->prepare(
            "INSERT INTO leave_requests (
                user_id,
                start_date,
                end_date,
                start_time,
                end_time,
                hours,
                calculation_mode,
                booking_type,
                note,
                status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')"
        );

        $stmt->execute([
            $targetUser,
            $payoutDate,
            $payoutDate,
            null,
            null,
            $hours,
            'manual',
            'payout',
            mb_substr($note, 0, 255)
        ]);

        echo json_encode([
            'ok' => true,
            'success' => true,
            'pending' => true,
            'message' => 'Je uitbetalingsaanvraag is ingediend en wacht op goedkeuring.',
            'hours' => $hours,
            'booking_type' => 'payout'
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | Admin: rechtstreeks definitief registreren
    |--------------------------------------------------------------------------
    */

    db()->prepare(
        'INSERT INTO leave_payouts
            (user_id, payout_date, hours, note)
         VALUES (?, ?, ?, ?)'
    )->execute([
        $targetUser,
        $payoutDate,
        $hours,
        mb_substr($note, 0, 255)
    ]);

    refresh_carryover_notification($targetUser);

    echo json_encode([
        'ok' => true,
        'success' => true,
        'pending' => false,
        'hours' => $hours,
        'booking_type' => 'payout'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

/*
|--------------------------------------------------------------------------
| Uitbetaling verwijderen
|--------------------------------------------------------------------------
*/

if ($action === 'delete_payout') {
    $id = (int)($input['id'] ?? 0);

    if ($id <= 0) {
        json_error('Ongeldige uitbetaling.');
    }

    $stmt = db()->prepare(
        'SELECT * FROM leave_payouts WHERE id = ?'
    );

    $stmt->execute([$id]);
    $existing = $stmt->fetch();

    if (!$existing) {
        json_error('Uitbetaling niet gevonden.', 404);
    }

    check_entry_access($user, $existing);

    db()->prepare(
        'DELETE FROM leave_payouts WHERE id = ?'
    )->execute([$id]);

    refresh_carryover_notification(
        (int)$existing['user_id']
    );

    echo json_encode(['ok' => true]);
    exit;
}

/*
|--------------------------------------------------------------------------
| Tijd voor tijd opslaan of aanpassen
|--------------------------------------------------------------------------
*/

if ($action === 'save_credit') {
    $id = (string)($input['id'] ?? '');

    if (str_starts_with($id, 'credit-')) {
        $id = substr($id, 7);
    }

    $id = (int)$id;

    $targetUser = get_target_user($user, $input);
    $workDate = (string)($input['work_date'] ?? '');

    $minutes = filter_var(
        $input['minutes'] ?? null,
        FILTER_VALIDATE_INT
    );

    $note = trim((string)($input['note'] ?? ''));

    if (!valid_date($workDate)) {
        json_error('Kies een geldige datum.');
    }

    if ($minutes === false || $minutes < 15) {
        json_error('Tijd-voor-tijd moet minimaal 15 minuten zijn.');
    }

    if ($minutes > 2147483647) {
        json_error('Het ingevoerde aantal minuten is te groot.');
    }

    $targetStmt = db()->prepare(
        'SELECT id FROM users WHERE id = ?'
    );

    $targetStmt->execute([$targetUser]);

    if (!$targetStmt->fetch()) {
        json_error('Medewerker niet gevonden.');
    }

    $oldTargetUser = null;

    if ($id > 0) {
        $existingStmt = db()->prepare(
            'SELECT * FROM time_credits WHERE id = ?'
        );

        $existingStmt->execute([$id]);
        $existing = $existingStmt->fetch();

        if (!$existing) {
            json_error('Tijd-voor-tijdboeking niet gevonden.', 404);
        }

        check_entry_access($user, $existing);

        $oldTargetUser = (int)$existing['user_id'];

        if ($user['role'] !== 'admin') {
            $targetUser = (int)$user['id'];
        }

        db()->prepare(
            'UPDATE time_credits
             SET user_id = ?, work_date = ?, minutes = ?, note = ?
             WHERE id = ?'
        )->execute([
            $targetUser,
            $workDate,
            $minutes,
            mb_substr($note, 0, 255),
            $id
        ]);
    } else {
        db()->prepare(
            'INSERT INTO time_credits
                (user_id, work_date, minutes, note)
             VALUES (?, ?, ?, ?)'
        )->execute([
            $targetUser,
            $workDate,
            $minutes,
            mb_substr($note, 0, 255)
        ]);
    }

    if ($oldTargetUser !== null && $oldTargetUser !== $targetUser) {
        refresh_carryover_notification($oldTargetUser);
    }

    refresh_carryover_notification($targetUser);

    echo json_encode([
        'ok' => true,
        'minutes' => $minutes,
        'hours' => round($minutes / 60, 2)
    ]);

    exit;
}

/*
|--------------------------------------------------------------------------
| Tijd voor tijd verwijderen
|--------------------------------------------------------------------------
*/

if ($action === 'delete_credit') {
    $id = (string)($input['id'] ?? '');

    if (str_starts_with($id, 'credit-')) {
        $id = substr($id, 7);
    }

    $id = (int)$id;

    $stmt = db()->prepare(
        'SELECT * FROM time_credits WHERE id = ?'
    );

    $stmt->execute([$id]);
    $existing = $stmt->fetch();

    if (!$existing) {
        json_error('Tijd-voor-tijdboeking niet gevonden.', 404);
    }

    check_entry_access($user, $existing);

    db()->prepare(
        'DELETE FROM time_credits WHERE id = ?'
    )->execute([$id]);

    refresh_carryover_notification(
        (int)$existing['user_id']
    );

    echo json_encode(['ok' => true]);
    exit;
}

/*
|--------------------------------------------------------------------------
| Verlof, ziek, dokter, tandarts of specialist opslaan of aanpassen
|--------------------------------------------------------------------------
*/

if ($action === 'save') {
    $id = (int)($input['id'] ?? 0);

    $targetUser = get_target_user($user, $input);

    $start = (string)($input['start_date'] ?? '');
    $end = (string)($input['end_date'] ?? '');

    $startTime = (string)($input['start_time'] ?? '');
    $endTime = (string)($input['end_time'] ?? '');

    $mode = (string)($input['calculation_mode'] ?? 'automatic');
    $bookingType = (string)($input['booking_type'] ?? 'leave');

    $note = trim((string)($input['note'] ?? ''));

    $allowedTypes = [
        'leave',
        'sick',
        'doctor',
        'dentist',
        'specialist'
    ];

    if (!in_array($bookingType, $allowedTypes, true)) {
        json_error('Ongeldig type boeking.');
    }

    $isSick = $bookingType === 'sick';

    $isAppointment = in_array(
        $bookingType,
        ['doctor', 'dentist', 'specialist'],
        true
    );

    $isNonLeave = $isSick || $isAppointment;

    if (!valid_date($start) || !valid_date($end)) {
        json_error('Kies een geldige begin- en einddatum.');
    }

    if ($end < $start) {
        json_error('De einddatum mag niet vóór de begindatum liggen.');
    }

    /*
    |--------------------------------------------------------------------------
    | Weekend controleren
    |--------------------------------------------------------------------------
    */

    $checkDate = new DateTimeImmutable($start);
    $lastDate = new DateTimeImmutable($end);

    for ($d = $checkDate; $d <= $lastDate; $d = $d->modify('+1 day')) {
        if ((int)$d->format('N') >= 6) {
            json_error(
                'Aanvragen en boekingen in het weekend zijn niet toegestaan. Kies een datum van maandag tot en met vrijdag.'
            );
        }
    }

    if (
        !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $startTime) ||
        !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $endTime)
    ) {
        json_error('Vul een geldige begin- en eindtijd in.');
    }

    if ($start === $end && $endTime <= $startTime) {
        json_error('De eindtijd moet later zijn dan de begintijd.');
    }

    if (!in_array($mode, ['automatic', 'manual'], true)) {
        json_error('Ongeldige berekeningsmethode.');
    }

    /*
    |--------------------------------------------------------------------------
    | Medewerker ophalen en persoonlijke werktijden controleren
    |--------------------------------------------------------------------------
    */

    $stmt = db()->prepare(
        'SELECT * FROM users WHERE id = ?'
    );

    $stmt->execute([$targetUser]);
    $target = $stmt->fetch();

    if (!$target) {
        json_error('Medewerker niet gevonden.');
    }

    $workStartTime = employee_work_start($target);
    $workEndTime = employee_work_end($target);

   if (!$isAppointment) {
    if ($endTime > $workEndTime) {
        json_error(
            'De eindtijd mag niet later zijn dan je normale eindtijd: '
            . $workEndTime . '.'
        );
    }
}

    /*
    |--------------------------------------------------------------------------
    | Uren berekenen
    |--------------------------------------------------------------------------
    */

    if ($isNonLeave) {
        $hours = 0.0;
        $mode = 'automatic';
    } elseif ($mode === 'automatic') {
        try {
            $hours = hours_for_range(
                $target,
                $start,
                $end,
                $startTime,
                $endTime
            );
        } catch (Throwable $e) {
            json_error($e->getMessage());
        }
    } else {
        $hours = filter_var(
            $input['hours'] ?? null,
            FILTER_VALIDATE_FLOAT
        );

        if ($hours === false || $hours <= 0 || $hours > 1000) {
            json_error(
                'Vul een geldig aantal uren in (meer dan 0 t/m 1000).'
            );
        }

        $hours = round((float)$hours, 2);

        $holidays = dutch_holidays(
            (int)substr($start, 0, 4),
            (int)substr($end, 0, 4)
        );

        $from = new DateTimeImmutable($start);
        $to = new DateTimeImmutable($end);
        $holidayNames = [];

        for ($d = $from; $d <= $to; $d = $d->modify('+1 day')) {
            $date = $d->format('Y-m-d');

            if (isset($holidays[$date])) {
                $holidayNames[] = $holidays[$date];
            }
        }

        if (!empty($holidayNames)) {
            json_error(
                'Let op: deze periode bevat een feestdag. '
                . 'Hier hoef je geen verlof voor aan te vragen. ('
                . implode(', ', array_unique($holidayNames)) . ').'
            );
        }
    }

    if ($bookingType === 'leave' && $hours <= 0) {
        json_error('Deze verlofboeking bevat geen verlofuren.');
    }

    /*
    |--------------------------------------------------------------------------
    | Nieuwe aanvraag van een medewerker opslaan
    |--------------------------------------------------------------------------
    */

    if (
        $user['role'] !== 'admin' &&
        $id === 0 &&
        in_array($bookingType, [
            'leave',
            'doctor',
            'dentist',
            'specialist'
        ], true)
    ) {
        $stmt = db()->prepare(
            "INSERT INTO leave_requests (
                user_id,
                start_date,
                end_date,
                start_time,
                end_time,
                hours,
                calculation_mode,
                booking_type,
                note,
                status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')"
        );

        $stmt->execute([
            $user['id'],
            $start,
            $end,
            $startTime,
            $endTime,
            $hours,
            $mode,
            $bookingType,
            mb_substr($note, 0, 255)
        ]);

        echo json_encode([
            'ok' => true,
            'pending' => true,
            'hours' => $hours,
            'booking_type' => $bookingType
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | Bestaande boeking aanpassen
    |--------------------------------------------------------------------------
    */

    $oldTargetUser = null;

    if ($id > 0) {
        $stmt = db()->prepare(
            'SELECT * FROM leave_entries WHERE id = ?'
        );

        $stmt->execute([$id]);
        $existing = $stmt->fetch();

        if (!$existing) {
            json_error('Boeking niet gevonden.', 404);
        }

        check_entry_access($user, $existing);

        $oldTargetUser = (int)$existing['user_id'];

        if ($user['role'] !== 'admin') {
            $targetUser = (int)$user['id'];
        }

        db()->prepare(
            'UPDATE leave_entries
             SET user_id = ?,
                 start_date = ?,
                 end_date = ?,
                 start_time = ?,
                 end_time = ?,
                 hours = ?,
                 calculation_mode = ?,
                 booking_type = ?,
                 note = ?
             WHERE id = ?'
        )->execute([
            $targetUser,
            $start,
            $end,
            $startTime,
            $endTime,
            $hours,
            $mode,
            $bookingType,
            mb_substr($note, 0, 255),
            $id
        ]);
    } else {
        /*
        |--------------------------------------------------------------------------
        | Nieuwe boeking toevoegen
        |--------------------------------------------------------------------------
        */

        db()->prepare(
            'INSERT INTO leave_entries
                (
                    user_id,
                    start_date,
                    end_date,
                    start_time,
                    end_time,
                    hours,
                    calculation_mode,
                    booking_type,
                    note
                )
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $targetUser,
            $start,
            $end,
            $startTime,
            $endTime,
            $hours,
            $mode,
            $bookingType,
            mb_substr($note, 0, 255)
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Meldingen opnieuw berekenen
    |--------------------------------------------------------------------------
    */

    if ($oldTargetUser !== null && $oldTargetUser !== $targetUser) {
        refresh_carryover_notification($oldTargetUser);
    }

    refresh_carryover_notification($targetUser);

    echo json_encode([
        'ok' => true,
        'hours' => $hours,
        'booking_type' => $bookingType
    ]);

    exit;
}

/*
|--------------------------------------------------------------------------
| Verlof, ziek, dokter, tandarts of specialist verwijderen
|--------------------------------------------------------------------------
*/

if ($action === 'delete') {
    $id = (int)($input['id'] ?? 0);

    $stmt = db()->prepare(
        'SELECT * FROM leave_entries WHERE id = ?'
    );

    $stmt->execute([$id]);
    $existing = $stmt->fetch();

    if (!$existing) {
        json_error('Boeking niet gevonden.', 404);
    }

    check_entry_access($user, $existing);

    db()->prepare(
        'DELETE FROM leave_entries WHERE id = ?'
    )->execute([$id]);

    refresh_carryover_notification(
        (int)$existing['user_id']
    );

    echo json_encode(['ok' => true]);

    exit;
}

/*
|--------------------------------------------------------------------------
| Onbekende actie
|--------------------------------------------------------------------------
*/

json_error('Onbekende actie.');
