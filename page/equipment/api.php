<?php
/**
 * JSON API раздела «Выдача оборудования» — патч v46.
 * Только POST + JSON + заголовок X-Equipment-Request: 1 + CSRF-токен.
 * Схема — как в page/kadry/otpuska/vacation_api.php.
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function eq_res(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
    || strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0
    || ($_SERVER['HTTP_X_EQUIPMENT_REQUEST'] ?? '') !== '1') {
    eq_res(405, ['ok' => false, 'message' => 'Недопустимый запрос.']);
}

require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../lib/equipment.php';

secure_session_start();

$payload = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($payload)) {
    eq_res(400, ['ok' => false, 'message' => 'Некорректные данные.']);
}

$action = (string)($payload['action'] ?? '');
if ($action === '') {
    eq_res(400, ['ok' => false, 'message' => 'Не указано действие.']);
}

if (!csrf_valid($payload['csrf'] ?? null)) {
    eq_res(403, ['ok' => false, 'message' => 'Недействительный CSRF-токен. Обновите страницу.']);
}

$isAdmin = equipment_admin();
$currentLogin = mb_strtolower(trim((string)($currentUser['login'] ?? '')), 'UTF-8');
if ($currentLogin === '') {
    eq_res(401, ['ok' => false, 'message' => 'Пользователь не определён.']);
}

try {
    $pdo = equipment_pdo();
} catch (Throwable $e) {
    eq_res(500, ['ok' => false, 'message' => $e->getMessage()]);
}

/* ---------- helpers ---------- */

function eq_i(array $p, string $key): int
{
    return (int)($p[$key] ?? 0);
}

function eq_s(array $p, string $key): string
{
    return trim((string)($p[$key] ?? ''));
}

/** Красивое имя единицы: «Мышь Logitech B100, № 3907». */
function eq_item_label(?array $item): string
{
    if (!$item) {
        return '';
    }
    $s = $item['category'];
    if (!empty($item['model'])) {
        $s .= ' ' . $item['model'];
    }
    if (!empty($item['inventory_no'])) {
        $s .= ', № ' . $item['inventory_no'];
    }
    return $s;
}

/* ================= state ================= */

if ($action === 'state') {
    $out = ['ok' => true, 'is_admin' => $isAdmin, 'csrf' => csrf_token()];

    /* Мой кабинет */
    $sessionEmail = (string)($currentUser['email'] ?? '');
    $st = $pdo->prepare(
        "SELECT ei.id, ei.status, ei.issued_date, ei.confirmed_at, ei.rejected_at, ei.returned_at,
                ei.reject_reason, ei.issued_by_fio, ei.employee_login,
                i.id AS item_id, i.category, i.model, i.inventory_no
         FROM equipment_issues ei
         JOIN equipment_items i ON i.id = ei.item_id
         WHERE ei.status IN ('pending','confirmed')
         ORDER BY ei.id DESC"
    );
    $st->execute();
    $mine = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if (eq_issue_is_mine($r, $currentLogin, $sessionEmail)) {
            $mine[] = $r;
        }
    }

    $pending = [];
    $confirmed = [];
    foreach ($mine as $r) {
        $r['item_label'] = eq_item_label(['category' => $r['category'], 'model' => $r['model'], 'inventory_no' => $r['inventory_no']]);
        if ($r['status'] === 'pending') {
            $pending[] = $r;
        } else {
            $confirmed[] = $r;
        }
    }
    $out['pending'] = $pending;
    $out['confirmed'] = $confirmed;
    $out['pending_count'] = count($pending);

    $st = $pdo->prepare(
        "SELECT ei.id, ei.status, ei.issued_date, ei.confirmed_at, ei.rejected_at, ei.returned_at,
                ei.reject_reason,
                i.category, i.model, i.inventory_no
         FROM equipment_issues ei
         JOIN equipment_items i ON i.id = ei.item_id
         WHERE ei.status IN ('rejected','returned')
         ORDER BY COALESCE(ei.returned_at, ei.rejected_at) DESC, ei.id DESC
         LIMIT 200"
    );
    $st->execute();
    $hist = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if (eq_issue_is_mine($r, $currentLogin, $sessionEmail)) {
            $hist[] = $r;
        }
    }
    $out['history'] = array_slice($hist, 0, 50);

    if ($isAdmin) {
        /* Сводка по категориям — одним запросом */
        $out['categories'] = $pdo->query(
            "SELECT i.category,
                    COUNT(*) AS total,
                    COALESCE(SUM(CASE WHEN ei.id IS NOT NULL THEN 1 ELSE 0 END), 0) AS issued
             FROM equipment_items i
             LEFT JOIN equipment_issues ei
               ON ei.item_id = i.id AND ei.status IN ('pending','confirmed')
             WHERE i.deleted_at IS NULL
             GROUP BY i.category
             ORDER BY total DESC, i.category"
        )->fetchAll(PDO::FETCH_ASSOC);

        /* Список категорий с моделями (для формы выдачи) */
        $st = $pdo->query(
            "SELECT DISTINCT category FROM equipment_items WHERE deleted_at IS NULL ORDER BY category"
        );
        $cats = [];
        $stModels = $pdo->prepare(
            "SELECT DISTINCT COALESCE(model, '') AS model FROM equipment_items
             WHERE deleted_at IS NULL AND category = ? ORDER BY model"
        );
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $c) {
            $stModels->execute([$c]);
            $cats[] = ['name' => $c, 'models' => $stModels->fetchAll(PDO::FETCH_COLUMN)];
        }
        $out['catalog_categories'] = $cats;

        /* Справочник (первая страница) */
        $st = $pdo->query("SELECT COUNT(*) FROM equipment_items WHERE deleted_at IS NULL");
        $catTotal = (int)$st->fetchColumn();
        $st = $pdo->query(
            "SELECT i.id, i.category, i.model, i.inventory_no, i.created_at, i.updated_at,
                    ei.status AS issue_status, ei.employee_fio AS holder
             FROM equipment_items i
             LEFT JOIN equipment_issues ei
               ON ei.item_id = i.id AND ei.status IN ('pending','confirmed')
             WHERE i.deleted_at IS NULL
             ORDER BY i.category, i.model, i.inventory_no, i.id
             LIMIT 10"
        );
        $out['catalog'] = ['rows' => $st->fetchAll(PDO::FETCH_ASSOC), 'has_more' => $catTotal > 10];

        /* Журнал (первая страница) */
        $st = $pdo->query(
            "SELECT ei.id, ei.status, ei.issued_date, ei.issued_at, ei.confirmed_at, ei.rejected_at, ei.returned_at,
                    ei.reject_reason, ei.employee_fio, ei.employee_login, ei.issued_by_fio,
                    i.category, i.model, i.inventory_no
             FROM equipment_issues ei
             JOIN equipment_items i ON i.id = ei.item_id
             ORDER BY ei.id DESC
             LIMIT 10"
        );
        $out['journal'] = ['rows' => $st->fetchAll(PDO::FETCH_ASSOC), 'has_more' => false];
        $st = $pdo->query("SELECT COUNT(*) FROM equipment_issues");
        $total = (int)$st->fetchColumn();
        if ($total > 10) {
            $out['journal']['has_more'] = true;
        }

        $out['pending_total'] = (int)$pdo->query(
            "SELECT COUNT(*) FROM equipment_issues WHERE status = 'pending'"
        )->fetchColumn();

        /* Сотрудники справочника для формы выдачи */
        $emps = equipment_employees();
        usort($emps, function ($a, $b) {
            return strcmp($a['full_name'], $b['full_name']);
        });
        $out['employees'] = $emps;

        $out['me'] = [
        'login' => $currentLogin,
        'fio' => (string)($currentUser['full_name'] ?? ''),
        'email' => $sessionEmail,
        'directory_rows' => count(equipment_directory_mail_index()),
    ];
    $out['active_total'] = (int)$pdo->query(
        "SELECT COUNT(*) FROM equipment_issues WHERE status IN ('pending','confirmed')"
    )->fetchColumn();
    }

    eq_res(200, $out);
}

/* ================= journal (страница) ================= */

if ($action === 'journal') {
    if (!$isAdmin) {
        eq_res(403, ['ok' => false, 'message' => 'Раздел доступен только администраторам.']);
    }
    $offset = max(0, eq_i($payload, 'offset'));
    $status = eq_s($payload, 'status');
    $where = '';
    $params = [];
    if (in_array($status, ['pending', 'confirmed', 'rejected', 'returned'], true)) {
        $where = ' WHERE ei.status = ?';
        $params[] = $status;
    }
    $st = $pdo->prepare(
        "SELECT ei.id, ei.status, ei.issued_date, ei.issued_at, ei.confirmed_at, ei.rejected_at, ei.returned_at,
                ei.reject_reason, ei.employee_fio, ei.employee_login, ei.issued_by_fio,
                i.category, i.model, i.inventory_no
         FROM equipment_issues ei
         JOIN equipment_items i ON i.id = ei.item_id" . $where .
        " ORDER BY ei.id DESC LIMIT 10 OFFSET " . (int)$offset
    );
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    eq_res(200, ['ok' => true, 'rows' => $rows, 'has_more' => count($rows) === 10]);
}

/* ================= catalog (страница) ================= */

if ($action === 'catalog') {
    if (!$isAdmin) {
        eq_res(403, ['ok' => false, 'message' => 'Раздел доступен только администраторам.']);
    }
    $offset = max(0, eq_i($payload, 'offset'));
    $q = eq_s($payload, 'q');
    $status = eq_s($payload, 'status');

    $where = ['i.deleted_at IS NULL'];
    $params = [];
    if ($q !== '') {
        $where[] = "(i.category LIKE ? OR i.model LIKE ? OR i.inventory_no LIKE ?)";
        $like = '%' . $q . '%';
        $params = [$like, $like, $like];
    }
    $join = '';
    if ($status === 'in_stock') {
        $where[] = 'ei.id IS NULL';
    } elseif ($status === 'pending') {
        $where[] = "ei.status = 'pending'";
    } elseif ($status === 'issued') {
        $where[] = 'ei.id IS NOT NULL';
    }

    $sql = "FROM equipment_items i
            LEFT JOIN equipment_issues ei
              ON ei.item_id = i.id AND ei.status IN ('pending','confirmed')
            WHERE " . implode(' AND ', $where);

    $st = $pdo->prepare("SELECT COUNT(*) " . $sql);
    $st->execute($params);
    $total = (int)$st->fetchColumn();

    $st = $pdo->prepare(
        "SELECT i.id, i.category, i.model, i.inventory_no, i.created_at, i.updated_at,
                ei.id AS issue_id, ei.status AS issue_status, ei.employee_fio AS holder "
        . $sql . " ORDER BY i.category, i.model, i.inventory_no, i.id LIMIT 10 OFFSET " . (int)$offset
    );
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    eq_res(200, ['ok' => true, 'rows' => $rows, 'total' => $total, 'has_more' => ($offset + count($rows)) < $total]);
}

/* ================= units (свободные единицы для формы) ================= */

if ($action === 'units') {
    if (!$isAdmin) {
        eq_res(403, ['ok' => false, 'message' => 'Раздел доступен только администраторам.']);
    }
    $category = eq_s($payload, 'category');
    $model = eq_s($payload, 'model');
    if ($category === '') {
        eq_res(200, ['ok' => true, 'units' => []]);
    }
    $where = "i.deleted_at IS NULL AND i.category = ?";
    $params = [$category];
    if ($model !== '') {
        $where .= " AND COALESCE(i.model, '') = ?";
        $params[] = $model;
    } else {
        $where .= " AND (i.model IS NULL OR i.model = '')";
    }
    $st = $pdo->prepare(
        "SELECT i.id, i.inventory_no, i.model
         FROM equipment_items i
         WHERE $where AND NOT EXISTS (
               SELECT 1 FROM equipment_issues ei
               WHERE ei.item_id = i.id AND ei.status IN ('pending','confirmed'))
         ORDER BY (i.inventory_no IS NULL), i.inventory_no, i.id"
    );
    $st->execute($params);
    eq_res(200, ['ok' => true, 'units' => $st->fetchAll(PDO::FETCH_ASSOC)]);
}

/* ================= issue ================= */

if ($action === 'issue') {
    if (!$isAdmin) {
        eq_res(403, ['ok' => false, 'message' => 'Раздел доступен только администраторам.']);
    }
    $category = eq_s($payload, 'category');
    $model = eq_s($payload, 'model');
    $itemId = eq_i($payload, 'item_id');
    $empLoginRaw = eq_s($payload, 'employee_login');
    $empLogin = eq_norm_login($empLoginRaw);
    $date = equipment_valid_date(eq_s($payload, 'issued_date'));
    $issuedDate = $date ?: equipment_today();

    if ($category === '') {
        eq_res(400, ['ok' => false, 'message' => 'Укажите тип оборудования.']);
    }
    if ($empLogin === '') {
        eq_res(400, ['ok' => false, 'message' => 'Выберите сотрудника.']);
    }

    /* Сотрудник из справочника: точное совпадение, затем нормализованное */
    $emp = equipment_employee_by_login($empLoginRaw);
    if (!$emp && $empLogin !== $empLoginRaw) {
        $emp = equipment_employee_by_login($empLogin);
    }
    if (!$emp) {
        eq_res(400, ['ok' => false, 'message' => 'Сотрудник не найден в справочнике (возможно, неактивен).']);
    }

    $myFio = trim((string)($currentUser['full_name'] ?? $currentLogin));

    $pdo->beginTransaction();
    try {
        if ($itemId > 0) {
            /* Выдача конкретной единицы: проверка, что она всё ещё свободна */
            $st = $pdo->prepare(
                "SELECT i.*, (SELECT id FROM equipment_issues ei
                              WHERE ei.item_id = i.id AND ei.status IN ('pending','confirmed')
                              LIMIT 1) AS active_issue
                 FROM equipment_items i
                 WHERE i.id = ? AND i.deleted_at IS NULL FOR UPDATE"
            );
            $st->execute([$itemId]);
            $item = $st->fetch(PDO::FETCH_ASSOC);
            if (!$item) {
                throw new RuntimeException('Единица не найдена или удалена.');
            }
            if ((int)$item['active_issue'] > 0) {
                throw new RuntimeException('Эта единица уже выдана (двойная выдача запрещена).');
            }
            $iid = (int)$item['id'];
        } else {
            /* Единицы с номером нет — создаём новую без номера (решение Максима, В1) */
            $st = $pdo->prepare(
                'INSERT INTO equipment_items (category, model, inventory_no, created_by)
                 VALUES (?, ?, NULL, ?)'
            );
            $st->execute([$category, $model !== '' ? $model : null, $currentLogin]);
            $iid = (int)$pdo->lastInsertId();
            $item = ['category' => $category, 'model' => $model !== '' ? $model : null, 'inventory_no' => null];
        }

        $st = $pdo->prepare(
            "INSERT INTO equipment_issues
                (item_id, employee_login, employee_fio, issued_by, issued_by_fio, issued_date, status)
             VALUES (?, ?, ?, ?, ?, ?, 'pending')"
        );
        $st->execute([$iid, $empLogin, $emp['full_name'], $currentLogin, $myFio, $issuedDate]);
        $issueId = (int)$pdo->lastInsertId();
        $pdo->commit();
    } catch (RuntimeException $e) {
        $pdo->rollBack();
        eq_res(400, ['ok' => false, 'message' => $e->getMessage()]);
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('equipment issue: ' . $e->getMessage());
        eq_res(500, ['ok' => false, 'message' => 'Не удалось записать выдачу.']);
    }

    /* Письмо (вне транзакции; SMTP не ответит — выдача всё равно записана) */
    $issue = [
        'employee_email' => (string)$emp['email'],
        'employee_fio'   => $emp['full_name'],
        'issued_date'    => $issuedDate,
    ];
    $label = eq_item_label($item);
    $ok = false;
    if ($issue['employee_email'] !== '') {
        $ok = equipment_mail_issue(portal_smtp_config(), $issue, $label, $myFio);
    }
    equipment_log_notify($pdo, $issueId, 'issue', $currentLogin, $ok);

    eq_res(200, ['ok' => true, 'message' => 'Выдача записана. Письмо сотруднику ' . ($ok ? 'отправлено.' : 'не отправлено (нет адреса или SMTP недоступен) — история в журнале писем.')]);
}

/* ================= confirm / reject (только владелец) ================= */

if ($action === 'confirm' || $action === 'reject') {
    $issueId = eq_i($payload, 'issue_id');
    $st = $pdo->prepare(
        "SELECT ei.*, i.category, i.model
         FROM equipment_issues ei JOIN equipment_items i ON i.id = ei.item_id
         WHERE ei.id = ? FOR UPDATE"
    );
    $pdo->beginTransaction();
    try {
        $st->execute([$issueId]);
        $issue = $st->fetch(PDO::FETCH_ASSOC);
        if (!$issue) {
            throw new RuntimeException('Запись не найдена.');
        }
        if (!eq_issue_is_mine($issue, $currentLogin, (string)($currentUser['email'] ?? ''))) {
            throw new RuntimeException('Подтвердить может только сам сотрудник.');
        }
        if ($issue['status'] !== 'pending') {
            throw new RuntimeException('Запись уже обработана.');
        }
        if ($action === 'confirm') {
            $pdo->prepare("UPDATE equipment_issues SET status='confirmed', confirmed_at=NOW() WHERE id=?")
                ->execute([$issueId]);
        } else {
            $reason = mb_substr(eq_s($payload, 'reject_reason'), 0, 500, 'UTF-8');
            $pdo->prepare("UPDATE equipment_issues SET status='rejected', rejected_at=NOW(), reject_reason=? WHERE id=?")
                ->execute([$reason !== '' ? $reason : null, $issueId]);
            /* Единица автоматически возвращается на склад — отдельного действия не нужно. */
        }
        $pdo->commit();
    } catch (RuntimeException $e) {
        $pdo->rollBack();
        eq_res(400, ['ok' => false, 'message' => $e->getMessage()]);
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('equipment confirm/reject: ' . $e->getMessage());
        eq_res(500, ['ok' => false, 'message' => 'Не удалось обновить запись.']);
    }
    eq_res(200, ['ok' => true, 'message' => $action === 'confirm'
        ? 'Получение подтверждено. Спасибо!'
        : 'Запись отклонена, единица возвращена на склад.']);
}

/* ================= return (админ) ================= */

if ($action === 'return') {
    if (!$isAdmin) {
        eq_res(403, ['ok' => false, 'message' => 'Раздел доступен только администраторам.']);
    }
    $issueId = eq_i($payload, 'issue_id');
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare(
            "SELECT ei.*, i.category, i.model, i.inventory_no
             FROM equipment_issues ei JOIN equipment_items i ON i.id = ei.item_id
             WHERE ei.id = ? FOR UPDATE"
        );
        $st->execute([$issueId]);
        $issue = $st->fetch(PDO::FETCH_ASSOC);
        if (!$issue) {
            throw new RuntimeException('Запись не найдена.');
        }
        if (!in_array($issue['status'], ['pending', 'confirmed'], true)) {
            throw new RuntimeException('Эту запись уже нельзя вернуть.');
        }
        $myFio = trim((string)($currentUser['full_name'] ?? $currentLogin));
        $pdo->prepare(
            "UPDATE equipment_issues SET status='returned', returned_at=NOW(), returned_by=?, returned_by_fio=? WHERE id=?"
        )->execute([$currentLogin, $myFio, $issueId]);
        $pdo->commit();
    } catch (RuntimeException $e) {
        $pdo->rollBack();
        eq_res(400, ['ok' => false, 'message' => $e->getMessage()]);
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('equipment return: ' . $e->getMessage());
        eq_res(500, ['ok' => false, 'message' => 'Не удалось оформить возврат.']);
    }

    /* Письмо «не числится» */
    $emp = equipment_employee_by_login((string)$issue['employee_login']);
    $email = $emp ? (string)$emp['email'] : '';
    $label = eq_item_label($issue);
    $ok = false;
    if ($email !== '') {
        $ok = equipment_mail_return(portal_smtp_config(), ['employee_email' => $email, 'employee_fio' => $issue['employee_fio']], $label);
    }
    equipment_log_notify($pdo, $issueId, 'return', $currentLogin, $ok);

    eq_res(200, ['ok' => true, 'message' => 'Возврат оформлен. ' . ($ok ? 'Письмо сотруднику отправлено.' : ($email === '' ? 'Письмо не отправлено: у сотрудника нет адреса в справочнике.' : 'Письмо отправить не удалось (см. лог).'))]);
}

/* ================= remind (админ) ================= */

if ($action === 'remind') {
    if (!$isAdmin) {
        eq_res(403, ['ok' => false, 'message' => 'Раздел доступен только администраторам.']);
    }
    $issueId = eq_i($payload, 'issue_id');
    $st = $pdo->prepare(
        "SELECT ei.*, i.category, i.model, i.inventory_no
         FROM equipment_issues ei JOIN equipment_items i ON i.id = ei.item_id
         WHERE ei.id = ? AND ei.status = 'pending'"
    );
    $st->execute([$issueId]);
    $issue = $st->fetch(PDO::FETCH_ASSOC);
    if (!$issue) {
        eq_res(400, ['ok' => false, 'message' => 'Запись не найдена или уже обработана.']);
    }
    $emp = equipment_employee_by_login((string)$issue['employee_login']);
    $email = $emp ? (string)$emp['email'] : '';
    if ($email === '') {
        eq_res(400, ['ok' => false, 'message' => 'У сотрудника нет e-mail в справочнике.']);
    }
    $label = eq_item_label($issue);
    $ok = equipment_mail_remind(portal_smtp_config(), ['employee_email' => $email, 'employee_fio' => $issue['employee_fio']], $label);
    equipment_log_notify($pdo, $issueId, 'remind', $currentLogin, $ok);

    eq_res(200, ['ok' => true, 'message' => $ok ? 'Напоминание отправлено.' : 'SMTP не принял письмо — повторите позже (см. лог).']);
}

/* ================= справочник: create / edit / delete ================= */

/* ================= set_inventory (сотрудник указывает инв. № своему оборудованию) ================= */

if ($action === 'set_inventory') {
    $itemId = eq_i($payload, 'item_id');
    $inv = trim(eq_s($payload, 'inventory_no'));
    if ($inv === '') {
        eq_res(400, ['ok' => false, 'message' => 'Укажите инвентарный №.']);
    }
    if (mb_strlen($inv, 'UTF-8') > 100) {
        eq_res(400, ['ok' => false, 'message' => 'Слишком длинный инвентарный №.']);
    }
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare(
            "SELECT i.*, (SELECT ei.id FROM equipment_issues ei
                          WHERE ei.item_id = i.id AND ei.status IN ('pending','confirmed')
                          LIMIT 1) AS active_issue_id
             FROM equipment_items i WHERE i.id = ? AND i.deleted_at IS NULL FOR UPDATE"
        );
        $st->execute([$itemId]);
        $item = $st->fetch(PDO::FETCH_ASSOC);
        if (!$item) {
            throw new RuntimeException('Единица не найдена.');
        }
        if (empty($item['active_issue_id'])) {
            throw new RuntimeException('Это оборудование не числится за вами.');
        }
        $stOwner = $pdo->prepare('SELECT employee_login FROM equipment_issues WHERE id = ?');
        $stOwner->execute([(int)$item['active_issue_id']]);
        if (!eq_issue_is_mine(['employee_login' => (string)$stOwner->fetchColumn()], $currentLogin, (string)($currentUser['email'] ?? ''))) {
            throw new RuntimeException('Это оборудование не числится за вами.');
        }
        if (!empty($item['inventory_no'])) {
            throw new RuntimeException('У единицы уже указан инвентарный № — если он неверный, обратитесь к администратору.');
        }
        $st2 = $pdo->prepare(
            'SELECT id FROM equipment_items WHERE deleted_at IS NULL AND inventory_no = ? AND id <> ? LIMIT 1'
        );
        $st2->execute([$inv, $itemId]);
        if ($st2->fetchColumn()) {
            throw new RuntimeException('Единица с таким инвентарным № уже есть в справочнике.');
        }
        $pdo->prepare(
            'UPDATE equipment_items SET inventory_no = ?, updated_by = ?, updated_at = NOW() WHERE id = ?'
        )->execute([$inv, $currentLogin, $itemId]);
        $pdo->prepare(
            "INSERT INTO equipment_edit_log (item_id, changed_by, action, old_values, new_values)
             VALUES (?, ?, 'inventory_by_employee', ?, ?)"
        )->execute([
            $itemId, $currentLogin,
            json_encode(['inventory_no' => $item['inventory_no']], JSON_UNESCAPED_UNICODE),
            json_encode(['inventory_no' => $inv], JSON_UNESCAPED_UNICODE),
        ]);
        $pdo->commit();
    } catch (RuntimeException $e) {
        $pdo->rollBack();
        eq_res(400, ['ok' => false, 'message' => $e->getMessage()]);
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('equipment set_inventory: ' . $e->getMessage());
        eq_res(500, ['ok' => false, 'message' => 'Не удалось сохранить инвентарный №.']);
    }
    eq_res(200, ['ok' => true, 'message' => 'Инвентарный № сохранён.']);
}

if ($action === 'item_create') {
    if (!$isAdmin) {
        eq_res(403, ['ok' => false, 'message' => 'Раздел доступен только администраторам.']);
    }
    $category = eq_s($payload, 'category');
    $model = eq_s($payload, 'model');
    $inv = eq_s($payload, 'inventory_no');
    $qty = eq_i($payload, 'qty');
    if ($qty < 1) { $qty = 1; }
    if ($qty > 100) { $qty = 100; }
    if ($category === '') {
        eq_res(400, ['ok' => false, 'message' => 'Укажите тип оборудования.']);
    }
    if ($qty > 1 && $inv !== '') {
        eq_res(400, ['ok' => false, 'message' => 'При количестве больше 1 инвентарный № не указывается — единицы добавятся без номера, номера можно проставить позже.']);
    }
    if ($inv !== '') {
        $st = $pdo->prepare(
            "SELECT id FROM equipment_items WHERE deleted_at IS NULL AND inventory_no = ? LIMIT 1"
        );
        $st->execute([$inv]);
        if ($st->fetchColumn()) {
            eq_res(400, ['ok' => false, 'message' => 'Единица с таким инвентарным № уже есть в справочнике.']);
        }
    }
    $st = $pdo->prepare(
        'INSERT INTO equipment_items (category, model, inventory_no, created_by) VALUES (?, ?, ?, ?)'
    );
    $stLog = $pdo->prepare(
        "INSERT INTO equipment_edit_log (item_id, changed_by, action, new_values)
         VALUES (?, ?, 'create', ?)"
    );
    $pdo->beginTransaction();
    try {
        for ($n = 0; $n < $qty; $n++) {
            $st->execute([$category, $model !== '' ? $model : null, $inv !== '' ? $inv : null, $currentLogin]);
            $newId = (int)$pdo->lastInsertId();
            $stLog->execute([$newId, $currentLogin, json_encode(
                ['category' => $category, 'model' => $model, 'inventory_no' => $inv, 'qty' => $qty],
                JSON_UNESCAPED_UNICODE
            )]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('equipment item_create: ' . $e->getMessage());
        eq_res(500, ['ok' => false, 'message' => 'Не удалось добавить единицы.']);
    }

    $msg = ($qty === 1) ? 'Единица добавлена в справочник.' : 'Добавлено единиц в справочник: ' . $qty . '.';
    eq_res(200, ['ok' => true, 'message' => $msg]);
}

if ($action === 'item_edit') {
    if (!$isAdmin) {
        eq_res(403, ['ok' => false, 'message' => 'Раздел доступен только администраторам.']);
    }
    $itemId = eq_i($payload, 'item_id');
    $category = eq_s($payload, 'category');
    $model = eq_s($payload, 'model');
    $inv = eq_s($payload, 'inventory_no');

    $st = $pdo->prepare(
        "SELECT i.*, (SELECT ei.status FROM equipment_issues ei
                      WHERE ei.item_id = i.id AND ei.status IN ('pending','confirmed')
                      LIMIT 1) AS issue_status
         FROM equipment_items i WHERE i.id = ? AND i.deleted_at IS NULL FOR UPDATE"
    );
    $pdo->beginTransaction();
    try {
        $st->execute([$itemId]);
        $item = $st->fetch(PDO::FETCH_ASSOC);
        if (!$item) {
            throw new RuntimeException('Единица не найдена.');
        }
        $issued = !empty($item['issue_status']);
        if ($category === '') {
            throw new RuntimeException('Укажите тип оборудования.');
        }
        if ($issued && $category !== (string)$item['category']) {
            throw new RuntimeException('У выданной единицы нельзя менять тип (сначала верните её на склад).');
        }
        if ($inv !== '') {
            $st2 = $pdo->prepare(
                "SELECT id FROM equipment_items WHERE deleted_at IS NULL AND inventory_no = ? AND id <> ? LIMIT 1"
            );
            $st2->execute([$inv, $itemId]);
            if ($st2->fetchColumn()) {
                throw new RuntimeException('Единица с таким инвентарным № уже есть в справочнике.');
            }
        }
        $pdo->prepare(
            'UPDATE equipment_items SET category = ?, model = ?, inventory_no = ?, updated_by = ?, updated_at = NOW() WHERE id = ?'
        )->execute([
            $category,
            $model !== '' ? $model : null,
            $inv !== '' ? $inv : null,
            $currentLogin,
            $itemId,
        ]);

        $st = $pdo->prepare(
            "INSERT INTO equipment_edit_log (item_id, changed_by, action, old_values, new_values)
             VALUES (?, ?, 'edit', ?, ?)"
        );
        $st->execute([$itemId, $currentLogin,
            json_encode([
                'category' => $item['category'],
                'model' => $item['model'],
                'inventory_no' => $item['inventory_no'],
            ], JSON_UNESCAPED_UNICODE),
            json_encode([
                'category' => $category,
                'model' => $model,
                'inventory_no' => $inv,
            ], JSON_UNESCAPED_UNICODE),
        ]);
        $pdo->commit();
    } catch (RuntimeException $e) {
        $pdo->rollBack();
        eq_res(400, ['ok' => false, 'message' => $e->getMessage()]);
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('equipment item_edit: ' . $e->getMessage());
        eq_res(500, ['ok' => false, 'message' => 'Не удалось сохранить правку.']);
    }
    eq_res(200, ['ok' => true, 'message' => 'Правка сохранена.']);
}

if ($action === 'item_delete') {
    if (!$isAdmin) {
        eq_res(403, ['ok' => false, 'message' => 'Раздел доступен только администраторам.']);
    }
    $itemId = eq_i($payload, 'item_id');
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare(
            "SELECT i.*, (SELECT ei.status FROM equipment_issues ei
                          WHERE ei.item_id = i.id AND ei.status IN ('pending','confirmed')
                          LIMIT 1) AS issue_status
             FROM equipment_items i WHERE i.id = ? AND i.deleted_at IS NULL FOR UPDATE"
        );
        $st->execute([$itemId]);
        $item = $st->fetch(PDO::FETCH_ASSOC);
        if (!$item) {
            throw new RuntimeException('Единица не найдена.');
        }
        if (!empty($item['issue_status'])) {
            throw new RuntimeException('Единица выдана — сначала верните её на склад.');
        }
        $pdo->prepare(
            'UPDATE equipment_items SET deleted_at = NOW(), deleted_by = ? WHERE id = ?'
        )->execute([$currentLogin, $itemId]);

        $st = $pdo->prepare(
            "INSERT INTO equipment_edit_log (item_id, changed_by, action, old_values)
             VALUES (?, ?, 'delete', ?)"
        );
        $st->execute([$itemId, $currentLogin, json_encode([
            'category' => $item['category'],
            'model' => $item['model'],
            'inventory_no' => $item['inventory_no'],
        ], JSON_UNESCAPED_UNICODE)]);
        $pdo->commit();
    } catch (RuntimeException $e) {
        $pdo->rollBack();
        eq_res(400, ['ok' => false, 'message' => $e->getMessage()]);
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('equipment item_delete: ' . $e->getMessage());
        eq_res(500, ['ok' => false, 'message' => 'Не удалось удалить единицу.']);
    }
    eq_res(200, ['ok' => true, 'message' => 'Единица удалена из справочника.']);
}

eq_res(400, ['ok' => false, 'message' => 'Неизвестное действие: ' . $action]);
