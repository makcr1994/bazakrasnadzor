<?php
/**
 * JSON API модуля «График отпусков».
 * Только POST + JSON + заголовок X-Vacation-Request: 1 + CSRF-токен.
 * Авторизация: REMOTE_USER (auth.php). Все действия — только для себя,
 * кроме действий начальника отдела, ОК и администратора.
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function vacation_response(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
    || strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0
    || ($_SERVER['HTTP_X_VACATION_REQUEST'] ?? '') !== '1') {
    vacation_response(405, ['ok' => false, 'message' => 'Недопустимый запрос.']);
}

require_once __DIR__ . '/../../../auth.php';
require_once __DIR__ . '/../../../config.php';
require_once __DIR__ . '/../../../includes/vacation_repository.php';

secure_session_start();

$payload = json_decode(file_get_contents('php://input'), true);
if (!is_array($payload)) {
    vacation_response(400, ['ok' => false, 'message' => 'Некорректные данные.']);
}

$action = $payload['action'] ?? null;
if (!is_string($action) || $action === '') {
    vacation_response(400, ['ok' => false, 'message' => 'Не указано действие.']);
}

// Выгрузка CSV — единственный ответ не-JSON
if ($action === 'ok_export') {
    // (CSRF для ссылки на выгрузку не проверить — защищаемся сессией: GET запрещён, см. ниже)
    vacation_response(400, ['ok' => false, 'message' => 'Выгрузка выполняется отдельной ссылкой с токеном.']);
}

if (!csrf_valid($payload['csrf'] ?? null)) {
    vacation_response(403, ['ok' => false, 'message' => 'Недействительный CSRF-токен. Обновите страницу.']);
}

try {
    $repo = new VacationRepository(db('test'));
    $employee = $repo->ensureEmployee($currentUser);
    $employeeId = (int)$employee['id'];
    $reqYear = (int)($payload['year'] ?? 0);
    if ($reqYear > 0 && $action !== 'year_create') {
        if (!$repo->yearExists($reqYear)) {
            vacation_response(400, ['ok' => false, 'message' => 'Год ' . $reqYear . ' не настроен.']);
        }
        $settings = $repo->yearSettings($reqYear);
    } else {
        $settings = $repo->actualYearSettings();
    }
    $year = (int)$settings['year'];
    $actualYear = $repo->actualYear();
    $isAdmin = is_admin();
    $isManager = (int)$employee['is_manager'] === 1;
    $isHr = (int)$employee['is_hr'] === 1;
} catch (Throwable $e) {
    vacation_response(500, ['ok' => false, 'message' => 'Ошибка доступа к данным модуля.']);
}

function vacation_id(array $p, string $key): int
{
    return (int)($p[$key] ?? 0);
}

try {
    switch ($action) {
        /* ---------- Общее ---------- */
        case 'state': {
            $limit = $repo->effectiveLimit($employeeId, $year);
            $req = $repo->findRequest($employeeId, $year, false);
            $unpaidReq = $repo->findRequest($employeeId, $year, true);
            $requestId = $req ? (int)$req['id'] : 0;
            $unpaidRequestId = $unpaidReq ? (int)$unpaidReq['id'] : 0;
            $used = $requestId ? $repo->activeIntervalDays($requestId) : 0;
            $unpaidUsed = $unpaidRequestId ? $repo->activeIntervalDays($unpaidRequestId) : 0;
            $intervalsAll = [];
            foreach ([$requestId, $unpaidRequestId] as $rid) {
                if (!$rid) continue;
                foreach ($repo->intervalsOf($rid, false) as $iv) {
                    $iv['request_status'] = ($rid === $unpaidRequestId) ? ($unpaidReq['status'] ?? null) : ($req['status'] ?? null);
                    $iv['is_unpaid_request'] = ($rid === $unpaidRequestId) ? 1 : 0;
                    $intervalsAll[] = $iv;
                }
            }

            $groups = $repo->groupsOfEmployee($employeeId);
            $colleagueIds = [];
            foreach ($groups as $g) {
                $stmt = db('test')->prepare('SELECT employee_id FROM vacation_group_members WHERE group_id = ?');
                $stmt->execute([(int)$g['id']]);
                foreach ($stmt->fetchAll() as $m) {
                    $id = (int)$m['employee_id'];
                    if ($id !== $employeeId) {
                        $colleagueIds[$id] = true;
                    }
                }
            }
            $colleagueIds = array_keys($colleagueIds);
            if ($colleagueIds) {
                $colleagueBasis = 'group';
            } else {
                // группы не заданы — показываем коллег по отделу
                $colleagueBasis = 'department';
                $dep = trim((string)($employee['department'] ?? ''));
                if ($dep !== '') {
                    foreach ($repo->departmentEmployees($dep) as $c) {
                        $id = (int)$c['id'];
                        if ($id !== $employeeId) {
                            $colleagueIds[] = $id;
                        }
                    }
                }
            }
            $colleagues = [];
            if ($colleagueIds) {
                $placeholders = implode(',', array_fill(0, count($colleagueIds), '?'));
                $stmt = db('test')->prepare(
                    "SELECT id, full_name, department FROM vacation_employees WHERE id IN ($placeholders) AND active = 1"
                );
                $stmt->execute($colleagueIds);
                foreach ($stmt->fetchAll() as $c) {
                    $colleagues[] = [
                        'id' => (int)$c['id'],
                        'full_name' => $c['full_name'],
                        'department' => $c['department'],
                        'color' => $repo->colorFor((int)$c['id']),
                    ];
                }
            }
            $colleagueIntervals = $repo->visibleIntervalsFor($colleagueIds, $year);
            $colleagueIntervals = $colleagueIntervals ?: [];

            $holidays = [];
            foreach ($repo->holidaysForYear($year) as $h) {
                $holidays[$h['holiday_date']] = $h['title'];
            }

            vacation_response(200, [
                'ok' => true,
                'roles' => [
                    'is_admin' => $isAdmin,
                    'is_manager' => $isManager,
                    'is_hr' => $isHr,
                ],
                'settings' => [
                    'year' => $year,
                    'default_limit' => (int)$settings['default_limit'],
                    'collect_deadline' => $settings['collect_deadline'],
                    'sign_deadline' => $settings['sign_deadline'],
                    'remind_days' => (int)$settings['remind_days'],
                    'collect_open' => (int)$settings['collect_open'] === 1,
                ],
                'me' => [
                    'id' => $employeeId,
                    'full_name' => $employee['full_name'],
                    'department' => $employee['department'],
                    'position' => $employee['position'],
                    'limit' => $limit,
                    'used' => $used,
                    'left' => max(0, $limit - $used),
                ],
                'request' => $req ? [
                    'status' => $req['status'],
                    'manager_comment' => $req['manager_comment'],
                    'reviewed_by' => $req['reviewed_by'],
                    'reviewed_at' => $req['reviewed_at'],
                ] : null,
                'intervals' => $intervalsAll,
                'unpaid_request' => $unpaidReq ? [
                    'status' => $unpaidReq['status'],
                    'manager_comment' => $unpaidReq['manager_comment'],
                    'reviewed_by' => $unpaidReq['reviewed_by'],
                    'reviewed_at' => $unpaidReq['reviewed_at'],
                ] : null,
                'unpaid_used' => $unpaidUsed,
                'actual_year' => $actualYear,
                'years' => $repo->yearsList(),
                'colleagues' => $colleagues,
                'colleague_intervals' => $colleagueIntervals,
                'colleague_basis' => $colleagueBasis,
                'holidays' => $holidays,
                'csrf' => csrf_token(),
            ]);
        }

        /* ---------- v75: сводный график всей организации (виден любому сотруднику) ---------- */
        case 'company_state': {
            $employees = [];
            foreach ($repo->allEmployees() as $e) {
                $employees[] = [
                    'id' => (int)$e['id'],
                    'full_name' => $e['full_name'],
                    'department' => $e['department'],
                    'position' => $e['position'],
                ];
            }
            $ids = array_map('intval', array_column($employees, 'id'));
            $intervals = $ids ? $repo->visibleIntervalsFor($ids, $year) : [];
            vacation_response(200, [
                'ok' => true,
                'year' => $year,
                'employees' => $employees,
                'intervals' => $intervals,
                'holidays' => $repo->holidaysForYear($year),
                'csrf' => csrf_token(),
            ]);
        }

        /* ---------- Сотрудник ---------- */
        case 'add_interval': {
            $r = $repo->addInterval($employeeId, $year, [
                'start_date' => (string)($payload['start_date'] ?? ''),
                'end_date' => (string)($payload['end_date'] ?? ''),
                'bonus_requested' => (bool)($payload['bonus_requested'] ?? false),
                'unpaid' => (bool)($payload['unpaid'] ?? false),
                'comment' => (string)($payload['comment'] ?? ''),
            ]);
            if (!empty($r['ok'])) {
                $req = $repo->findRequest($employeeId, $year);
                $used = $repo->activeIntervalDays((int)$req['id']);
                $r['used'] = $used;
                $r['left'] = max(0, $repo->effectiveLimit($employeeId, $year) - $used);
            }
            vacation_response(200, $r);
        }

        case 'update_interval': {
            $r = $repo->updateInterval(
                $employeeId, $year,
                vacation_id($payload, 'interval_id'),
                [
                    'start_date' => (string)($payload['start_date'] ?? ''),
                    'end_date' => (string)($payload['end_date'] ?? ''),
                    'bonus_requested' => (bool)($payload['bonus_requested'] ?? false),
                    'comment' => (string)($payload['comment'] ?? ''),
                ]
            );
            vacation_response(200, $r);
        }

        case 'delete_interval':
            vacation_response(200, $repo->deleteInterval($employeeId, $year, vacation_id($payload, 'interval_id')));

        case 'cancel_interval':
            vacation_response(200, $repo->cancelInterval($employeeId, $year, vacation_id($payload, 'interval_id')));

        case 'submit': {
            $r = $repo->submitRequest($employeeId, $year, (bool)($payload['force'] ?? false), (bool)($payload['unpaid'] ?? false));
            vacation_response(200, $r);
        }

        /* ---------- Начальник отдела ---------- */
        case 'manager_state': {
            if (!$isManager && !$isAdmin) {
                vacation_response(403, ['ok' => false, 'message' => 'Раздел доступен только руководителям отделов.']);
            }
            if ($isAdmin) {
                $department = null;
                $employees = $repo->allEmployees();
            } else {
                $department = $repo->managerDepartment($employee['login']);
                $groupIds = $repo->employeesInOwnGroups($employee['login']);
                $employees = [];
                if ($department !== null && $department !== '') {
                    // весь отдел руководителя — сразу, независимо от заявок
                    $employees = $repo->departmentEmployees($department);
                }
                if ($groupIds) {
                    // плюс те, кого руководитель добавил в свои группы
                    $byId = [];
                    foreach ($employees as $e) {
                        $byId[(int)$e['id']] = true;
                    }
                    foreach ($repo->employeesByIds($groupIds) as $e) {
                        if (empty($byId[(int)$e['id']])) {
                            $employees[] = $e;
                        }
                    }
                    $department = ($department !== null && $department !== '' ? $department : 'Группа')
                        . ' + группа (' . count($groupIds) . ')';
                } elseif (!$employees) {
                    $department = null;
                }
            }
            $rows = [];
            $ids = [];
            foreach ($employees as $e) {
                $ids[] = (int)$e['id'];
                $r2 = $repo->findRequest((int)$e['id'], $year);
                $r2u = $repo->findRequest((int)$e['id'], $year, true);
                $used = $r2 ? $repo->activeIntervalDays((int)$r2['id']) : 0;
                $hasBonus = false;
                if ($r2) {
                    foreach ($repo->intervalsOf((int)$r2['id']) as $iv) {
                        if ((int)$iv['bonus_requested'] === 1) {
                            $hasBonus = true;
                            break;
                        }
                    }
                }
                $rows[] = [
                    'id' => (int)$e['id'],
                    'full_name' => $e['full_name'],
                    'position' => $e['position'],
                    'limit' => $repo->effectiveLimit((int)$e['id'], $year),
                    'used' => $used,
                    'status' => $r2 ? $r2['status'] : null,
                    'manager_comment' => $r2 ? $r2['manager_comment'] : null,
                    'reviewed_by' => $r2 ? $r2['reviewed_by'] : null,
                    'has_bonus' => $hasBonus,
                    'unpaid' => $r2u ? [
                        'status' => $r2u['status'],
                        'manager_comment' => $r2u['manager_comment'],
                        'reviewed_by' => $r2u['reviewed_by'],
                        'used' => $repo->activeIntervalDays((int)$r2u['id']),
                        'intervals' => $repo->intervalsOf((int)$r2u['id']),
                    ] : null,
                ];
            }
            // черновики сотрудников отдела тоже видны руководителю — для сводного календаря
            $deptIntervals = [];
            if ($ids) {
                $placeholders2 = implode(',', array_fill(0, count($ids), '?'));
                $stmt = db('test')->prepare(
                    "SELECT vr.employee_id, e.full_name, vr.status AS request_status, vi.start_date, vi.end_date, vi.days, vi.unpaid
                     FROM vacation_intervals vi
                     JOIN vacation_requests vr ON vr.id = vi.request_id
                     JOIN vacation_employees e ON e.id = vr.employee_id
                     WHERE vi.status = 'active' AND vr.year = ? AND e.active = 1 AND vr.employee_id IN ($placeholders2)"
                );
                $stmt->execute(array_merge([$year], $ids));
                $deptIntervals = $stmt->fetchAll();
            }
            $intervals = [];
            $allNames = [];
            foreach ($repo->allEmployees() as $e) {
                $allNames[] = [
                    'id' => (int)$e['id'],
                    'full_name' => $e['full_name'],
                ];
            }
            vacation_response(200, [
                'ok' => true,
                'department' => $department ?? 'Все отделы (администратор)',
                'year' => $year,
                'employees' => $rows,
                'names' => $allNames,
                'intervals' => $deptIntervals,
                'groups' => $repo->allGroups(),
                'holidays' => $repo->holidaysForYear($year),
                'csrf' => csrf_token(),
            ]);
        }

        case 'approve': {
            if (!$isManager && !$isAdmin) {
                vacation_response(403, ['ok' => false, 'message' => 'Недостаточно прав.']);
            }
            $target = $repo->employeeById(vacation_id($payload, 'employee_id'));
            if (!$target) {
                vacation_response(404, ['ok' => false, 'message' => 'Сотрудник не найден.']);
            }
            $department = $repo->managerDepartment($employee['login']);
            $inOwnGroups = in_array((int)$target['id'], $repo->employeesInOwnGroups($employee['login']), true);
            if (!$isAdmin && ($department === null || $target['department'] !== $department) && !$inOwnGroups) {
                vacation_response(403, ['ok' => false, 'message' => 'Сотрудник не из вашего отдела или группы.']);
            }
            vacation_response(200, $repo->approve((int)$target['id'], $year, $employee['login'], (bool)($payload['unpaid'] ?? false)));
        }

        case 'return': {
            if (!$isManager && !$isAdmin) {
                vacation_response(403, ['ok' => false, 'message' => 'Недостаточно прав.']);
            }
            $target = $repo->employeeById(vacation_id($payload, 'employee_id'));
            if (!$target) {
                vacation_response(404, ['ok' => false, 'message' => 'Сотрудник не найден.']);
            }
            $department = $repo->managerDepartment($employee['login']);
            $inOwnGroups = in_array((int)$target['id'], $repo->employeesInOwnGroups($employee['login']), true);
            if (!$isAdmin && ($department === null || $target['department'] !== $department) && !$inOwnGroups) {
                vacation_response(403, ['ok' => false, 'message' => 'Сотрудник не из вашего отдела или группы.']);
            }
            vacation_response(200, $repo->returnRequest(
                (int)$target['id'], $year, $employee['login'], (string)($payload['comment'] ?? ''),
                (bool)($payload['unpaid'] ?? false)
            ));
        }

        case 'group_create':
            if (!$isManager && !$isAdmin) {
                vacation_response(403, ['ok' => false, 'message' => 'Недостаточно прав.']);
            }
            $gid = $repo->groupCreate((string)($payload['name'] ?? ''), $employee['login']);
            vacation_response(200, ['ok' => true, 'group_id' => $gid]);

        case 'group_delete':
            if (!$isManager && !$isAdmin) {
                vacation_response(403, ['ok' => false, 'message' => 'Недостаточно прав.']);
            }
            $repo->groupDelete(vacation_id($payload, 'group_id'));
            vacation_response(200, ['ok' => true]);

        case 'group_add_member': {
            if (!$isManager && !$isAdmin) {
                vacation_response(403, ['ok' => false, 'message' => 'Недостаточно прав.']);
            }
            $r = $repo->groupAddMember(vacation_id($payload, 'group_id'), vacation_id($payload, 'employee_id'));
            vacation_response(200, $r);
        }

        case 'group_remove_member':
            if (!$isManager && !$isAdmin) {
                vacation_response(403, ['ok' => false, 'message' => 'Недостаточно прав.']);
            }
            $repo->groupRemoveMember(vacation_id($payload, 'member_id'));
            vacation_response(200, ['ok' => true]);

        /* ---------- Отдел кадров ---------- */
        case 'hr_state': {
            if (!$isHr && !$isAdmin) {
                vacation_response(403, ['ok' => false, 'message' => 'Раздел доступен только отделу кадров.']);
            }
            $rows = [];
            foreach ($repo->approvedForYear($year) as $a) {
                $rows[] = [
                    'request_id' => (int)$a['request_id'],
                    'full_name' => $a['full_name'],
                    'department' => $a['department'],
                    'periods' => $a['periods'],
                    'total_days' => (int)$a['total_days'],
                    'reviewed_by' => $a['reviewed_by'],
                ];
            }
            $emps = [];
            $lims = $repo->personalLimitsForYear($year);
            foreach ($repo->allEmployees() as $e) {
                $emps[] = [
                    'id' => (int)$e['id'],
                    'login' => $e['login'],
                    'full_name' => $e['full_name'],
                    'department' => $e['department'],
                    'position' => $e['position'],
                    'personal_limit' => array_key_exists((int)$e['id'], $lims) ? $lims[(int)$e['id']] : null,
                ];
            }
            $periods = [];
            foreach ($repo->approvedPeriodsForYear($year) as $pr) {
                $periods[] = [
                    'full_name' => $pr['full_name'],
                    'department' => $pr['department'],
                    'start_date' => $pr['start_date'],
                    'end_date' => $pr['end_date'],
                    'days' => (int)$pr['days'],
                    'bonus' => (int)$pr['bonus_requested'],
                ];
            }
            $transfers = [];
            foreach ($repo->transfersForHr($year) as $t) {
                $transfers[] = [
                    'request_id' => (int)$t['request_id'],
                    'full_name' => $t['full_name'],
                    'department' => $t['department'],
                    'periods' => $t['periods'],
                    'total_days' => (int)$t['total_days'],
                    'manager_approved_by' => $t['manager_approved_by'],
                ];
            }
            vacation_response(200, [
                'ok' => true,
                'year' => $year,
                'approved' => $rows,
                'transfers' => $transfers,
                'periods' => $periods,
                'employees' => $emps,
                'default_limit' => (int)$repo->latestYearSettings()['default_limit'],
                'csrf' => csrf_token(),
            ]);
        }

        case 'limit_history': {
            if (!$isHr && !$isAdmin) {
                vacation_response(403, ['ok' => false, 'message' => 'Недостаточно прав.']);
            }
            $id = vacation_id($payload, 'employee_id');
            vacation_response(200, ['ok' => true, 'history' => $repo->limitHistory($id, $year)]);
        }

        case 'set_limit': {
            if (!$isHr && !$isAdmin) {
                vacation_response(403, ['ok' => false, 'message' => 'Недостаточно прав.']);
            }
            $limit = vacation_id($payload, 'limit');
            if ($limit < 1 || $limit > 365) {
                vacation_response(400, ['ok' => false, 'message' => 'Лимит должен быть от 1 до 365.']);
            }
            vacation_response(200, $repo->setLimit(
                vacation_id($payload, 'employee_id'), $year, $limit, $employee['login'],
                (string)($payload['reason'] ?? '')
            ));
        }

        case 'limits_import': {
            if (!$isHr && !$isAdmin) {
                vacation_response(403, ['ok' => false, 'message' => 'Раздел доступен только отделу кадров.']);
            }
            $items = $payload['items'] ?? null;
            if (!is_array($items) || count($items) === 0 || count($items) > 2000) {
                vacation_response(400, ['ok' => false, 'message' => 'Список лимитов пуст или слишком велик.']);
            }
            $reason = (string)($payload['reason'] ?? '');
            vacation_response(200, $repo->importLimits($items, $year, $employee['login'], $reason));
        }

        case 'hr_transfer_approve': {
            if (!$isHr && !$isAdmin) {
                vacation_response(403, ['ok' => false, 'message' => 'Раздел доступен только отделу кадров.']);
            }
            vacation_response(200, $repo->hrTransferApprove(vacation_id($payload, 'request_id'), $employee['login']));
        }

        case 'hr_transfer_return': {
            if (!$isHr && !$isAdmin) {
                vacation_response(403, ['ok' => false, 'message' => 'Раздел доступен только отделу кадров.']);
            }
            vacation_response(200, $repo->hrTransferReturn(
                vacation_id($payload, 'request_id'), $employee['login'], (string)($payload['comment'] ?? '')
            ));
        }

        /* ---------- Администратор ---------- */
        case 'template_list':
            if (!$isHr && !$isAdmin) {
                vacation_response(403, ['ok' => false, 'message' => 'Раздел доступен только кадровым сотрудникам и администратору.']);
            }
            vacation_response(200, ['ok' => true, 'templates' => $repo->templates()]);

        case 'template_delete':
            if (!$isHr && !$isAdmin) {
                vacation_response(403, ['ok' => false, 'message' => 'Раздел доступен только кадровым сотрудникам и администратору.']);
            }
            $repo->templateDelete(vacation_id($payload, 'template_id'));
            vacation_response(200, ['ok' => true]);

        case 'admin_state': {
            if (!$isAdmin) {
                vacation_response(403, ['ok' => false, 'message' => 'Раздел доступен только администратору.']);
            }
            vacation_response(200, [
                'ok' => true,
                'settings' => $settings,
                'years' => $repo->yearsList(),
                'holidays' => $repo->holidaysForYear($year),
                'employees' => $repo->allEmployees(false),
                'notifications' => $repo->notifications(),
                'templates' => $repo->templates(),
                'csrf' => csrf_token(),
            ]);
        }

        case 'settings_save': {
            if (!$isAdmin) {
                vacation_response(403, ['ok' => false, 'message' => 'Недостаточно прав.']);
            }
            $y = (int)($payload['year'] ?? 0);
            if ($y < 2026 || $y > 2100) {
                vacation_response(400, ['ok' => false, 'message' => 'Некорректный год.']);
            }
            $repo->saveYearSettings([
                'year' => $y,
                'default_limit' => (int)($payload['default_limit'] ?? 28),
                'collect_deadline' => (string)($payload['collect_deadline'] ?? ''),
                'sign_deadline' => (string)($payload['sign_deadline'] ?? ''),
                'remind_days' => (int)($payload['remind_days'] ?? 30),
                'collect_open' => (bool)($payload['collect_open'] ?? false),
            ]);
            vacation_response(200, ['ok' => true]);
        }

        case 'holiday_add': {
            if (!$isAdmin) {
                vacation_response(403, ['ok' => false, 'message' => 'Недостаточно прав.']);
            }
            $date = (string)($payload['date'] ?? '');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !checkdate((int)substr($date, 5, 2), (int)substr($date, 8, 2), (int)substr($date, 0, 4))) {
                vacation_response(400, ['ok' => false, 'message' => 'Некорректная дата.']);
            }
            $ok = $repo->addHoliday($date, mb_substr(trim((string)($payload['title'] ?? '')), 0, 200));
            vacation_response(200, $ok ? ['ok' => true] : ['ok' => false, 'message' => 'Такой праздничный день уже есть в справочнике.']);
        }

        case 'holiday_delete':
            if (!$isAdmin) {
                vacation_response(403, ['ok' => false, 'message' => 'Недостаточно прав.']);
            }
            $repo->deleteHoliday(vacation_id($payload, 'id'));
            vacation_response(200, ['ok' => true]);

        case 'employee_update': {
            if (!$isAdmin) {
                vacation_response(403, ['ok' => false, 'message' => 'Недостаточно прав.']);
            }
            $repo->adminUpdateEmployee(vacation_id($payload, 'employee_id'), [
                'is_manager' => (bool)($payload['is_manager'] ?? false),
                'is_hr' => (bool)($payload['is_hr'] ?? false),
            ]);
            vacation_response(200, ['ok' => true]);
        }

        case 'year_create': {
            if (!$isAdmin) {
                vacation_response(403, ['ok' => false, 'message' => 'Раздел доступен только администратору.']);
            }
            $y = (int)($payload['year'] ?? 0);
            if ($y < 2026 || $y > 2100) {
                vacation_response(400, ['ok' => false, 'message' => 'Некорректный год.']);
            }
            vacation_response(200, $repo->createYear($y));
        }

        case 'year_activate': {
            if (!$isAdmin) {
                vacation_response(403, ['ok' => false, 'message' => 'Раздел доступен только администратору.']);
            }
            $y = (int)($payload['year'] ?? 0);
            if (!$repo->yearExists($y)) {
                vacation_response(400, ['ok' => false, 'message' => 'Год не настроен.']);
            }
            $repo->setCurrentYear($y);
            vacation_response(200, ['ok' => true]);
        }

        case 'year_reset': {
            if (!$isAdmin) {
                vacation_response(403, ['ok' => false, 'message' => 'Раздел доступен только администратору.']);
            }
            $y = (int)($payload['year'] ?? 0);
            if ((string)$y !== (string)($payload['confirm'] ?? '')) {
                vacation_response(400, ['ok' => false, 'message' => 'Подтвердите действие: введите год распределения, который сбрасывается.']);
            }
            if (!$repo->yearExists($y)) {
                vacation_response(400, ['ok' => false, 'message' => 'Год не настроен.']);
            }
            vacation_response(200, $repo->resetYear($y));
        }

        case 'employee_deactivate': {
            if (!$isHr && !$isAdmin) {
                vacation_response(403, ['ok' => false, 'message' => 'Раздел доступен только отделу кадров.']);
            }
            $id = vacation_id($payload, 'employee_id');
            if ($id === $employeeId) {
                vacation_response(400, ['ok' => false, 'message' => 'Нельзя убрать себя из списка.']);
            }
            $t = $repo->employeeById($id);
            if (!$t) {
                vacation_response(404, ['ok' => false, 'message' => 'Сотрудник не найден.']);
            }
            vacation_response(200, $repo->employeeDeactivate($id));
        }

        case 'employee_restore': {
            if (!$isAdmin) {
                vacation_response(403, ['ok' => false, 'message' => 'Раздел доступен только администратору.']);
            }
            $repo->employeeRestore(vacation_id($payload, 'employee_id'));
            vacation_response(200, ['ok' => true]);
        }

        default:
            vacation_response(400, ['ok' => false, 'message' => 'Неизвестное действие.']);
    }
} catch (InvalidArgumentException $e) {
    vacation_response(400, ['ok' => false, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('vacation_api [' . $action . ']: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    $detail = $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
    if (isset($isAdmin) && $isAdmin) {
        vacation_response(500, ['ok' => false, 'message' => 'Внутренняя ошибка сервера: ' . $detail]);
    }
    vacation_response(500, ['ok' => false, 'message' => 'Внутренняя ошибка сервера.']);
}
