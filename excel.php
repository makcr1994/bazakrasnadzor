<?php
require_once __DIR__ . '/config.php';
// === ЧАСТЬ 1: PHP-бэкенд (внутри одного файла) ===
$method = $_SERVER['REQUEST_METHOD'];
$api = $_GET['api'] ?? '';

// Проверка пароля администратора — НА СЕРВЕРЕ (v55: пароль больше не в исходнике).
// Пароль задаётся переменной окружения EDIT_PASSWORD (см. config.php).
if ($api === 'admin_check') {
    header('Content-Type: application/json; charset=utf-8');
    if ($method !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Метод не поддерживается'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $p = (string)($input['password'] ?? '');
    $expected = edit_password();
    $configured = (strncmp($expected, 'ЗАДАЙТЕ', 7) !== 0);
    $ok = $configured && $p !== '' && hash_equals($expected, $p);
    echo json_encode(['ok' => $ok, 'configured' => $configured], JSON_UNESCAPED_UNICODE);
    exit;
}

// Если запрос к API
if ($api === 'data') {
    try {
        $pdo = db('excel_app');
    } catch (PDOException $e) {
        http_response_code(500);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Ошибка подключения к базе: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Настройки CORS
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, DELETE');
    header('Access-Control-Allow-Headers: Content-Type');

    try {
        if ($method === 'GET') {
            $stmt = $pdo->query("SELECT headers, data, timestamp FROM excel_data ORDER BY id DESC LIMIT 1");
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                echo json_encode([
                    'headers' => json_decode($row['headers'], true),
                    'data' => json_decode($row['data'], true),
                    'timestamp' => $row['timestamp']
                ], JSON_UNESCAPED_UNICODE);
            } else {
                echo json_encode(null);
            }
        } elseif ($method === 'POST') {
            $adm = (string)($_SERVER['HTTP_X_ADMIN_PASSWORD'] ?? '');
            if ($adm === '' || !hash_equals(edit_password(), $adm)) {
                http_response_code(403);
                echo json_encode(['error' => 'Доступ только для администратора'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $input = json_decode(file_get_contents('php://input'), true);
            if (!isset($input['headers']) || !isset($input['data'])) {
                http_response_code(400);
                echo json_encode(['error' => 'Неверные данные: отсутствуют headers или data'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $headers_json = json_encode($input['headers'], JSON_UNESCAPED_UNICODE);
            $data_json = json_encode($input['data'], JSON_UNESCAPED_UNICODE);
            $stmt = $pdo->prepare("INSERT INTO excel_data (headers, data) VALUES (?, ?)");
            $stmt->execute([$headers_json, $data_json]);
            echo json_encode(['success' => true, 'timestamp' => date('Y-m-d H:i:s')], JSON_UNESCAPED_UNICODE);
        } elseif ($method === 'DELETE') {
            $adm = (string)($_SERVER['HTTP_X_ADMIN_PASSWORD'] ?? '');
            if ($adm === '' || !hash_equals(edit_password(), $adm)) {
                http_response_code(403);
                echo json_encode(['error' => 'Доступ только для администратора'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $stmt = $pdo->prepare("DELETE FROM excel_data");
            $stmt->execute();
            echo json_encode(['success' => true, 'message' => 'Все данные удалены'], JSON_UNESCAPED_UNICODE);
        } else {
            http_response_code(405);
            echo json_encode(['error' => 'Метод не поддерживается'], JSON_UNESCAPED_UNICODE);
        }
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Ошибка БД: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit; // Критически важно — дальше НЕ идём!
}

// === ЧАСТЬ 2: HTML (если это НЕ API) ===
// Только если не API — отдаём HTML
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Таблица с фильтрацией как в Excel</title>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 20px;
            position: relative;
        }

        /* Кнопка "Админ" в правом верхнем углу */
        #admin-btn {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1000;
            background-color: #007bff;
            color: white;
            border: none;
            padding: 10px 16px;
            border-radius: 6px;
            font-weight: bold;
            cursor: pointer;
            box-shadow: 0 2px 6px rgba(0,0,0,0.2);
        }



        #admin-btn:hover {
            background-color: #0056b3;
        }

        .admin-panel {
            background-color: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border: 1px solid #dee2e6;
        }

        .admin-panel h3 {
            margin-top: 0;
            color: #495057;
        }

        .action-btn {
            background-color: #28a745;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 4px;
            cursor: pointer;
            margin-right: 10px;
            font-size: 14px;
        }

        .action-btn:hover {
            background-color: #218838;
        }

        .delete-btn {
            background-color: #dc3545;
        }

        .delete-btn:hover {
            background-color: #c82333;
        }

        .filter-container {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
            min-width: 200px;
        }

        .filter-group label {
            font-weight: bold;
            margin-bottom: 5px;
            font-size: 14px;
        }

        .filter-group input {
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        th, td {
            border: 1px solid #ddd;
            padding: 12px;
            text-align: left;
        }

        th {
            background-color: #f2f2f2;
            position: sticky;
            top: 0;
            cursor: pointer;
        }

        th:hover {
            background-color: #e0e0e0;
        }

        tr:nth-child(even) {
            background-color: #f9f9f9;
        }

        tr:hover {
            background-color: #f5f5f5;
        }

        .sort-indicator {
            margin-left: 5px;
            font-size: 12px;
        }

        .no-results {
            text-align: center;
            padding: 20px;
            color: #666;
            font-style: italic;
        }

        .file-info {
            margin: 10px 0;
            color: #666;
        }

        .loading {
            opacity: 0.6;
            pointer-events: none;
        }

        .sync-status {
            margin-top: 10px;
            padding: 10px;
            border-radius: 4px;
            font-size: 14px;
        }

        .sync-success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .sync-error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .sync-info {
            background-color: #d1ecf1;
            color: #0c5460;
            border: 1px solid #bee5eb;
        }
    </style>
</head>
<body>
    <!-- Кнопка администратора в правом верхнем углу -->
    <button id="admin-btn" onclick="checkAdminAccess()">Админ</button>

    <h1>Таблица с фильтрацией как в Excel</h1>

    <!-- Панель администратора (изначально скрыта) -->
    <div class="admin-panel" id="admin-panel" style="display: none;">
        <h3>Административная панель</h3>
        <p>Загрузите новый файл Excel для обновления данных на сайте.</p>
        <button class="action-btn" onclick="document.getElementById('file-input').click()">Загрузить новый файл</button>
        <button class="action-btn delete-btn" onclick="clearServerData()">Очистить данные</button>
        <p id="admin-status" style="margin-top: 10px; color: #666;"></p>
        <div id="sync-status" class="sync-status" style="display: none;"></div>
        <input type="file" id="file-input" accept=".xlsx, .xls" style="display: none;">
    </div>

    <!-- Фильтры -->
    <div class="filter-container" id="filters-container" style="display: none;"></div>

    <!-- Таблица -->
    <table id="data-table" style="display: none;">
        <thead>
        <tr id="table-headers"></tr>
        </thead>
        <tbody id="table-body"></tbody>
    </table>

    <script>
        let excelData = [];
        let headers = [];
        let isAdmin = false;

        let fileInput, fileInfo, filtersContainer, dataTable, tableHeaders, tableBody, adminPanel, adminStatus, syncStatus;

        let sortColumn = -1;
        let sortDirection = 'asc';

        const API_CONFIG = {
            baseUrl: window.location.origin + window.location.pathname,
            endpoints: {
                getData: '?api=data',
                saveData: '?api=data',
                deleteData: '?api=data'
            }
        };

        let adminPassword = '';

        async function checkAdminAccess() {
            const password = prompt("Введите пароль администратора:");
            if (!password) return;
            try {
                const response = await fetch(API_CONFIG.baseUrl + '?api=admin_check', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ password: password })
                });
                const result = await response.json();
                if (result.ok) {
                    isAdmin = true;
                    adminPassword = password;
                    adminPanel.style.display = 'block';
                    adminStatus.textContent = "Вы вошли как администратор.";
                    adminStatus.style.color = "green";
                } else if (result.configured === false) {
                    alert("Пароль не настроен на сервере (EDIT_PASSWORD).");
                } else {
                    alert("Неверный пароль.");
                }
            } catch (e) {
                alert("Ошибка проверки пароля: " + e.message);
            }
        }

        async function loadServerData() {
            try {
                showSyncStatus('Загрузка данных...', 'info');
                const response = await fetch(API_CONFIG.baseUrl + API_CONFIG.endpoints.getData);
                if (!response.ok) throw new Error(`Ошибка HTTP: ${response.status}`);

                const contentType = response.headers.get('content-type');
                if (!contentType || !contentType.includes('application/json')) {
                    const text = await response.text();
                    console.error('Ответ не JSON:', text);
                    throw new Error('Сервер вернул HTML вместо JSON. Проверьте URL или PHP-логику.');
                }

                const serverData = await response.json();

                if (serverData && serverData.headers && serverData.data) {
                    headers = serverData.headers;
                    excelData = serverData.data;
                    displayTable();
                    const lastUpdated = new Date(serverData.timestamp).toLocaleString();
                    fileInfo.textContent = `Данные загружены: ${lastUpdated}`;
                    if (isAdmin) showSyncStatus(`Данные загружены: ${lastUpdated}`, 'success');
                } else {
                    handleNoData();
                }
            } catch (error) {
                console.error('Ошибка загрузки:', error);
                fileInfo.textContent = "Ошибка загрузки данных.";
                showSyncStatus(`Ошибка: ${error.message}`, 'error');
                handleNoData();
            }
        }

        async function saveDataToServer() {
            if (!isAdmin) return alert("Только администратор может сохранять данные.");

            try {
                showSyncStatus('Сохранение...', 'info');
                const dataToSave = { headers, data: excelData };
                const response = await fetch(API_CONFIG.baseUrl + API_CONFIG.endpoints.saveData, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-Admin-Password': adminPassword },
                    body: JSON.stringify(dataToSave)
                });
                if (!response.ok) throw new Error(`Ошибка: ${response.status}`);
                const result = await response.json();
                adminStatus.textContent = `Сохранено: ${new Date().toLocaleString()}`;
                adminStatus.style.color = "green";
                showSyncStatus("Данные сохранены", 'success');
            } catch (error) {
                console.error('Ошибка сохранения:', error);
                adminStatus.textContent = "Ошибка сохранения.";
                adminStatus.style.color = "red";
                showSyncStatus(`Ошибка: ${error.message}`, 'error');
            }
        }

        async function clearServerData() {
            if (!isAdmin) return alert("Только администратор может очищать данные.");
            if (!confirm("Вы уверены, что хотите удалить все данные из базы? Это действие нельзя отменить.")) return;

            try {
                showSyncStatus('Очистка данных...', 'info');
                const response = await fetch(API_CONFIG.baseUrl + API_CONFIG.endpoints.deleteData, {
                    method: 'DELETE',
                    headers: { 'X-Admin-Password': adminPassword }
                });

                if (!response.ok) {
                    const err = await response.json().catch(e => ({ error: 'Не удалось распарсить ответ' }));
                    throw new Error(err.error || 'Неизвестная ошибка');
                }

                const result = await response.json();
                headers = [];
                excelData = [];
                filtersContainer.style.display = 'none';
                dataTable.style.display = 'none';
                fileInfo.textContent = "Все данные успешно удалены из базы.";
                adminStatus.textContent = "Данные удалены.";
                adminStatus.style.color = "green";
                showSyncStatus("Данные успешно удалены", 'success');
            } catch (error) {
                console.error('Ошибка при удалении:', error);
                adminStatus.textContent = "Ошибка при удалении данных.";
                adminStatus.style.color = "red";
                showSyncStatus(`Ошибка: ${error.message}`, 'error');
            }
        }

        function handleNoData() {
            fileInfo.textContent = isAdmin ? "Нет данных. Загрузите Excel." : "Нет данных для отображения.";
            filtersContainer.style.display = isAdmin ? 'flex' : 'none';
            dataTable.style.display = 'none';
        }

        function showSyncStatus(message, type) {
            syncStatus.textContent = message;
            syncStatus.className = `sync-status sync-${type}`;
            syncStatus.style.display = 'block';
            setTimeout(() => syncStatus.style.display = 'none', 5000);
        }

        function handleFile(file) {
            const ext = file.name.split('.').pop().toLowerCase();
            if (!['xlsx', 'xls'].includes(ext)) return alert('Только Excel-файлы!');

            fileInfo.textContent = `Загружается: ${file.name}`;
            adminPanel.classList.add('loading');

            const reader = new FileReader();
            reader.onload = e => {
                try {
                    const data = new Uint8Array(e.target.result);
                    const workbook = XLSX.read(data, { type: 'array' });
                    const sheetName = workbook.SheetNames[0];
                    const worksheet = workbook.Sheets[sheetName];
                    const jsonData = XLSX.utils.sheet_to_json(worksheet, { header: 1 });

                    if (jsonData.length === 0) return alert('Файл пустой.');

                    headers = jsonData[0];
                    excelData = jsonData.slice(1);
                    displayTable();
                    saveDataToServer();
                } catch (err) {
                    alert('Ошибка чтения файла.');
                    console.error(err);
                } finally {
                    adminPanel.classList.remove('loading');
                }
            };
            reader.readAsArrayBuffer(file);
        }

        function displayTable() {
            filtersContainer.style.display = 'flex';
            dataTable.style.display = 'table';
            createFilters();
            createTableHeaders();
            loadTableData();
        }

        function createFilters() {
            filtersContainer.innerHTML = '';
            headers.forEach((header, i) => {
                const group = document.createElement('div');
                group.className = 'filter-group';
                const label = document.createElement('label');
                label.textContent = header;
                const input = document.createElement('input');
                input.type = 'text';
                input.id = `filter-column${i}`;
                input.placeholder = 'Поиск...';
                input.addEventListener('input', loadTableData);
                group.append(label, input);
                filtersContainer.appendChild(group);
            });
        }

        function createTableHeaders() {
            tableHeaders.innerHTML = '';
            headers.forEach((header, i) => {
                const th = document.createElement('th');
                th.setAttribute('data-column', i);
                th.innerHTML = `${header} <span class="sort-indicator"></span>`;
                th.addEventListener('click', () => sortTable(i));
                tableHeaders.appendChild(th);
            });
        }

        function loadTableData() {
            tableBody.innerHTML = '';
            const filtered = filterData();
            if (filtered.length === 0) {
                const row = document.createElement('tr');
                row.innerHTML = `<td colspan="${headers.length}" class="no-results">Нет данных</td>`;
                tableBody.appendChild(row);
                return;
            }
            const sorted = sortData(filtered);
            sorted.forEach(rowData => {
                const row = document.createElement('tr');
                rowData.forEach(cell => {
                    const cellEl = document.createElement('td');
                    cellEl.textContent = cell != null ? cell : '';
                    row.appendChild(cellEl);
                });
                tableBody.appendChild(row);
            });
        }

        function filterData() {
            const filters = Array.from(headers.keys()).map(i =>
                document.getElementById(`filter-column${i}`).value.toLowerCase()
            );
            return excelData.filter(row =>
                row.every((cell, i) => {
                    const cellVal = (cell != null ? cell.toString() : '').toLowerCase();
                    return filters[i] === '' || cellVal.includes(filters[i]);
                })
            );
        }

        function sortData(data) {
            if (sortColumn === -1) return data;
            return data.sort((a, b) => {
                const A = (a[sortColumn] || '').toString().toLowerCase();
                const B = (b[sortColumn] || '').toString().toLowerCase();
                return sortDirection === 'asc' ? (A > B ? 1 : -1) : (A < B ? 1 : -1);
            });
        }

        function sortTable(col) {
            if (sortColumn === col) sortDirection = sortDirection === 'asc' ? 'desc' : 'asc';
            else { sortColumn = col; sortDirection = 'asc'; }
            document.querySelectorAll('th .sort-indicator').forEach(i => i.textContent = '');
            const th = document.querySelector(`th[data-column="${col}"]`);
            th.querySelector('.sort-indicator').textContent = sortDirection === 'asc' ? '▲' : '▼';
            loadTableData();
        }

        document.addEventListener('DOMContentLoaded', () => {
            fileInput = document.getElementById('file-input');
            fileInfo = Object.assign(document.createElement('div'), { id: 'file-info', style: 'margin:10px 0; color:#666' });
            document.querySelector('h1').after(fileInfo);

            filtersContainer = document.getElementById('filters-container');
            dataTable = document.getElementById('data-table');
            tableHeaders = document.getElementById('table-headers');
            tableBody = document.getElementById('table-body');
            adminPanel = document.getElementById('admin-panel');
            adminStatus = document.getElementById('admin-status');
            syncStatus = document.getElementById('sync-status');

            // === Добавляем обработчик выбора файла ===
            fileInput.addEventListener('change', (e) => {
                if (e.target.files.length > 0) {
                    handleFile(e.target.files[0]);
                }
            });

            // Загружаем данные при старте
            loadServerData();
        });
    </script>
</body>
</html>