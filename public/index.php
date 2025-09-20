<?php

declare(strict_types=1);

date_default_timezone_set('Asia/Shanghai');

const STORAGE_PATH = __DIR__ . '/../storage/logs.json';

/**
 * Ensure the storage file exists.
 */
function ensureStorageFile(): void
{
    $dir = dirname(STORAGE_PATH);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    if (!file_exists(STORAGE_PATH)) {
        file_put_contents(STORAGE_PATH, json_encode([], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
}

/**
 * Load all records from storage.
 *
 * @return array<int, array<string, mixed>>
 */
function loadRecords(): array
{
    ensureStorageFile();
    $content = file_get_contents(STORAGE_PATH);
    if ($content === false || $content === '') {
        return [];
    }

    $data = json_decode($content, true);
    if (!is_array($data)) {
        return [];
    }

    return $data;
}

/**
 * Persist all records back to storage with file locking.
 *
 * @param array<int, array<string, mixed>> $records
 */
function persistRecords(array $records): void
{
    ensureStorageFile();
    $handle = fopen(STORAGE_PATH, 'c+');
    if ($handle === false) {
        respondJson(['error' => '无法打开存储文件'], 500);
    }

    if (!flock($handle, LOCK_EX)) {
        fclose($handle);
        respondJson(['error' => '无法锁定存储文件'], 500);
    }

    $json = json_encode($records, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        flock($handle, LOCK_UN);
        fclose($handle);
        respondJson(['error' => '数据编码失败'], 500);
    }

    ftruncate($handle, 0);
    rewind($handle);
    fwrite($handle, $json);
    fflush($handle);
    flock($handle, LOCK_UN);
    fclose($handle);
}

/**
 * Output JSON response and terminate.
 *
 * @param array<string, mixed> $payload
 */
function respondJson(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

/**
 * Retrieve input data from POST request (JSON or form-data).
 *
 * @return array<string, mixed>
 */
function getPostPayload(): array
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        $data = json_decode($raw ?: 'null', true);
        if (!is_array($data)) {
            respondJson(['error' => 'JSON 格式无效'], 400);
        }
        return $data;
    }

    return $_POST;
}

/**
 * Validate and normalize submission payload.
 *
 * @param array<string, mixed> $payload
 *
 * @return array<string, mixed>
 */
function validateSubmission(array $payload): array
{
    $errors = [];

    $data = isset($payload['data']) ? trim((string) $payload['data']) : '';
    if ($data === '') {
        $errors[] = 'data 字段不能为空';
    }

    $name = isset($payload['name']) ? trim((string) $payload['name']) : '';
    if ($name === '') {
        $errors[] = 'name 字段不能为空';
    }

    $id = isset($payload['ID']) ? trim((string) $payload['ID']) : '';
    if ($id === '') {
        $errors[] = 'ID 字段不能为空';
    } elseif (!preg_match('/^[A-Za-z0-9_-]{1,64}$/u', $id)) {
        $errors[] = 'ID 仅支持字母、数字、下划线与短横线，长度 1-64';
    }

    $ticketsInput = $payload['ticket_id'] ?? $payload['ticket_ids'] ?? null;
    if ($ticketsInput === null) {
        $errors[] = 'ticket_id 至少需要一个值';
        $tickets = [];
    } else {
        if (is_string($ticketsInput)) {
            $tickets = array_filter(array_map('trim', explode(',', $ticketsInput)));
        } elseif (is_array($ticketsInput)) {
            $tickets = array_map(static fn($value) => is_scalar($value) ? trim((string) $value) : '', $ticketsInput);
        } elseif (is_scalar($ticketsInput)) {
            $tickets = [trim((string) $ticketsInput)];
        } else {
            $tickets = [];
        }

        $tickets = array_values(array_unique(array_filter($tickets, static fn($value) => $value !== '')));
    }

    if (empty($tickets)) {
        $errors[] = 'ticket_id 至少需要一个值';
    } else {
        foreach ($tickets as $ticket) {
            if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/u', $ticket)) {
                $errors[] = sprintf('ticket_id "%s" 含有非法字符', $ticket);
            }
        }
    }

    if (!empty($errors)) {
        respondJson(['error' => '参数校验失败', 'details' => array_values(array_unique($errors))], 422);
    }

    return [
        'data' => $data,
        'name' => $name,
        'ID' => $id,
        'ticket_ids' => array_values($tickets),
    ];
}

/**
 * Filter records according to GET parameters.
 *
 * @param array<int, array<string, mixed>> $records
 * @param array<string, string>            $filters
 *
 * @return array<int, array<string, mixed>>
 */
function filterRecords(array $records, array $filters): array
{
    return array_values(array_filter($records, static function (array $record) use ($filters): bool {
        if ($filters['date'] !== '' && ($record['date'] ?? substr((string) ($record['created_at'] ?? ''), 0, 10)) !== $filters['date']) {
            return false;
        }

        if ($filters['ticket_id'] !== '') {
            $tickets = $record['ticket_ids'] ?? [];
            if (!in_array($filters['ticket_id'], $tickets, true)) {
                return false;
            }
        }

        if ($filters['venue'] !== '' && ($record['data'] ?? '') !== $filters['venue']) {
            return false;
        }

        if ($filters['name'] !== '' && ($record['name'] ?? '') !== $filters['name']) {
            return false;
        }

        if ($filters['ID'] !== '' && ($record['ID'] ?? '') !== $filters['ID']) {
            return false;
        }

        return true;
    }));
}

/**
 * Build aggregation data from records.
 *
 * @param array<int, array<string, mixed>> $records
 *
 * @return array<string, array<int, array<string, mixed>>>
 */
function buildAggregations(array $records): array
{
    $ticketAggregation = [];
    $venueAggregation = [];

    foreach ($records as $record) {
        $date = $record['date'] ?? substr((string) ($record['created_at'] ?? ''), 0, 10);
        if ($date === '' || $date === null) {
            try {
                $date = (new DateTimeImmutable($record['created_at'] ?? 'now'))->format('Y-m-d');
            } catch (Exception $exception) {
                $date = (new DateTimeImmutable('now'))->format('Y-m-d');
            }
        }

        $venue = (string) ($record['data'] ?? '');
        $tickets = $record['ticket_ids'] ?? [];

        foreach ($tickets as $ticket) {
            if (!isset($ticketAggregation[$date][$ticket])) {
                $ticketAggregation[$date][$ticket] = [];
            }
            $ticketAggregation[$date][$ticket][$venue] = true;
        }

        if (!isset($venueAggregation[$date][$venue])) {
            $venueAggregation[$date][$venue] = 0;
        }
        $venueAggregation[$date][$venue]++;
    }

    $ticketSummary = [];
    foreach ($ticketAggregation as $date => $ticketData) {
        foreach ($ticketData as $ticket => $venues) {
            $ticketSummary[] = [
                'date' => $date,
                'ticket_id' => $ticket,
                'venue_count' => count($venues),
            ];
        }
    }

    $venueSummary = [];
    foreach ($venueAggregation as $date => $venues) {
        foreach ($venues as $venue => $count) {
            $venueSummary[] = [
                'date' => $date,
                'venue' => $venue,
                'submission_count' => $count,
            ];
        }
    }

    return [
        'ticket_daily_venues' => $ticketSummary,
        'venue_daily_submissions' => $venueSummary,
    ];
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'POST') {
    $payload = getPostPayload();
    $validated = validateSubmission($payload);
    $records = loadRecords();
    $now = new DateTimeImmutable('now');
    $record = $validated + [
        'created_at' => $now->format(DateTimeInterface::ATOM),
        'date' => $now->format('Y-m-d'),
    ];
    $records[] = $record;
    persistRecords($records);

    respondJson([
        'message' => '记录已保存',
        'record' => $record,
    ], 201);
}

if (($_GET['api'] ?? '') === 'query') {
    $records = loadRecords();
    $filters = [
        'date' => isset($_GET['date']) ? trim((string) $_GET['date']) : '',
        'ticket_id' => isset($_GET['ticket_id']) ? trim((string) $_GET['ticket_id']) : '',
        'venue' => isset($_GET['venue']) ? trim((string) $_GET['venue']) : '',
        'name' => isset($_GET['name']) ? trim((string) $_GET['name']) : '',
        'ID' => isset($_GET['ID']) ? trim((string) $_GET['ID']) : '',
    ];

    if ($filters['date'] !== '' && !preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $filters['date'])) {
        respondJson(['error' => '日期格式应为 YYYY-MM-DD'], 422);
    }

    $filteredRecords = filterRecords($records, $filters);
    $aggregations = buildAggregations($filteredRecords);

    respondJson([
        'filters' => $filters,
        'total' => count($filteredRecords),
        'records' => $filteredRecords,
        'aggregations' => $aggregations,
    ]);
}

?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <title>日志查询与提交</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", "PingFang SC", sans-serif; margin: 2rem; }
        form { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; margin-bottom: 2rem; }
        label { display: flex; flex-direction: column; font-weight: 600; }
        input, button { padding: 0.5rem; font-size: 1rem; }
        table { border-collapse: collapse; width: 100%; margin-bottom: 2rem; }
        th, td { border: 1px solid #ccc; padding: 0.5rem; text-align: left; }
        th { background: #f3f4f6; }
        .message { margin-bottom: 1rem; color: #d97706; }
        button { cursor: pointer; background: #2563eb; color: #fff; border: none; border-radius: 4px; }
        button:disabled { background: #9ca3af; cursor: not-allowed; }
        h1, h2, h3 { color: #1f2937; }
        @media (max-width: 600px) { body { margin: 1rem; } }
    </style>
</head>
<body>
    <h1>日志查询与统计</h1>
    <p>使用下面的表单查询已提交的日志。支持按日期、门票号、场馆以及提交人信息过滤，结果包含聚合统计。</p>

    <form id="query-form">
        <label>
            日期
            <input type="date" name="date">
        </label>
        <label>
            门票号
            <input type="text" name="ticket_id" placeholder="例如: TICKET001">
        </label>
        <label>
            场馆
            <input type="text" name="venue" placeholder="提交时的 data 字段">
        </label>
        <label>
            姓名
            <input type="text" name="name" placeholder="提交时的 name 字段">
        </label>
        <label>
            证件号
            <input type="text" name="ID" placeholder="提交时的 ID 字段">
        </label>
        <button type="submit">查询</button>
    </form>

    <div id="message" class="message"></div>

    <section>
        <h2>提交记录</h2>
        <table id="records-table">
            <thead>
                <tr>
                    <th>提交时间</th>
                    <th>日期</th>
                    <th>姓名</th>
                    <th>证件号</th>
                    <th>场馆</th>
                    <th>门票号列表</th>
                </tr>
            </thead>
            <tbody>
                <tr><td colspan="6">暂无数据</td></tr>
            </tbody>
        </table>
    </section>

    <section>
        <h2>聚合统计</h2>
        <h3>门票每日访问场馆数</h3>
        <table id="ticket-summary">
            <thead>
                <tr>
                    <th>日期</th>
                    <th>门票号</th>
                    <th>访问场馆数</th>
                </tr>
            </thead>
            <tbody>
                <tr><td colspan="3">暂无数据</td></tr>
            </tbody>
        </table>

        <h3>场馆每日提交次数</h3>
        <table id="venue-summary">
            <thead>
                <tr>
                    <th>日期</th>
                    <th>场馆</th>
                    <th>提交次数</th>
                </tr>
            </thead>
            <tbody>
                <tr><td colspan="3">暂无数据</td></tr>
            </tbody>
        </table>
    </section>

    <script>
        const form = document.getElementById('query-form');
        const messageEl = document.getElementById('message');
        const recordsTableBody = document.querySelector('#records-table tbody');
        const ticketSummaryBody = document.querySelector('#ticket-summary tbody');
        const venueSummaryBody = document.querySelector('#venue-summary tbody');

        function setMessage(text, isError = false) {
            messageEl.textContent = text || '';
            messageEl.style.color = isError ? '#dc2626' : '#2563eb';
        }

        function renderRecords(records) {
            recordsTableBody.innerHTML = '';
            if (!records.length) {
                recordsTableBody.innerHTML = '<tr><td colspan="6">暂无数据</td></tr>';
                return;
            }

            for (const record of records) {
                const row = document.createElement('tr');
                row.innerHTML = `
                    <td>${record.created_at ?? ''}</td>
                    <td>${record.date ?? ''}</td>
                    <td>${record.name ?? ''}</td>
                    <td>${record.ID ?? ''}</td>
                    <td>${record.data ?? ''}</td>
                    <td>${(record.ticket_ids || []).join(', ')}</td>
                `;
                recordsTableBody.appendChild(row);
            }
        }

        function renderSummary(target, items, columns) {
            target.innerHTML = '';
            if (!items.length) {
                target.innerHTML = `<tr><td colspan="${columns}">暂无数据</td></tr>`;
                return;
            }

            for (const item of items) {
                const row = document.createElement('tr');
                row.innerHTML = columns === 3
                    ? `<td>${item.date}</td><td>${item.ticket_id ?? item.venue}</td><td>${item.venue_count ?? item.submission_count}</td>`
                    : '';
                target.appendChild(row);
            }
        }

        async function fetchQuery(params) {
            const searchParams = new URLSearchParams(params);
            searchParams.append('api', 'query');
            const response = await fetch(`${form.getAttribute('action') || 'index.php'}?${searchParams.toString()}`, {
                headers: {
                    'Accept': 'application/json'
                }
            });

            if (!response.ok) {
                const text = await response.text();
                throw new Error(text || '查询失败');
            }

            return response.json();
        }

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            setMessage('查询中...');

            const formData = new FormData(form);
            const params = {};
            for (const [key, value] of formData.entries()) {
                if (value) {
                    params[key] = value;
                }
            }

            try {
                const data = await fetchQuery(params);
                setMessage(`共返回 ${data.total} 条记录`);
                renderRecords(data.records || []);
                renderSummary(ticketSummaryBody, data.aggregations?.ticket_daily_venues || [], 3);
                renderSummary(venueSummaryBody, data.aggregations?.venue_daily_submissions || [], 3);
            } catch (error) {
                console.error(error);
                setMessage(error.message || '查询失败', true);
                renderRecords([]);
                renderSummary(ticketSummaryBody, [], 3);
                renderSummary(venueSummaryBody, [], 3);
            }
        });

        // 载入页面时默认查询全部数据
        form.dispatchEvent(new Event('submit'));
    </script>
</body>
</html>
