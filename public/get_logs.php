<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

$dataFile = __DIR__ . '/../data/logs.json';
if (!is_readable($dataFile)) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => '日志数据文件不可读取。',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$rawContent = file_get_contents($dataFile);
if ($rawContent === false) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => '无法加载日志数据文件。',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$records = json_decode($rawContent, true);
if (!is_array($records)) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => '日志数据格式错误。',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$filters = [
    'date' => trim((string)($_GET['date'] ?? '')),
    'start_date' => trim((string)($_GET['start_date'] ?? '')),
    'end_date' => trim((string)($_GET['end_date'] ?? '')),
    'ticket_no' => trim((string)($_GET['ticket_no'] ?? '')),
    'venue' => trim((string)($_GET['venue'] ?? '')),
];

if ($filters['start_date'] !== '' && $filters['end_date'] !== '' && $filters['start_date'] > $filters['end_date']) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => '开始日期不能晚于结束日期。',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$page = (int)($_GET['page'] ?? 1);
$perPage = (int)($_GET['per_page'] ?? 10);

$page = $page > 0 ? $page : 1;
$perPage = $perPage > 0 ? $perPage : 10;
$perPage = $perPage <= 100 ? $perPage : 100;

$filtered = array_values(array_filter($records, static function (array $record) use ($filters): bool {
    $date = $record['date'] ?? '';
    $ticket = $record['ticket_no'] ?? '';
    $venueId = $record['venue_id'] ?? '';
    $venueName = $record['venue_name'] ?? '';

    if ($filters['date'] !== '' && $date !== $filters['date']) {
        return false;
    }

    if ($filters['start_date'] !== '' && $date < $filters['start_date']) {
        return false;
    }

    if ($filters['end_date'] !== '' && $date > $filters['end_date']) {
        return false;
    }

    if ($filters['ticket_no'] !== '' && stripos((string)$ticket, $filters['ticket_no']) === false) {
        return false;
    }

    if ($filters['venue'] !== '') {
        $matchId = stripos((string)$venueId, $filters['venue']) !== false;
        $matchName = stripos((string)$venueName, $filters['venue']) !== false;
        if (!$matchId && !$matchName) {
            return false;
        }
    }

    return true;
}));

usort($filtered, static function (array $a, array $b): int {
    return strcmp($a['submitted_at'] ?? '', $b['submitted_at'] ?? '');
});

$total = count($filtered);
$totalPages = $total > 0 ? (int)ceil($total / $perPage) : 0;
$page = $totalPages > 0 ? max(1, min($page, $totalPages)) : 1;
$offset = ($page - 1) * $perPage;
$paginated = $total > 0 ? array_slice($filtered, $offset, $perPage) : [];

$ticketVenueSet = [];
$venueSubmissionCounts = [];

foreach ($filtered as $record) {
    $ticketNo = (string)($record['ticket_no'] ?? '');
    $venueId = (string)($record['venue_id'] ?? '');
    $venueName = (string)($record['venue_name'] ?? '');
    $venueKey = $venueId . '|' . $venueName;

    if (!isset($ticketVenueSet[$ticketNo])) {
        $ticketVenueSet[$ticketNo] = [];
    }
    $ticketVenueSet[$ticketNo][$venueKey] = true;

    if (!isset($venueSubmissionCounts[$venueKey])) {
        $venueSubmissionCounts[$venueKey] = [
            'venue_id' => $venueId,
            'venue_name' => $venueName,
            'submissions' => 0,
        ];
    }
    $venueSubmissionCounts[$venueKey]['submissions']++;
}

$ticketStats = [];
foreach ($ticketVenueSet as $ticketNo => $venues) {
    $ticketStats[] = [
        'ticket_no' => $ticketNo,
        'unique_venues' => count($venues),
    ];
}

usort($ticketStats, static function (array $a, array $b): int {
    $countComparison = $b['unique_venues'] <=> $a['unique_venues'];
    if ($countComparison !== 0) {
        return $countComparison;
    }
    return strcmp($a['ticket_no'], $b['ticket_no']);
});

$venueStats = array_values($venueSubmissionCounts);
usort($venueStats, static function (array $a, array $b): int {
    $countComparison = $b['submissions'] <=> $a['submissions'];
    if ($countComparison !== 0) {
        return $countComparison;
    }
    return strcmp($a['venue_id'] . $a['venue_name'], $b['venue_id'] . $b['venue_name']);
});

$availableVenuesMap = [];
$availableDates = [];
foreach ($records as $record) {
    $venueId = (string)($record['venue_id'] ?? '');
    $venueName = (string)($record['venue_name'] ?? '');
    $venueKey = $venueId . '|' . $venueName;
    if (!isset($availableVenuesMap[$venueKey])) {
        $availableVenuesMap[$venueKey] = [
            'venue_id' => $venueId,
            'venue_name' => $venueName,
        ];
    }

    if (isset($record['date'])) {
        $availableDates[] = (string)$record['date'];
    }
}

$availableVenues = array_values($availableVenuesMap);
usort($availableVenues, static function (array $a, array $b): int {
    return strcmp(($a['venue_name'] ?? '') . $a['venue_id'], ($b['venue_name'] ?? '') . $b['venue_id']);
});

$availableDates = array_values(array_unique($availableDates));
sort($availableDates);

$response = [
    'success' => true,
    'filters' => array_merge($filters, [
        'page' => $page,
        'per_page' => $perPage,
    ]),
    'pagination' => [
        'page' => $page,
        'per_page' => $perPage,
        'total' => $total,
        'total_pages' => $totalPages,
    ],
    'data' => $paginated,
    'stats' => [
        'tickets' => $ticketStats,
        'venues' => $venueStats,
    ],
    'available_venues' => $availableVenues,
    'available_dates' => $availableDates,
];

echo json_encode($response, JSON_UNESCAPED_UNICODE);
