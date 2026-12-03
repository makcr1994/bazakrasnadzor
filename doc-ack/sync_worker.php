<?php
// Этот файл работает в фоне при синхронизации
require_once __DIR__ . '/ldap_functions.php';

$statusFile = __DIR__ . '/sync_status.json';
$lockFile   = __DIR__ . '/sync.lock';
$token      = $argv[1] ?? '';

// Запись статуса только если лок всё ещё принадлежит этому запуску
$writeStatus = function (array $data) use ($statusFile, $lockFile, $token): bool {
    if ($token !== '' && file_exists($lockFile)) {
        $currentToken = trim((string)@file_get_contents($lockFile));
        if ($currentToken !== $token) {
            return false;
        }
    }

    $data['updated_at'] = date('c');
    if ($token !== '') {
        $data['token'] = $token;
    }

    return file_put_contents(
        $statusFile,
        json_encode($data, JSON_UNESCAPED_UNICODE),
        LOCK_EX
    ) !== false;
};

// Логирование в файл
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/sync_worker.log');
set_time_limit(0);

try {
    // Настройки БД
    $dsn = 'mysql:host=localhost;dbname=doc-akt;charset=utf8mb4';
    $dbUser = 'liza';
    $dbPass = 'krasnadzorliza';

    $pdo = new PDO($dsn, $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $changeLog = [
        'employees'   => ['inserted' => 0, 'updated' => 0, 'deactivated' => 0, 'details' => []],
        'departments' => ['inserted' => 0, 'updated' => 0, 'deactivated' => 0, 'details' => []]
    ];

    $pdo->beginTransaction();

    // ==========================================
    // СИНХРОНИЗАЦИЯ ОТДЕЛОВ
    // ==========================================
    $ldapDepartments = getDepartmentsFromLDAP();
    $stmt = $pdo->query("SELECT GIUD_dpt, name, is_active FROM departments");
    $dbDepartments = $stmt->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    
    $processedDepGuids = [];
    $insertDepStmt = $pdo->prepare("INSERT INTO departments (GIUD_dpt, name, is_active) VALUES (:guid, :name, 1)");
    $updateDepStmt = $pdo->prepare("UPDATE departments SET name = :name, is_active = 1 WHERE GIUD_dpt = :guid");
    $deactivateDepStmt = $pdo->prepare("UPDATE departments SET is_active = 0 WHERE GIUD_dpt = :guid");

    foreach ($ldapDepartments as $dep) {
        $guid = $dep['department_guid'];
        $name = $dep['name'];
        $processedDepGuids[$guid] = true;

        if (!isset($dbDepartments[$guid])) {
            $insertDepStmt->execute([':guid' => $guid, ':name' => $name]);
            $changeLog['departments']['inserted']++;
            $changeLog['departments']['details'][] = "Добавлен отдел: $name ($guid)";
        } else {
            $dbDep = $dbDepartments[$guid];
            if ($dbDep['name'] !== $name || $dbDep['is_active'] == 0) {
                $updateDepStmt->execute([':guid' => $guid, ':name' => $name]);
                $changeLog['departments']['updated']++;
                
                // ИСПРАВЛЕНО: корректная работа с переменной $msg
                $msg = "Обновлен отдел: '$name' ($guid)";
                if ($dbDep['is_active'] == 0) {
                    $msg .= " [реактивирован]";
                }
                $changeLog['departments']['details'][] = $msg;
            }
        }
    }

    foreach ($dbDepartments as $guid => $dbDep) {
        if (!isset($processedDepGuids[$guid]) && $dbDep['is_active'] == 1) {            
            $deactivateDepStmt->execute([':guid' => $guid]);
            $changeLog['departments']['deactivated']++;
            $changeLog['departments']['details'][] = "Деактивирован отдел: {$dbDep['name']} ($guid)";
        }
    }

    // ==========================================
    // СИНХРОНИЗАЦИЯ СОТРУДНИКОВ
    // ==========================================
    $ldapEmployees = getEmployeesFromLDAP();
    $stmt = $pdo->query("SELECT GUID_emp, GUID_dpt, login, display_name, email, is_active FROM employees");
    $dbEmployees = $stmt->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    
    $processedEmpGuids = [];
    $insertEmpStmt = $pdo->prepare("INSERT INTO employees (GUID_emp, GUID_dpt, login, display_name, email, is_active) VALUES (:guid, :dep_guid, :login, :name, :email, :is_active)");
    $updateEmpStmt = $pdo->prepare("UPDATE employees SET GUID_dpt = :dep_guid, login = COALESCE(NULLIF(:login, ''), login), display_name = :name, email = :email, is_active = :is_active WHERE GUID_emp = :guid");
    $deactivateEmpStmt = $pdo->prepare("UPDATE employees SET is_active = 0 WHERE GUID_emp = :guid");

    foreach ($ldapEmployees as $emp) {
        $guid = $emp['employee_guid'];
        $processedEmpGuids[$guid] = true;

        $depGuid = $emp['department_guid'];
        if ($depGuid === '' || $depGuid === null || !isset($processedDepGuids[$depGuid])) {
            $depGuid = null;
        }
        $isActiveLdap = (int)($emp['is_active'] ?? 1);
        
        if (!isset($dbEmployees[$guid])) {
            $insertEmpStmt->execute([
                ':guid'      => $guid, 
                ':dep_guid'  => $depGuid,
                ':login'     => $emp['login'] ?? '',
                ':name'      => $emp['full_name'],
                ':email'     => $emp['email'],
                ':is_active' => $isActiveLdap 
            ]);
            $changeLog['employees']['inserted']++;
            $changeLog['employees']['details'][] = "Добавлен сотрудник: {$emp['full_name']}";
        } else {
            $dbEmp = $dbEmployees[$guid]; 
            
            $isChanged = (
                $dbEmp['display_name'] !== $emp['full_name'] ||
                $dbEmp['email']        !== $emp['email'] ||
                (string)$dbEmp['GUID_dpt'] !== (string)$depGuid ||
                (string)($dbEmp['login'] ?? '') !== (string)($emp['login'] ?? '') ||
                (int)$dbEmp['is_active'] !== $isActiveLdap
            );

            if ($isChanged) {
                $updateEmpStmt->execute([
                    ':guid'      => $guid, 
                    ':dep_guid'  => $depGuid,
                    ':login'     => $emp['login'] ?? '',
                    ':name'      => $emp['full_name'],
                    ':email'     => $emp['email'],
                    ':is_active' => $isActiveLdap
                ]);
                $changeLog['employees']['updated']++;
                
                $changes = [];
                if ($dbEmp['display_name'] !== $emp['full_name']) $changes[] = "ФИО";
                if ($dbEmp['email'] !== $emp['email']) $changes[] = "Email";
                if ((string)$dbEmp['GUID_dpt'] !== (string)$depGuid) $changes[] = "Отдел";
                
                if ((int)$dbEmp['is_active'] !== $isActiveLdap) {
                    $changes[] = ($isActiveLdap == 1) ? "Активирован" : "Деактивирован (заблокирован в AD)";
                }
                
                $changeLog['employees']['details'][] = "Обновлен: {$emp['full_name']}. Изменено: " . implode(', ', $changes);
            }
        }
    }

    foreach ($dbEmployees as $guid => $dbEmp) {
        if (!isset($processedEmpGuids[$guid]) && $dbEmp['is_active'] == 1) {            
            $deactivateEmpStmt->execute([':guid' => $guid]);
            $changeLog['employees']['deactivated']++;
            $changeLog['employees']['details'][] = "Деактивирован сотрудник: {$dbEmp['display_name']}";
        }
    }

    $pdo->commit();

    // ==========================================
    // ФОРМИРОВАНИЕ JSON-ОТЧЁТА
    // ==========================================
    $reportLines = ["--- ОТЧЕТ ОБ ИЗМЕНЕНИЯХ ---"];
    foreach (['departments', 'employees'] as $entity) {
        $log   = $changeLog[$entity];
        $title = $entity === 'departments' ? 'ОТДЕЛЫ' : 'СОТРУДНИКИ';
        $reportLines[] = "";
        $reportLines[] = "[$title]";
        $reportLines[] = "  Добавлено:       {$log['inserted']}";
        $reportLines[] = "  Обновлено:       {$log['updated']}";
        $reportLines[] = "  Деактивировано:  {$log['deactivated']}";

        if (!empty($log['details'])) {
            $reportLines[] = "  Детали:";
            $detailsToShow = array_slice($log['details'], 0, 15);
            foreach ($detailsToShow as $detail) {
                $reportLines[] = "    - $detail";
            }
            if (count($log['details']) > 15) {
                $reportLines[] = "    ... и еще " . (count($log['details']) - 15) . " изменений.";
            }
        } else {
            $reportLines[] = "  Изменений нет.";
        }
    }

    $emp = $changeLog['employees'];
    $dep = $changeLog['departments'];
    $totalChanged = (int)(
        $emp['inserted'] + $emp['updated'] + $emp['deactivated'] +
        $dep['inserted'] + $dep['updated'] + $dep['deactivated']
    );

    $summary = sprintf(
        'Сотрудники: +%d / ~%d / -%d. Отделы: +%d / ~%d / -%d.',
        $emp['inserted'], $emp['updated'], $emp['deactivated'],
        $dep['inserted'], $dep['updated'], $dep['deactivated']
    );

    error_log($summary);
    error_log('Синхронизация успешно завершена: ' . date('Y-m-d H:i:s'));

    $messageText = sprintf(
        'Синхронизация завершена. Всего изменено записей: %d. Сотрудники: +%d / ~%d / -%d. Отделы: +%d / ~%d / -%d.',
        $totalChanged,
        $emp['inserted'], $emp['updated'], $emp['deactivated'],
        $dep['inserted'], $dep['updated'], $dep['deactivated']
    );

    $writeStatus([
        'status'  => 'finished',
        'message' => $messageText,
        'counts'  => [
            'employees'   => $emp,
            'departments' => $dep,
            'total'       => $totalChanged
        ]
    ]);

} catch (Throwable $e) {
    // Откат транзакции, если она была начата
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('LDAP Sync Error: ' . $e->getMessage());
    $writeStatus([
        'status'  => 'error',
        'message' => 'Ошибка синхронизации: ' . $e->getMessage()
    ]);

} finally {
    // Снимаем блокировку только если она всё ещё наша
    if ($token === '' || !file_exists($lockFile) || trim((string)@file_get_contents($lockFile)) === $token) {
        @unlink($lockFile);
    }
}