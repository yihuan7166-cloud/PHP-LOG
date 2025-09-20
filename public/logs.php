<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>日志查询</title>
    <style>
        :root {
            color-scheme: light dark;
            font-family: "Helvetica Neue", Arial, sans-serif;
        }

        body {
            margin: 0;
            background: #f5f5f5;
            color: #333;
        }

        .container {
            margin: 0 auto;
            padding: 24px 16px 48px;
            max-width: 1080px;
        }

        h1 {
            font-size: 2rem;
            margin-bottom: 1rem;
        }

        form {
            background: #ffffff;
            border-radius: 12px;
            padding: 16px;
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.05);
            display: grid;
            gap: 12px;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            align-items: end;
        }

        form label {
            display: block;
            font-weight: 600;
            color: #555;
            margin-bottom: 6px;
        }

        form input,
        form select {
            width: 100%;
            padding: 10px 12px;
            border-radius: 8px;
            border: 1px solid #d0d7de;
            font-size: 0.95rem;
            box-sizing: border-box;
        }

        form button {
            padding: 12px 16px;
            border: none;
            border-radius: 8px;
            background: #0d6efd;
            color: #fff;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s ease-in-out;
        }

        form button:hover,
        form button:focus {
            background: #0b5ed7;
        }

        .feedback {
            margin: 16px 0;
            padding: 12px 16px;
            border-radius: 8px;
            background: #f1f8ff;
            color: #084298;
            border: 1px solid #a5d8ff;
            display: none;
        }

        .table-wrapper {
            margin-top: 24px;
            background: #fff;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.05);
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 640px;
        }

        thead {
            background: #f6f8fa;
            color: #24292f;
        }

        th,
        td {
            padding: 12px;
            border-bottom: 1px solid #eaecef;
            text-align: left;
            vertical-align: top;
        }

        tbody tr:nth-child(even) {
            background: #fafbfc;
        }

        tbody tr.date-group td {
            background: #eef6ff;
            font-weight: 700;
            color: #055160;
        }

        .no-data {
            padding: 24px;
            text-align: center;
            color: #666;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 16px;
            margin-top: 24px;
        }

        .stats-card {
            background: #fff;
            border-radius: 12px;
            padding: 16px;
            box-shadow: 0 10px 24px rgba(15, 23, 42, 0.08);
        }

        .stats-card h2 {
            margin-top: 0;
            font-size: 1.1rem;
            margin-bottom: 8px;
        }

        .stats-card ul {
            list-style: none;
            margin: 0;
            padding: 0;
        }

        .stats-card li {
            padding: 6px 0;
            border-bottom: 1px dashed #e5e7eb;
            font-size: 0.95rem;
        }

        .stats-card li:last-child {
            border-bottom: none;
        }

        .pagination {
            margin-top: 16px;
            display: flex;
            justify-content: center;
            gap: 12px;
            align-items: center;
        }

        .pagination button {
            padding: 8px 14px;
            background: #0d6efd;
            color: #fff;
            border: none;
            border-radius: 6px;
            cursor: pointer;
        }

        .pagination button:disabled {
            background: #cbd5f5;
            cursor: not-allowed;
        }

        .pagination span {
            font-weight: 600;
        }

        @media (prefers-color-scheme: dark) {
            body {
                background: #0f172a;
                color: #e2e8f0;
            }

            form,
            .table-wrapper,
            .stats-card {
                background: #1e293b;
                box-shadow: none;
            }

            form label,
            th,
            td,
            .stats-card,
            .stats-card li {
                color: #e2e8f0;
            }

            table,
            th,
            td {
                border-color: #334155;
            }

            thead {
                background: #111827;
            }

            tbody tr:nth-child(even) {
                background: #16213a;
            }

            tbody tr.date-group td {
                background: #0f172a;
            }

            .feedback {
                background: #0f172a;
                border-color: #1d4ed8;
                color: #bfdbfe;
            }

            .pagination button {
                background: #2563eb;
            }

            .pagination button:disabled {
                background: #1e3a8a;
            }
        }
    </style>
</head>
<body>
    <main class="container">
        <h1>门票日志查询</h1>
        <form id="search-form">
            <div>
                <label for="start_date">开始日期</label>
                <input type="date" id="start_date" name="start_date">
            </div>
            <div>
                <label for="end_date">结束日期</label>
                <input type="date" id="end_date" name="end_date">
            </div>
            <div>
                <label for="ticket_no">门票号</label>
                <input type="text" id="ticket_no" name="ticket_no" placeholder="支持模糊匹配">
            </div>
            <div>
                <label for="venue">场馆</label>
                <select id="venue" name="venue">
                    <option value="">全部场馆</option>
                </select>
            </div>
            <div>
                <label for="per_page">每页数量</label>
                <select id="per_page" name="per_page">
                    <option value="5">5</option>
                    <option value="10" selected>10</option>
                    <option value="20">20</option>
                </select>
            </div>
            <div>
                <button type="submit">查询</button>
            </div>
        </form>

        <div id="feedback" class="feedback" role="status"></div>

        <section class="stats" aria-live="polite">
            <article class="stats-card">
                <h2>门票关联场馆数</h2>
                <ul id="ticket-stats">
                    <li>暂无数据</li>
                </ul>
            </article>
            <article class="stats-card">
                <h2>场馆提交次数</h2>
                <ul id="venue-stats">
                    <li>暂无数据</li>
                </ul>
            </article>
        </section>

        <div class="table-wrapper" aria-live="polite">
            <table>
                <thead>
                    <tr>
                        <th scope="col">日期</th>
                        <th scope="col">场馆</th>
                        <th scope="col">门票号</th>
                        <th scope="col">提交时间</th>
                    </tr>
                </thead>
                <tbody id="logs-body">
                    <tr>
                        <td colspan="4" class="no-data">正在加载…</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <nav class="pagination" aria-label="分页导航">
            <button type="button" id="prev-page">上一页</button>
            <span id="page-info">第 1 / 1 页</span>
            <button type="button" id="next-page">下一页</button>
        </nav>
    </main>

    <script>
        const apiUrl = 'get_logs.php';
        const form = document.getElementById('search-form');
        const feedback = document.getElementById('feedback');
        const ticketStatsList = document.getElementById('ticket-stats');
        const venueStatsList = document.getElementById('venue-stats');
        const logsBody = document.getElementById('logs-body');
        const prevButton = document.getElementById('prev-page');
        const nextButton = document.getElementById('next-page');
        const pageInfo = document.getElementById('page-info');
        const venueSelect = document.getElementById('venue');
        const perPageSelect = document.getElementById('per_page');

        let currentPage = 1;
        let lastPagination = { page: 1, total_pages: 1 };

        form.addEventListener('submit', (event) => {
            event.preventDefault();
            currentPage = 1;
            loadLogs();
        });

        prevButton.addEventListener('click', () => {
            if (currentPage > 1) {
                currentPage -= 1;
                loadLogs();
            }
        });

        nextButton.addEventListener('click', () => {
            if (currentPage < lastPagination.total_pages) {
                currentPage += 1;
                loadLogs();
            }
        });

        perPageSelect.addEventListener('change', () => {
            currentPage = 1;
            loadLogs();
        });

        async function loadLogs() {
            feedback.style.display = 'none';
            setLoadingState();
            const params = collectParams();
            params.page = currentPage;

            const query = new URLSearchParams();
            Object.entries(params).forEach(([key, value]) => {
                if (value !== null && value !== '') {
                    query.append(key, value);
                }
            });

            try {
                const response = await fetch(`${apiUrl}?${query.toString()}`, {
                    headers: {
                        'Accept': 'application/json',
                    },
                });

                if (!response.ok) {
                    throw new Error(`请求失败：${response.status}`);
                }

                const payload = await response.json();
                if (!payload.success) {
                    throw new Error(payload.error || '接口返回错误。');
                }

                updateVenues(payload.available_venues);
                renderStats(payload.stats);
                renderTable(payload.data);
                updatePagination(payload.pagination);
                showFeedback(`共 ${payload.pagination.total} 条记录。`);
            } catch (error) {
                renderError(error);
            }
        }

        function collectParams() {
            const formData = new FormData(form);
            return Object.fromEntries(formData.entries());
        }

        function setLoadingState() {
            logsBody.innerHTML = '';
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = 4;
            cell.className = 'no-data';
            cell.textContent = '正在加载…';
            row.appendChild(cell);
            logsBody.appendChild(row);
        }

        function renderTable(records) {
            logsBody.innerHTML = '';
            if (!records || records.length === 0) {
                const row = document.createElement('tr');
                const cell = document.createElement('td');
                cell.colSpan = 4;
                cell.className = 'no-data';
                cell.textContent = '没有符合条件的记录。';
                row.appendChild(cell);
                logsBody.appendChild(row);
                return;
            }

            let currentDate = null;
            records.forEach((record) => {
                if (record.date !== currentDate) {
                    currentDate = record.date;
                    const groupRow = document.createElement('tr');
                    groupRow.className = 'date-group';
                    const groupCell = document.createElement('td');
                    groupCell.colSpan = 4;
                    groupCell.textContent = currentDate;
                    groupRow.appendChild(groupCell);
                    logsBody.appendChild(groupRow);
                }

                const row = document.createElement('tr');

                const venueTitle = record.venue_name && record.venue_id
                    ? `${record.venue_name}（${record.venue_id}）`
                    : (record.venue_name || record.venue_id || '—');

                const columns = [
                    record.date || '—',
                    venueTitle,
                    record.ticket_no || '—',
                    record.submitted_at || '—',
                ];

                columns.forEach((value) => {
                    const cell = document.createElement('td');
                    cell.textContent = value;
                    row.appendChild(cell);
                });

                logsBody.appendChild(row);
            });
        }

        function renderStats(stats) {
            updateList(ticketStatsList, stats?.tickets, (item) => `${item.ticket_no}：${item.unique_venues} 个场馆`);
            updateList(venueStatsList, stats?.venues, (item) => {
                const venueTitle = item.venue_name && item.venue_id
                    ? `${item.venue_name}（${item.venue_id}）`
                    : (item.venue_name || item.venue_id || '未知场馆');
                return `${venueTitle}：${item.submissions} 次提交`;
            });
        }

        function updateList(target, items, formatter) {
            target.innerHTML = '';
            if (!items || items.length === 0) {
                const li = document.createElement('li');
                li.textContent = '暂无数据';
                target.appendChild(li);
                return;
            }

            items.forEach((item) => {
                const li = document.createElement('li');
                li.textContent = formatter(item);
                target.appendChild(li);
            });
        }

        function updatePagination(pagination) {
            lastPagination = pagination;
            pageInfo.textContent = pagination.total_pages > 0
                ? `第 ${pagination.page} / ${pagination.total_pages} 页`
                : '暂无分页信息';

            prevButton.disabled = pagination.page <= 1;
            nextButton.disabled = pagination.total_pages === 0 || pagination.page >= pagination.total_pages;
        }

        function updateVenues(venues) {
            if (!Array.isArray(venues)) {
                return;
            }

            const currentValue = venueSelect.value;
            venueSelect.innerHTML = '<option value="">全部场馆</option>';
            venues.forEach((venue) => {
                const option = document.createElement('option');
                option.value = venue.venue_id || venue.venue_name || '';
                const label = venue.venue_name && venue.venue_id
                    ? `${venue.venue_name}（${venue.venue_id}）`
                    : (venue.venue_name || venue.venue_id || '未命名场馆');
                option.textContent = label;
                if (option.value === currentValue) {
                    option.selected = true;
                }
                venueSelect.appendChild(option);
            });
        }

        function showFeedback(message) {
            feedback.textContent = message;
            feedback.style.display = message ? 'block' : 'none';
        }

        function renderError(error) {
            console.error(error);
            logsBody.innerHTML = '';
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = 4;
            cell.className = 'no-data';
            cell.textContent = '查询失败，请稍后重试。';
            row.appendChild(cell);
            logsBody.appendChild(row);
            showFeedback(error.message || '查询失败');
        }

        loadLogs();
    </script>
</body>
</html>
