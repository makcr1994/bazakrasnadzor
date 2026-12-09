<?php
/**
 * Экспорт CSV раздела «Выдача оборудования» — патч v46.
 * Схема — как в admin_journals.php (v43): BOM + разделитель «;».
 * Только для администраторов. GET-ссылка, выгрузка только для чтения.
 * Учитывает текущий фильтр/поиск (передаются в параметрах).
 */

declare(strict_types=1);

require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../lib/equipment.php';

secure_session_start();

if (!equipment_admin()) {
    http_response_code(403);
    exit('Доступ только для администраторов портала.');
}

$type = (string)($_GET['type'] ?? 'journal');
$q = trim((string)($_GET['q'] ?? ''));
$status = trim((string)($_GET['status'] ?? ''));
$category = trim((string)($_GET['category'] ?? ''));

$pdo = equipment_pdo();

function eq_h(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function eq_status_ru(string $s): string
{
    switch ($s) {
        case 'pending':   return 'Ожидает подтверждения';
        case 'confirmed': return 'Подтверждено';
        case 'rejected':  return 'Отклонено';
        case 'returned':  return 'Возвращено';
        case 'in_stock':  return 'На складе';
    }
    return $s;
}

if ($type === 'catalog') {
    $where = ['i.deleted_at IS NULL'];
    $params = [];
    if ($category !== '') {
        $where[] = 'i.category = ?';
        $params[] = $category;
    }
    if ($q !== '') {
        $where[] = '(i.category LIKE ? OR i.model LIKE ? OR i.inventory_no LIKE ?)';
        $like = '%' . $q . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }
    if ($status === 'in_stock') {
        $where[] = 'ei.id IS NULL';
    } elseif ($status === 'pending') {
        $where[] = "ei.status = 'pending'";
    } elseif ($status === 'issued') {
        $where[] = 'ei.id IS NOT NULL';
    }

    $stmt = $pdo->prepare(
        "SELECT i.category, i.model, i.inventory_no,
                COALESCE(ei.status, '') AS issue_status,
                COALESCE(ei.employee_fio, '') AS holder,
                i.created_at, i.updated_by, i.updated_at
         FROM equipment_items i
         LEFT JOIN equipment_issues ei
           ON ei.item_id = i.id AND ei.status IN ('pending','confirmed')
         WHERE " . implode(' AND ', $where) . "
         ORDER BY i.category, i.model, i.inventory_no, i.id"
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'категория' => $r['category'],
            'модель' => $r['model'] ?: '',
            'инв.№' => $r['inventory_no'] ?: '',
            'статус' => $r['issue_status'] !== '' ? eq_status_ru((string)$r['issue_status']) : 'На складе',
            'у кого' => $r['holder'] ?: '',
            'добавлена' => $r['created_at'],
            'последняя правка' => trim(($r['updated_by'] ?: '') . ($r['updated_by'] && $r['updated_at'] ? ' / ' : '') . ($r['updated_at'] ?: '')),
        ];
    }
    $file = 'equipment-spravochnik-' . date('Ymd-His') . '.csv';
} else {
    $where = '';
    $params = [];
    if (in_array($status, ['pending', 'confirmed', 'rejected', 'returned'], true)) {
        $where = ' WHERE ei.status = ?';
        $params[] = $status;
    }
    $stmt = $pdo->prepare(
        "SELECT ei.id, i.category, i.model, i.inventory_no,
                ei.employee_fio, ei.employee_login, ei.issued_at,
                ei.issued_date, ei.issued_by_fio, ei.status,
                ei.confirmed_at, ei.rejected_at, ei.returned_at, ei.reject_reason
         FROM equipment_issues ei
         JOIN equipment_items i ON i.id = ei.item_id" . $where . "
         ORDER BY ei.id DESC"
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            '№' => $r['id'],
            'тип' => $r['category'],
            'модель' => $r['model'] ?: '',
            'инв.№' => $r['inventory_no'] ?: '',
            'сотрудник' => $r['employee_fio'],
            'дата выдачи' => $r['issued_date'] ?: substr((string)$r['issued_at'] ?? '', 0, 10),
            'кем выдано' => $r['issued_by_fio'] ?: $r['issued_by'],
            'статус' => eq_status_ru((string)$r['status']),
            'подтверждено' => $r['confirmed_at'] ?: '',
            'отклонено' => $r['rejected_at'] ?: '',
            'возвращено' => $r['returned_at'] ?: '',
            'причина отклонения' => $r['reject_reason'] ?: '',
        ];
    }
    $file = 'equipment-zhurnal-' . date('Ymd-His') . '.csv';
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $file . '"');
header('Cache-Control: no-store');
$outStream = fopen('php://output', 'w');
fwrite($outStream, "\xEF\xBB\xBF");
$first = true;
foreach ($out as $row) {
    if ($first) {
        fputcsv($outStream, array_keys($row), ';');
        $first = false;
    }
    fputcsv($outStream, $row, ';');
}
exit;
