<?php
/**
 * Единый справочник сотрудников портала (патч v40, «путь А»).
 *
 * Источник — база doc-akt, которую заполняет система doc-ack
 * (админ-панель: /admin_panel.php, воркер doc-ack/admin_panel/sync_worker.php).
 * Синхронизация doc-ack тянет список из AD: логин, ФИО, e-mail, отдел (из OU
 * в distinguishedName), признак активности (userAccountControl).
 *
 * Читаем doc-akt напрямую через основное подключение db('test'): базы живут
 * на одном сервере MySQL. Чтению должна соответствовать выданная привилегия
 * GRANT SELECT ON doc-akt.* — см. doc-ack/doc-ack-migration.sql в патче.
 *
 * Ключ привязки к сайту — логин (sAMAccountName). Он появился в таблице
 * employees после миграции doc-ack-migration.sql; до её применения функции
 * возвращают понятную ошибку, а не падают молча.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config.php';

if (!defined('DOCAKT_DB')) {
    define('DOCAKT_DB', env_or('DOCAKT_DB', 'doc-akt'));
}

/** Имя базы справочника, очищенное и валидированное для подстановки в SQL. */
function directory_db(): string
{
    $db = str_replace('`', '', (string)DOCAKT_DB);
    if (!preg_match('/^[A-Za-z0-9_-]+$/', $db)) {
        throw new RuntimeException('Недопустимое имя базы данных справочника: ' . $db);
    }
    return $db;
}

/** Есть ли в базе doc-akt таблицы employees и departments и колонка login. */
function directory_info(): array
{
    $db = directory_db();
    $info = ['employees' => 0, 'departments' => 0, 'with_login' => 0, 'login_column' => false];

    try {
        $pdo = db('test');

        $st = $pdo->query("SHOW TABLES FROM `{$db}` LIKE 'employees'");
        if ($st && $st->fetch() === false) {
            $info['error'] = 'В базе ' . $db . ' нет таблицы employees — выполните синхронизацию в admin_panel.php';
            return $info;
        }

        $col = $pdo->query("SHOW COLUMNS FROM `{$db}`.employees LIKE 'login'")->fetch();
        $info['login_column'] = $col !== false && !empty($col['Field']);

        $info['employees'] = (int)$pdo->query("SELECT COUNT(*) FROM `{$db}`.employees")->fetchColumn();
        $info['with_login'] = $info['login_column']
            ? (int)$pdo->query("SELECT COUNT(*) FROM `{$db}`.employees WHERE login IS NOT NULL AND login <> ''")->fetchColumn()
            : 0;

        $stDep = $pdo->query("SHOW TABLES FROM `{$db}` LIKE 'departments'");
        if ($stDep && $stDep->fetch() !== false) {
            $info['departments'] = (int)$pdo->query("SELECT COUNT(*) FROM `{$db}`.departments WHERE is_active = 1")->fetchColumn();
        }
    } catch (PDOException $e) {
        $info['error'] = 'Справочник недоступен: ' . $e->getMessage();
    }

    return $info;
}

/** Сотрудники справочника: login, full_name, email, department, is_active. */
function directory_employees(bool $activeOnly = true): array
{
    $db = directory_db();

    try {
        $pdo = db('test');
    } catch (PDOException $e) {
        throw new RuntimeException('Не удалось подключиться к базе данных: ' . $e->getMessage());
    }

    $col = $pdo->query("SHOW COLUMNS FROM `{$db}`.employees LIKE 'login'")->fetch();
    if ($col === false || empty($col['Field'])) {
        throw new RuntimeException(
            'В таблице ' . $db . '.employees нет колонки login. '
            . 'Выполните миграцию doc-ack-migration.sql из патча и запустите синхронизацию на /admin_panel.php.'
        );
    }

    $sql = "SELECT e.GUID_emp, e.login, e.display_name, e.email, e.is_active,
                   COALESCE(d.name, '') AS department
            FROM `{$db}`.employees e
            LEFT JOIN `{$db}`.departments d ON d.GIUD_dpt = e.GUID_dpt";
    if ($activeOnly) {
        $sql .= ' WHERE e.is_active = 1';
    }
    $sql .= ' ORDER BY e.display_name';

    $rows = $pdo->query($sql)->fetchAll();
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'guid'       => (string)$r['GUID_emp'],
            'login'      => mb_strtolower(trim((string)($r['login'] ?? '')), 'UTF-8'),
            'full_name'  => trim((string)$r['display_name']),
            'email'      => trim((string)$r['email']),
            'department' => trim((string)$r['department']),
            'is_active'  => (int)$r['is_active'],
        ];
    }
    return $out;
}

/** Активные отделы справочника (имена). */
function directory_departments(): array
{
    $db = directory_db();
    $pdo = db('test');

    $st = $pdo->query("SHOW TABLES FROM `{$db}` LIKE 'departments'");
    if ($st && $st->fetch() === false) {
        return [];
    }

    return array_map(
        'trim',
        array_column($pdo->query(
            "SELECT name FROM `{$db}`.departments WHERE is_active = 1 ORDER BY name"
        )->fetchAll(), 'name')
    );
}

/** Один сотрудник по логину (или null). */
function directory_employee_by_login(string $login): ?array
{
    $login = mb_strtolower(trim($login), 'UTF-8');
    if ($login === '') {
        return null;
    }
    foreach (directory_employees(false) as $emp) {
        if ($emp['login'] === $login) {
            return $emp;
        }
    }
    return null;
}
