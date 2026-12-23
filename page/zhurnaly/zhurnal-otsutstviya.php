<?php

session_start();
require_once __DIR__ . '/../../auth.php';

// Константы подключения к базе данных
require_once __DIR__ . '/../../config.php';
// Включаем отображение ошибок PHP для диагностики
ini_set('display_errors', 0);
error_reporting(E_ALL);


// Получаем список сотрудников из LDAP c помощью кэша
function getCachedEmployees() {
    // Основной источник — общий кеш в корне (обновляется кроном ежедневно в 00:00).
    $cacheFile = __DIR__ . '/../../cache/employees.cache';
    // Резерв — старый локальный кеш, если общий недоступен.
    $localCache = __DIR__ . '/cache/employees.cache';
    foreach ([$cacheFile, $localCache] as $cachePath) {
        if (file_exists($cachePath)) {
            $employees = @unserialize((string)file_get_contents($cachePath));
            if (is_array($employees) && count($employees) > 0) {
                return $employees;
            }
        }
    }
    
    // Если кеш отсутствует или повреждён – возвращаем пустой массив
    error_log("LDAP cache file not found or invalid: $cacheFile");
    return [];
}

// Получаем список сотрудников из LDAP
$employeeList = [];
try {
    $employeeList = getCachedEmployees();
} catch (Exception $e) {
    $employeeList = []; 
}
// Соединяемся с базой данных
try {
        $pdo = db('sotrudniki');

    // Обработка добавления новой заявки
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        // Генерация даты и времени внесения
        $date_entry = date('Y-m-d H:i:s');

        // Вставка данных
        $stmt = $pdo->prepare("INSERT INTO records
            (date_entry, date_absence, departure_time, arrival_time, full_name, organization, address)
            VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $date_entry,
            $_POST['date_absence'],
            $_POST['departure_time'],
            $_POST['arrival_time'],
            $_POST['full_name'],
            $_POST['organization'],
            $_POST['address']
        ]);
        
        $_SESSION['success'] = 'Запись успешно добавлена';
        // Перенаправление
        header("Location: /page/zhurnaly/zhurnal-otsutstviya.php");
        exit();
    }

    // Параметры сортировки
    $sort_by = $_GET['sort_by'] ?? 'date_entry';
    $sort_dir = $_GET['sort_dir'] ?? 'desc';

    // Допустимые колонки для сортировки
    $allowed_columns = ['date_entry', 'date_absence', 'departure_time', 'arrival_time', 'full_name', 'organization', 'address'];

    if (!in_array($sort_by, $allowed_columns)) {
        $sort_by = 'date_entry';
    }

    if ($sort_dir !== 'asc' && $sort_dir !== 'desc') {
        $sort_dir = 'desc';
    }
    
        // Фильтры (v61): поиск по ФИО и период даты отсутствия
    $q = trim((string)($_GET['q'] ?? ''));
    $dateFrom = trim((string)($_GET['date_from'] ?? ''));
    $dateTo = trim((string)($_GET['date_to'] ?? ''));
    $where = [];
    $params = [];
    if ($q !== '') {
        $where[] = 'full_name LIKE :q';
        $params[':q'] = '%' . $q . '%';
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
        $where[] = 'date_absence >= :date_from';
        $params[':date_from'] = $dateFrom;
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
        $where[] = 'date_absence <= :date_to';
        $params[':date_to'] = $dateTo;
    }
    $whereSql = $where ? (' WHERE ' . implode(' AND ', $where)) : '';

    // Подсчёт общего количества записей с учётом фильтров (для пагинации)
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM records" . $whereSql);
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();
    
    $perPage = 100;
    $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
    $offset = ($page - 1) * $perPage;
    $totalPages = ceil($total / $perPage);
    
    // Функция для пагинации
    function getPaginationPages($currentPage, $totalPages, $neighbors = 2) {
        $pages = [];
        
        if ($totalPages <= ($neighbors * 2) + 5) {
            for ($i = 1; $i <= $totalPages; $i++) {
                $pages[] = $i;
            }
            return $pages;
        }
        
        // Слева от текущей страницы
        $pages[] = 1; 
        $leftStart = max(2, $currentPage - $neighbors);
        $leftEnd = min($currentPage - 1, $totalPages - 1);   
        if ($leftStart > 2) {
            $pages[] = '...';
        }
        for ($i = $leftStart; $i <= $leftEnd; $i++) {
            $pages[] = $i;
        }
        
        if ($currentPage > 1 && $currentPage < $totalPages) {
            $pages[] = $currentPage;
        }
        
        // Справа от текущей страницы
        $rightStart = max($currentPage + 1, 2);
        $rightEnd = min($currentPage + $neighbors, $totalPages - 1); 
        for ($i = $rightStart; $i <= $rightEnd; $i++) {
            $pages[] = $i;
        }
        if ($rightEnd < $totalPages - 1) {
            $pages[] = '...';}
        
        if ($totalPages > 1) {
            $pages[] = $totalPages;
        }
        
        return array_unique($pages);
    }
    
    $paginationPages = getPaginationPages($page, $totalPages, 2);
    // Запрос для получения данных с сортировкой    
    $sql = "SELECT * FROM records" . $whereSql . " ORDER BY $sort_by $sort_dir LIMIT :limit OFFSET :offset";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $pk => $pv) {
        $stmt->bindValue($pk, $pv);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $requests = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    exit('Ошибка подключения к базе данных: ' . $e->getMessage());
}

?>

<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Журнал отсутствия | База знаний</title>
    <?php include __DIR__ . '/../../head_end.php'; ?>
    <style>
        .abs-filters { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 0 0 16px;
                       padding: 10px 14px; background: #fff; border: 1px solid #e3e8f0; border-radius: 12px;
                       font-size: .85rem; }
        .abs-filters > .fas { color: #4a7dd4; }
        .abs-filters input[type="text"] { width: 220px; max-width: 45vw; padding: 7px 10px;
                       border: 1px solid #c9d4e0; border-radius: 8px; font-size: .85rem; }
        .abs-filters input[type="date"] { padding: 6px 8px; border: 1px solid #c9d4e0; border-radius: 8px; font-size: .85rem; }
        .abs-filters label { color: #5b6b7c; }
        .abs-filters-btn { margin-left: auto; padding: 8px 16px; border: 0; border-radius: 8px;
                       background: #2e6fd0; color: #fff; font-size: .85rem; cursor: pointer; white-space: nowrap; }
        .abs-filters-btn:hover { background: #255cb3; }
    </style>
</head>


<body>
  <?php include __DIR__ . '/../../header.php'; ?>

    <div class="noise"></div>
    <div class="glow-orb orb-1"></div>
    <div class="glow-orb orb-2"></div>


    <div class="sotrud-container">
        <div class="page-header">
          <h1><i class="fas fa-user-clock icon-accent"></i>Журнал отсутствия</h1>
<!--             <h1><i class="fas fa-user-clock" style= "margin-right:12px;"></i>Журнал отсутствия</h1> -->
            <p>Учёт отсутствия сотрудников на рабочем месте</p>
        </div>

        <!-- Кнопки управления -->
        <div class="btn-center">
            <a href="zhurnal-otsutstviya.php" class="action-btn reset"><i class="fas fa-undo"></i> Сбросить фильтры</a>
            <button class="action-btn" onclick="toggleForm()"><i class="fas fa-plus"></i> Создать заявку</button>
        </div>

        <!-- Фильтры журнала (v62: компактная строка) -->
        <form method="GET" class="abs-filters">
            <i class="fas fa-filter"></i>
            <input type="text" name="q" value="<?= htmlspecialchars($q, ENT_QUOTES, 'UTF-8') ?>" placeholder="ФИО содержит...">
            <label>с</label>
            <input type="date" name="date_from" value="<?= htmlspecialchars($dateFrom, ENT_QUOTES, 'UTF-8') ?>">
            <label>по</label>
            <input type="date" name="date_to" value="<?= htmlspecialchars($dateTo, ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit" class="abs-filters-btn"><i class="fas fa-search"></i> Найти</button>
        </form>

        <!-- Карточка создания заявки -->
        <div class="card-sotrud" id="request-card" style="display: none;">
         <h3 class="card-title"><i class="fas fa-pen icon-accent"></i> Новая запись</h3>
            
            <form id="request-form" method="POST">
<div class="form-row">
                    <div class="form-group">
						<label>ФИО:</label>
                                            
          <div class="form-group">
              <input type="text" 
                     name="full_name" 
                     value="<?= htmlspecialchars($currentUser['full_name'], ENT_QUOTES, 'UTF-8') ?>" 
                     readonly 
                     required>
          </div>                                

					</div>
                    <div class="form-group">
                        <label>Дата отсутствия:</label>
                        <input type="date" name="date_absence" required>
                    </div>
</div>
<div class="form-row">
                    <div class="form-group">
                        <label>Время отбытия:</label>
                        <input type="time" name="departure_time" required>
                    </div>
                    <div class="form-group">
                        <label>Время прибытия:</label>
                        <input type="time" name="arrival_time" required>
                    </div>
</div>                <div class="form-row">
                    <div class="form-group">
                        <label>Организация:</label>
                        <input type="text" name="organization" required>
                    </div>
                    <div class="form-group">
                        <label>Адрес:</label>
                        <textarea name="address" rows="3" required></textarea>
                    </div>
                </div>
                <button type="submit" class="action-btn"><i class="fas fa-save"></i> Добавить запись</button>
            </form>
        </div>

        <!-- Таблица -->
        <div class="card-sotrud">
            <div style="overflow-x: auto;">
                <table class="sotrud-table">
                    <thead>
                        <tr>
                            <th data-sort="date_entry">Дата и время внесения
                                <?= $sort_by === 'date_entry' ? ($sort_dir === 'asc' ? '↑' : '↓') : '' ?>
                            </th>
                            <th data-sort="date_absence">Дата отсутствия
                                <?= $sort_by === 'date_absence' ? ($sort_dir === 'asc' ? '↑' : '↓') : '' ?>
                            </th>
                            <th data-sort="departure_time">Время отбытия
                                <?= $sort_by === 'departure_time' ? ($sort_dir === 'asc' ? '↑' : '↓') : '' ?>
                            </th>
                            <th data-sort="arrival_time">Время прибытия
                                <?= $sort_by === 'arrival_time' ? ($sort_dir === 'asc' ? '↑' : '↓') : '' ?>
                            </th>
                            <th data-sort="full_name">ФИО
                                <?= $sort_by === 'full_name' ? ($sort_dir === 'asc' ? '↑' : '↓') : '' ?>
                            </th>
                            <th data-sort="organization">Организация
                                <?= $sort_by === 'organization' ? ($sort_dir === 'asc' ? '↑' : '↓') : '' ?>
                            </th>
                            <th data-sort="address">Адрес
                                <?= $sort_by === 'address' ? ($sort_dir === 'asc' ? '↑' : '↓') : '' ?>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($requests) === 0): ?>
                            <tr class="empty-row">
                                <td colspan="7">Нет данных для отображения</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($requests as $request): ?>
                                <tr>
                                    <td>
                                            <?php
                                            $date_entry = new DateTime($request['date_entry']);
                                            echo htmlspecialchars($date_entry->format('d.m.Y H:i:s'), ENT_QUOTES, 'UTF-8');
                                            ?>
                                    </td>
                                    <td>
                                        <?= htmlspecialchars($request['date_absence'], ENT_QUOTES, 'UTF-8') ?>
                                    </td>
                                    <td>
                                        <?= htmlspecialchars($request['departure_time'], ENT_QUOTES, 'UTF-8') ?>
                                    </td>
                                    <td>
                                        <?= htmlspecialchars($request['arrival_time'], ENT_QUOTES, 'UTF-8') ?>
                                    </td>
                                    <td>
                                            <?= htmlspecialchars($request['full_name'], ENT_QUOTES, 'UTF-8') ?>
                                            </td>
                                            <td>
                                                <?= htmlspecialchars($request['organization'], ENT_QUOTES, 'UTF-8') ?>
                                            </td>
                                            <td>
                                                <?= htmlspecialchars($request['address'], ENT_QUOTES, 'UTF-8') ?>
                                            </td>
                                        </tr>
                                <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
                <?php if ($totalPages > 1): ?>
                    <div class="pagination">
                    <!-- назад -->
                    <?php if ($page > 1): ?>
                        <?php
                            $query = array_merge($_GET, ['page' => $page - 1]);
                            $query = array_filter($query, function($v) { return $v !== '' && $v !== null; });
                            $url = '?' . http_build_query($query);
                        ?>
                        <a href="<?= $url ?>" class="pagination-link nav">&laquo;</a>
                    <?php endif; ?>
                
                    <?php foreach ($paginationPages as $p): ?>
                        <?php if ($p === '...'): ?>
                            <span class="pagination-dots">…</span>
                        <?php else: ?>
                            <?php
                                $active = ($p == $page) ? 'active' : '';
                                $query = array_merge($_GET, ['page' => $p]);
                                $query = array_filter($query, function($v) { return $v !== '' && $v !== null; });
                                $url = '?' . http_build_query($query);
                            ?>
                            <a href="<?= $url ?>" class="pagination-link <?= $active ?>">
                                <?= $p ?>
                            </a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                        
                    <!-- вперед -->
                    <?php if ($page < $totalPages): ?>
                        <?php
                            $query = array_merge($_GET, ['page' => $page + 1]);
                            $query = array_filter($query, function($v) { return $v !== '' && $v !== null; });
                            $url = '?' . http_build_query($query);
                        ?>
                        <a href="<?= $url ?>" class="pagination-link nav">&raquo;</a>
                    <?php endif; ?>
                    
                        
            </div>
            <?php endif; ?>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/../../footer.php'; ?>
    
    <?php if (isset($_SESSION['success'])): ?>
          <div id="notification" class="notification">
              <i class="fas fa-check-circle"></i>
              <?= htmlspecialchars($_SESSION['success'], ENT_QUOTES, 'UTF-8') ?>
          </div>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>

    <script>
        function toggleForm() {
            const card = document.getElementById('request-card');
            card.style.display = card.style.display === 'none' ? 'block' : 'none';
        }

        function sortTable(column) {
            const url = new URL(window.location.href);
            let currentSort = url.searchParams.get('sort_by') || '';
            let currentDir = url.searchParams.get('sort_dir') || 'asc';

            if (currentSort === column) {
                currentDir = currentDir === 'asc' ? 'desc' : 'asc';
            } else {
                currentDir = 'asc';
            }

            url.searchParams.set('sort_by', column);
            url.searchParams.set('sort_dir', currentDir);

            window.location.href = url.toString();
        }

        // Сортировка по клику на заголовок (v61: без inline onclick)
        document.querySelectorAll('th[data-sort]').forEach(function (th) {
            th.addEventListener('click', function () { sortTable(th.dataset.sort); });
        });
        
        document.addEventListener('DOMContentLoaded', function() {
        const notification = document.getElementById('notification');
        if (notification) {
            setTimeout(function() {
                notification.style.opacity = '0';
                notification.style.transition = 'opacity 0.5s ease';
                setTimeout(function() {
                    notification.style.display = 'none';
                }, 500);
            }, 5000); 
        }
});
        
    </script>

</body>

</html>
