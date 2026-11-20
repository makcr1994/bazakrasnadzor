<?php
/**
 * Репозиторий модуля «График отпусков».
 * Все обращения к БД — через подготовленные запросы. Даты — только DATE (Y-m-d).
 * Таблицы лежат в базе «Test» (см. migrations/vacations_01.sql).
 */

declare(strict_types=1);

final class VacationRepository
{
    /** Палитра цветов сотрудников — детерминированная по id. */
    public const COLORS = [
        '#91aff7', '#f7a8c4', '#a8f7c8', '#f7e0a8', '#c8a8f7',
        '#a8d4f7', '#f7b8a8', '#b8f7a8', '#f7a8f7', '#a8f7ef',
        '#e0f7a8', '#f7d4a8',
    ];

    private $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /* ---------- Сотрудники ---------- */

    /** Находит сотрудника по логину, при отсутствии создаёт запись из LDAP-кэша. */
    public function ensureEmployee(array $currentUser): array
    {
        $login = mb_strtolower(trim((string)($currentUser['login'] ?? '')), 'UTF-8');
        if ($login === '') {
            throw new RuntimeException('Не определён логин пользователя.');
        }

        $stmt = $this->db->prepare('SELECT * FROM vacation_employees WHERE login = ?');
        $stmt->execute([$login]);
        $row = $stmt->fetch();
        if ($row) {
            return $row;
        }

        // автопривязка: сотрудник впервые зашёл на сайт — ищем запись,
        // ожидавшую логин (pending:<e-mail>) или созданную по e-mail из справочника
        $email = trim((string)($currentUser['email'] ?? ''));
        if ($email !== '') {
            $stmt = $this->db->prepare(
                "SELECT id FROM vacation_employees WHERE email = ? AND email <> '' ORDER BY id LIMIT 1"
            );
            $stmt->execute([$email]);
            $linkedId = $stmt->fetchColumn();
            if ($linkedId) {
                $this->db->prepare(
                    'UPDATE vacation_employees SET login = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?'
                )->execute([$login, (int)$linkedId]);
                error_log('vacation: логин ' . $login . ' привязан к справочнику по e-mail #' . (int)$linkedId);
                $stmt = $this->db->prepare('SELECT * FROM vacation_employees WHERE id = ?');
                $stmt->execute([(int)$linkedId]);
                return $stmt->fetch();
            }
        }

        $fullName = trim((string)($currentUser['full_name'] ?? ''));
        if ($fullName === '') {
            $fullName = $login;
        }
        $email = trim((string)($currentUser['email'] ?? ''));

        $this->db->prepare(
            'INSERT INTO vacation_employees (login, full_name, email, department, position)
             VALUES (?, ?, ?, \'\', \'\')'
        )->execute([$login, $fullName, $email]);

        $stmt = $this->db->prepare('SELECT * FROM vacation_employees WHERE login = ?');
        $stmt->execute([$login]);
        return $stmt->fetch();
    }

    public function employeeById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM vacation_employees WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function allEmployees(bool $onlyActive = true): array
    {
        $sql = 'SELECT * FROM vacation_employees';
        if ($onlyActive) {
            $sql .= ' WHERE active = 1';
        }
        $sql .= ' ORDER BY full_name';
        return $this->db->query($sql)->fetchAll();
    }

    public function departmentEmployees(string $department): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM vacation_employees WHERE TRIM(department) = TRIM(?) AND active = 1 ORDER BY full_name"
        );
        $stmt->execute([$department]);
        return $stmt->fetchAll();
    }

    /** Сотрудники, добавленные руководителем в его группы (список id). */
    public function employeesInOwnGroups(string $managerLogin): array
    {
        $stmt = $this->db->prepare(
            'SELECT DISTINCT gm.employee_id
             FROM vacation_group_members gm
             JOIN vacation_groups g ON g.id = gm.group_id
             WHERE g.created_by = ?'
        );
        $stmt->execute([$managerLogin]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Сотрудники по списку id (только активные). */
    public function employeesByIds(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare(
            "SELECT * FROM vacation_employees WHERE id IN ($ph) AND active = 1 ORDER BY full_name"
        );
        $stmt->execute($ids);
        return $stmt->fetchAll();
    }

    /* ---------- Настройки года ---------- */

    public function latestYearSettings(): array
    {
        $row = $this->db->query(
            'SELECT * FROM vacation_year_settings ORDER BY year DESC LIMIT 1'
        )->fetch();
        if (!$row) {
            throw new RuntimeException('Настройки года не заданы: выполните миграцию.');
        }
        return $row;
    }

    public function saveYearSettings(array $s): void
    {
        $this->db->prepare(
            'INSERT INTO vacation_year_settings
                (year, default_limit, collect_deadline, sign_deadline, remind_days, collect_open)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                default_limit = VALUES(default_limit),
                collect_deadline = VALUES(collect_deadline),
                sign_deadline = VALUES(sign_deadline),
                remind_days = VALUES(remind_days),
                collect_open = VALUES(collect_open),
                updated_at = CURRENT_TIMESTAMP'
        )->execute([
            (int)$s['year'], (int)$s['default_limit'],
            $s['collect_deadline'] ?: null,
            $s['sign_deadline'] ?: null,
            (int)$s['remind_days'], (int)($s['collect_open'] ? 1 : 0),
        ]);
    }

    /* ---------- Праздники ---------- */

    public function holidaysForYear(int $year): array
    {
        $stmt = $this->db->prepare(
            'SELECT holiday_date, title FROM vacation_holidays
             WHERE holiday_date BETWEEN ? AND ? ORDER BY holiday_date'
        );
        $stmt->execute([sprintf('%04d-01-01', $year), sprintf('%04d-12-31', $year)]);
        return $stmt->fetchAll();
    }

    public function addHoliday(string $date, string $title): bool
    {
        try {
            $this->db->prepare('INSERT INTO vacation_holidays (holiday_date, title) VALUES (?, ?)')
                ->execute([$date, $title]);
            return true;
        } catch (PDOException $e) {
            return false; // дубликат даты
        }
    }

    public function deleteHoliday(int $id): void
    {
        $this->db->prepare('DELETE FROM vacation_holidays WHERE id = ?')->execute([$id]);
    }

    /** Число календарных дней интервала минус праздники (серверный расчёт). */
    public function countDays(string $start, string $end, ?int $year = null): int
    {
        if ($end < $start) {
            return 0;
        }
        if ($year === null) {
            $year = (int)substr($start, 0, 4);
        }
        $holidays = [];
        foreach ($this->holidaysForYear($year) as $h) {
            $holidays[$h['holiday_date']] = true;
        }
        $cur = new DateTimeImmutable($start);
        $stop = new DateTimeImmutable($end);
        $days = 0;
        while ($cur <= $stop) {
            if (!isset($holidays[$cur->format('Y-m-d')])) {
                $days++;
            }
            $cur = $cur->modify('+1 day');
        }
        return $days;
    }

    /* ---------- Заявки и интервалы ---------- */

    public function findRequest(int $employeeId, int $year): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM vacation_requests WHERE employee_id = ? AND year = ?'
        );
        $stmt->execute([$employeeId, $year]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    private function ensureRequest(int $employeeId, int $year): int
    {
        $req = $this->findRequest($employeeId, $year);
        if ($req) {
            return (int)$req['id'];
        }
        $this->db->prepare(
            'INSERT INTO vacation_requests (employee_id, year, status) VALUES (?, ?, \'draft\')'
        )->execute([$employeeId, $year]);
        return (int)$this->db->lastInsertId();
    }

    public function intervalsOf(int $requestId, bool $onlyActive = true): array
    {
        $sql = 'SELECT * FROM vacation_intervals WHERE request_id = ?';
        if ($onlyActive) {
            $sql .= ' AND status = \'active\'';
        }
        $sql .= ' ORDER BY start_date';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$requestId]);
        return $stmt->fetchAll();
    }

    public function activeIntervalDays(int $requestId): int
    {
        $stmt = $this->db->prepare(
            'SELECT COALESCE(SUM(days), 0) FROM vacation_intervals
             WHERE request_id = ? AND status = \'active\''
        );
        $stmt->execute([$requestId]);
        return (int)$stmt->fetchColumn();
    }

    private function touchRequest(int $requestId): void
    {
        $this->db->prepare(
            'UPDATE vacation_requests SET updated_at = CURRENT_TIMESTAMP WHERE id = ?'
        )->execute([$requestId]);
    }

    /** Добавление интервала. Разрешено только в статусах draft и returned. */
    /** У сотрудника может быть только один период с надбавкой в году. */
    private function bonusIntervalExists(int $requestId, int $excludeId = 0): bool
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM vacation_intervals
             WHERE request_id = ? AND status = 'active' AND bonus_requested = 1 AND id <> ?"
        );
        $stmt->execute([$requestId, $excludeId]);
        return (int)$stmt->fetchColumn() > 0;
    }

    public function addInterval(int $employeeId, int $year, array $data): array
    {
        $req = $this->findRequest($employeeId, $year);
        $status = $req['status'] ?? 'draft';
        $resubmit = false;
        $transfer = false;
        if (!in_array($status, ['draft', 'returned'], true)) {
            // Открытое окно сбора (до дедлайна): добавление разрешено, заявка на повторное согласование.
            // Закрытое окно: период сохраняется как запрос на перенос — согласуют руководитель, затем ОК.
            $settings = $this->latestYearSettings();
            $open = (int)($settings['collect_open'] ?? 0) === 1;
            $deadline = (string)($settings['collect_deadline'] ?? '');
            if (!$open || $deadline === '' || date('Y-m-d') > $deadline) {
                $transfer = true;
            } else {
                $resubmit = true;
            }
        }

        $requestId = $this->ensureRequest($employeeId, $year);
        [$start, $end] = $this->validatedRange($data['start_date'] ?? '', $data['end_date'] ?? '');
        if ($start === null) {
            return ['ok' => false, 'message' => 'Некорректные даты интервала.'];
        }

        $yearOf = $this->latestYearSettings()['year'];
        if (substr($start, 0, 4) !== (string)$yearOf) {
            return ['ok' => false, 'message' => "Интервал должен быть в пределах года {$yearOf}."];
        }

        $days = $this->countDays($start, $end, $yearOf);
        if ($days === 0) {
            return ['ok' => false, 'message' => 'В интервале нет ни одного непраздничного дня.'];
        }

        $limit = $this->effectiveLimit($employeeId, $yearOf);
        $used = $this->activeIntervalDays($requestId);
        if ($used + $days > $limit) {
            return ['ok' => false, 'message' => "Превышен лимит: выбрано {$used} дн., добавляется {$days} дн., лимит {$limit} дн."];
        }

        if (!empty($data['bonus_requested']) && $this->bonusIntervalExists($requestId)) {
            return ['ok' => false, 'message' => 'Надбавку можно запросить только за один период — снимите галочку надбавки с другого интервала.'];
        }

        $this->db->prepare(
            'INSERT INTO vacation_intervals
                (request_id, start_date, end_date, days, bonus_requested, employee_comment, is_transfer)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $requestId, $start, $end, $days,
            (int)!empty($data['bonus_requested']),
            mb_substr(trim((string)($data['comment'] ?? '')), 0, 500),
            (int)$transfer,
        ]);
        $this->touchRequest($requestId);

        if ($resubmit) {
            $this->db->prepare(
                "UPDATE vacation_requests SET status = 'submitted', reviewed_by = NULL, reviewed_at = NULL,
                    submitted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
                 WHERE id = ?"
            )->execute([$requestId]);
            $this->logNotification($employeeId, 'interval_added', 'email', 'Добавление периода в утверждённый график', null);
            return ['ok' => true, 'interval_id' => (int)$this->db->lastInsertId(), 'days' => $days, 'resubmitted' => true];
        }

        if ($transfer) {
            $this->db->prepare(
                "UPDATE vacation_requests SET status = 'transfer_pending', reviewed_by = NULL, reviewed_at = NULL,
                    updated_at = CURRENT_TIMESTAMP WHERE id = ?"
            )->execute([$requestId]);
            $this->logNotification($employeeId, 'transfer_requested', 'email', 'Запрос на перенос отпуска', null);
            return [
                'ok' => true,
                'interval_id' => (int)$this->db->lastInsertId(),
                'days' => $days,
                'transfer' => true,
                'message' => 'Период сохранён как запрос на перенос. Скачайте документ о переносе, подпишите его и согласуйте с руководителем.',
            ];
        }

        return ['ok' => true, 'interval_id' => (int)$this->db->lastInsertId(), 'days' => $days];
    }

    /** Обновление интервала. Для draft/returned — правка; для submitted/approved — замена периода с повторным согласованием. */
    public function updateInterval(int $employeeId, int $year, int $intervalId, array $data): array
    {
        $req = $this->findRequest($employeeId, $year);
        if (!$req) {
            return ['ok' => false, 'message' => 'Заявка не найдена.'];
        }
        $stmt = $this->db->prepare(
            'SELECT * FROM vacation_intervals WHERE id = ? AND request_id = ? AND status = \'active\''
        );
        $stmt->execute([$intervalId, (int)$req['id']]);
        $old = $stmt->fetch();
        if (!$old) {
            return ['ok' => false, 'message' => 'Интервал не найден.'];
        }

        [$start, $end] = $this->validatedRange($data['start_date'] ?? '', $data['end_date'] ?? '');
        if ($start === null) {
            return ['ok' => false, 'message' => 'Некорректные даты интервала.'];
        }
        $yearOf = $this->latestYearSettings()['year'];
        if (substr($start, 0, 4) !== (string)$yearOf) {
            return ['ok' => false, 'message' => "Интервал должен быть в пределах года {$yearOf}."];
        }
        $days = $this->countDays($start, $end, $yearOf);
        if ($days === 0) {
            return ['ok' => false, 'message' => 'В интервале нет ни одного непраздничного дня.'];
        }

        $limit = $this->effectiveLimit($employeeId, $yearOf);
        $used = $this->activeIntervalDays((int)$req['id']) - (int)$old['days'];
        if ($used + $days > $limit) {
            return ['ok' => false, 'message' => "Превышен лимит: выбрано {$used} дн. (без изменяемого), добавляется {$days} дн., лимит {$limit} дн."];
        }

        $bonus = (int)!empty($data['bonus_requested']);
        if ($bonus && $this->bonusIntervalExists((int)$req['id'], (int)$old['id'])) {
            return ['ok' => false, 'message' => 'Надбавку можно запросить только за один период — снимите галочку надбавки с другого интервала.'];
        }
        $comment = mb_substr(trim((string)($data['comment'] ?? '')), 0, 500);

        if (in_array($req['status'], ['draft', 'returned'], true)) {
            $this->db->prepare(
                'UPDATE vacation_intervals SET start_date = ?, end_date = ?, days = ?, bonus_requested = ?, employee_comment = ? WHERE id = ?'
            )->execute([$start, $end, $days, $bonus, $comment, $intervalId]);
            $this->touchRequest((int)$req['id']);
            return ['ok' => true, 'days' => $days, 'resubmitted' => false];
        }

        // submitted/approved/transfer_pending/hr_review: замена конкретного периода —
        // старый помечаем replaced, создаём новый активный.
        $this->db->prepare(
            'UPDATE vacation_intervals SET status = \'replaced\' WHERE id = ?'
        )->execute([$intervalId]);
        $this->db->prepare(
            'INSERT INTO vacation_intervals
                (request_id, start_date, end_date, days, bonus_requested, employee_comment, is_transfer)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([(int)$req['id'], $start, $end, $days, $bonus, $comment, (int)!$windowOpen]);

        // В открытое окно — на повторное согласование руководителю; в закрытое — как перенос (далее ОК).
        $settings = $this->latestYearSettings();
        $open = (int)($settings['collect_open'] ?? 0) === 1;
        $deadline = (string)($settings['collect_deadline'] ?? '');
        $windowOpen = $open && $deadline !== '' && date('Y-m-d') <= $deadline;
        if ($windowOpen) {
            $this->db->prepare(
                "UPDATE vacation_requests SET status = 'submitted', reviewed_by = NULL, reviewed_at = NULL,
                    submitted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
                 WHERE id = ?"
            )->execute([(int)$req['id']]);
        } else {
            $this->db->prepare(
                "UPDATE vacation_requests SET status = 'transfer_pending', reviewed_by = NULL, reviewed_at = NULL,
                    updated_at = CURRENT_TIMESTAMP WHERE id = ?"
            )->execute([(int)$req['id']]);
        }

        $this->logNotification($employeeId, $windowOpen ? 'interval_replaced' : 'transfer_requested', 'email',
            $windowOpen ? 'Изменение периода отпуска' : 'Запрос на перенос отпуска', null);
        return ['ok' => true, 'days' => $days, 'resubmitted' => true, 'transfer' => !$windowOpen];
    }

    /** Отзыв конкретного интервала (submitted/approved): интервал отменяется, заявка снова на согласовании. */
    public function cancelInterval(int $employeeId, int $year, int $intervalId): array
    {
        $req = $this->findRequest($employeeId, $year);
        if (!$req) {
            return ['ok' => false, 'message' => 'Заявка не найдена.'];
        }
        $stmt = $this->db->prepare(
            'SELECT id FROM vacation_intervals WHERE id = ? AND request_id = ? AND status = \'active\''
        );
        $stmt->execute([$intervalId, (int)$req['id']]);
        if (!$stmt->fetch()) {
            return ['ok' => false, 'message' => 'Интервал не найден.'];
        }
        $this->db->prepare('UPDATE vacation_intervals SET status = \'cancelled\' WHERE id = ?')->execute([$intervalId]);
        $this->db->prepare(
            'UPDATE vacation_requests SET status = \'submitted\', reviewed_by = NULL, reviewed_at = NULL,
                submitted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ?'
        )->execute([(int)$req['id']]);
        $this->logNotification($employeeId, 'interval_cancelled', 'email', 'Отзыв периода отпуска', null);
        return ['ok' => true];
    }

    public function deleteInterval(int $employeeId, int $year, int $intervalId): array
    {
        $req = $this->findRequest($employeeId, $year);
        if (!$req || !in_array($req['status'], ['draft', 'returned'], true)) {
            return ['ok' => false, 'message' => 'Удалять интервалы можно только в черновике или после возврата.'];
        }
        $stmt = $this->db->prepare('SELECT id FROM vacation_intervals WHERE id = ? AND request_id = ?');
        $stmt->execute([$intervalId, (int)$req['id']]);
        if (!$stmt->fetch()) {
            return ['ok' => false, 'message' => 'Интервал не найден.'];
        }
        $this->db->prepare('DELETE FROM vacation_intervals WHERE id = ?')->execute([$intervalId]);
        $this->touchRequest((int)$req['id']);
        return ['ok' => true];
    }

    /** Отправка на согласование. Проверки: наличие интервалов, часть >= 14 дней (с подтверждением), окно. */
    public function submitRequest(int $employeeId, int $year, bool $force = false): array
    {
        $req = $this->findRequest($employeeId, $year);
        if (!$req) {
            return ['ok' => false, 'message' => 'График не заполнен.'];
        }
        if (!in_array($req['status'], ['draft', 'returned'], true)) {
            return ['ok' => false, 'message' => 'График уже на согласовании или утверждён.'];
        }

        $intervals = $this->intervalsOf((int)$req['id']);
        if (!$intervals) {
            return ['ok' => false, 'message' => 'Добавьте хотя бы один интервал отпуска.'];
        }

        $maxPart = 0;
        foreach ($intervals as $iv) {
            $maxPart = max($maxPart, (int)$iv['days']);
        }
        if ($maxPart < 14) {
            return ['ok' => false,
                'message' => 'Отправить нельзя: ни одна из частей отпуска не достигает 14 календарных дней (ст. 122 ТК РФ — одна часть должна быть не менее 14 календарных дней). Разбейте отпуск так, чтобы одна из частей была не меньше 14 дней.'];
        }

        $this->db->prepare(
            'UPDATE vacation_requests SET status = \'submitted\', submitted_at = CURRENT_TIMESTAMP,
                updated_at = CURRENT_TIMESTAMP, manager_comment = NULL, reviewed_by = NULL, reviewed_at = NULL
             WHERE id = ?'
        )->execute([(int)$req['id']]);
        $this->logNotification($employeeId, 'request_submitted', 'email', 'График отправлен на согласование', null);
        return ['ok' => true];
    }

    /* ---------- Согласование (начальник отдела) ---------- */

    public function managerDepartment(string $login): ?string
    {
        $stmt = $this->db->prepare('SELECT department FROM vacation_employees WHERE login = ?');
        $stmt->execute([$login]);
        $dep = $stmt->fetchColumn();
        return ($dep !== false && $dep !== null && $dep !== '') ? $dep : null;
    }

    public function approve(int $employeeId, int $year, string $managerLogin): array
    {
        $req = $this->findRequest($employeeId, $year);
        if (!$req || !in_array($req['status'], ['submitted', 'transfer_pending'], true)) {
            return ['ok' => false, 'message' => 'Заявка не найдена или уже обработана.'];
        }
        if ($req['status'] === 'transfer_pending') {
            // Перенос: руководитель согласовывает, дальше на подтверждение в отдел кадров.
            $this->db->prepare(
                "UPDATE vacation_requests SET status = 'hr_review', reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP,
                    updated_at = CURRENT_TIMESTAMP WHERE id = ?"
            )->execute([$managerLogin, (int)$req['id']]);
            $this->logNotification($employeeId, 'transfer_approved_by_manager', 'email', 'Перенос согласован руководителем', null);
            return ['ok' => true, 'transfer' => true];
        }
        $this->db->prepare(
            'UPDATE vacation_requests SET status = \'approved\', reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP,
                updated_at = CURRENT_TIMESTAMP WHERE id = ?'
        )->execute([$managerLogin, (int)$req['id']]);
        $this->logNotification($employeeId, 'request_approved', 'email', 'График отпусков утверждён', null);
        return ['ok' => true];
    }

    public function returnRequest(int $employeeId, int $year, string $managerLogin, string $comment): array
    {
        $comment = trim($comment);
        if ($comment === '') {
            return ['ok' => false, 'message' => 'Комментарий обязателен.'];
        }
        $req = $this->findRequest($employeeId, $year);
        if (!$req || !in_array($req['status'], ['submitted', 'transfer_pending'], true)) {
            return ['ok' => false, 'message' => 'Заявка не найдена или уже обработана.'];
        }
        $this->db->prepare(
            'UPDATE vacation_requests SET status = \'returned\', manager_comment = ?, reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP,
                updated_at = CURRENT_TIMESTAMP WHERE id = ?'
        )->execute([$comment, $managerLogin, (int)$req['id']]);
        $this->logNotification($employeeId, 'request_returned', 'email', 'График возвращён на доработку', $comment);
        return ['ok' => true];
    }

    /* ---------- Группы пересечений ---------- */

    public function allGroups(): array
    {
        $groups = $this->db->query('SELECT * FROM vacation_groups ORDER BY name')->fetchAll();
        $stmt = $this->db->prepare(
            'SELECT gm.id, gm.group_id, e.id AS employee_id, e.full_name, e.department
             FROM vacation_group_members gm
             JOIN vacation_employees e ON e.id = gm.employee_id
             ORDER BY e.full_name'
        );
        $stmt->execute();
        $members = $stmt->fetchAll();
        foreach ($groups as &$g) {
            $membersForGroup = array_filter($members, function ($m) use ($g) {
                return (int)$m['group_id'] === (int)$g['id'];
            });
            $g['members'] = array_values($membersForGroup);
        }
        unset($g);
        return $groups;
    }

    public function groupsOfEmployee(int $employeeId): array
    {
        $stmt = $this->db->prepare(
            'SELECT g.* FROM vacation_groups g
             JOIN vacation_group_members gm ON gm.group_id = g.id
             WHERE gm.employee_id = ? ORDER BY g.name'
        );
        $stmt->execute([$employeeId]);
        return $stmt->fetchAll();
    }

    public function groupCreate(string $name, string $byLogin): int
    {
        $name = trim($name);
        if ($name === '') {
            throw new InvalidArgumentException('Название группы не может быть пустым.');
        }
        $this->db->prepare('INSERT INTO vacation_groups (name, created_by) VALUES (?, ?)')->execute([$name, $byLogin]);
        return (int)$this->db->lastInsertId();
    }

    public function groupDelete(int $groupId): void
    {
        $this->db->prepare('DELETE FROM vacation_groups WHERE id = ?')->execute([$groupId]);
    }

    public function groupAddMember(int $groupId, int $employeeId): array
    {
        try {
            $this->db->prepare('INSERT INTO vacation_group_members (group_id, employee_id) VALUES (?, ?)')
                ->execute([$groupId, $employeeId]);
            return ['ok' => true];
        } catch (PDOException $e) {
            return ['ok' => false, 'message' => 'Сотрудник уже в этой группе.'];
        }
    }

    public function groupRemoveMember(int $memberId): void
    {
        $this->db->prepare('DELETE FROM vacation_group_members WHERE id = ?')->execute([$memberId]);
    }

    /** Интервалы (submitted/approved) всех сотрудников из списка id — для календаря коллег. */
    public function visibleIntervalsFor(array $employeeIds, int $year): array
    {
        $ids = array_map('intval', $employeeIds);
        if (!$ids) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare(
            "SELECT vr.employee_id, e.full_name, vi.start_date, vi.end_date, vi.days, vi.status, vi.bonus_requested, vr.status AS request_status
             FROM vacation_intervals vi
             JOIN vacation_requests vr ON vr.id = vi.request_id
             JOIN vacation_employees e ON e.id = vr.employee_id
             WHERE vi.status = 'active' AND vr.year = ? AND vr.employee_id IN ($placeholders)"
        );
        $stmt->execute(array_merge([$year], $ids));
        return $stmt->fetchAll();
    }

    /* ---------- Переносы (согласование ОК) ---------- */

    public function approvedPeriodsForYear(int $year): array
    {
        $stmt = $this->db->prepare(
            "SELECT e.full_name, e.department,
                    vi.start_date, vi.end_date, vi.days, vi.bonus_requested
             FROM vacation_requests vr
             JOIN vacation_employees e ON e.id = vr.employee_id
             JOIN vacation_intervals vi ON vi.request_id = vr.id
             WHERE vr.year = ? AND vr.status = 'approved' AND vi.status = 'active'
             ORDER BY vi.start_date, e.full_name"
        );
        $stmt->execute([$year]);
        return $stmt->fetchAll();
    }

    public function transfersForHr(int $year): array
    {
        $stmt = $this->db->prepare(
            "SELECT vr.id AS request_id, e.full_name, e.department,
                    GROUP_CONCAT(DISTINCT CASE WHEN vi.status = 'active' THEN
                        CONCAT(CASE WHEN vi.bonus_requested = 1 THEN '★ ' ELSE '' END, DATE_FORMAT(vi.start_date, '%d.%m.%Y'), ' – ', DATE_FORMAT(vi.end_date, '%d.%m.%Y'))
                        END ORDER BY vi.start_date SEPARATOR ', ') AS periods,
                    COALESCE(SUM(CASE WHEN vi.status = 'active' THEN vi.days END), 0) AS total_days,
                    vr.reviewed_by AS manager_approved_by
             FROM vacation_requests vr
             JOIN vacation_employees e ON e.id = vr.employee_id
             LEFT JOIN vacation_intervals vi ON vi.request_id = vr.id
             WHERE vr.year = ? AND vr.status = 'hr_review'
             GROUP BY vr.id
             ORDER BY e.full_name"
        );
        $stmt->execute([$year]);
        return $stmt->fetchAll();
    }

    public function hrTransferApprove(int $requestId, string $byLogin): array
    {
        $stmt = $this->db->prepare('SELECT employee_id FROM vacation_requests WHERE id = ?');
        $stmt->execute([$requestId]);
        $row = $stmt->fetch();
        if (!$row) {
            return ['ok' => false, 'message' => 'Заявка не найдена.'];
        }
        $stmt = $this->db->prepare(
            "UPDATE vacation_requests SET status = 'approved', reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP,
                updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status = 'hr_review'"
        );
        $stmt->execute([$byLogin, $requestId]);
        if ($stmt->rowCount() === 0) {
            return ['ok' => false, 'message' => 'Заявка уже обработана или не требует подтверждения.'];
        }
        $this->logNotification((int)$row['employee_id'], 'transfer_approved_by_hr', 'email', 'Перенос отпуска подтверждён отделом кадров', null);
        return ['ok' => true];
    }

    public function hrTransferReturn(int $requestId, string $byLogin, string $comment): array
    {
        $stmt = $this->db->prepare('SELECT employee_id FROM vacation_requests WHERE id = ?');
        $stmt->execute([$requestId]);
        $row = $stmt->fetch();
        if (!$row) {
            return ['ok' => false, 'message' => 'Заявка не найдена.'];
        }
        $comment = trim($comment);
        $stmt2 = $this->db->prepare(
            "UPDATE vacation_requests SET status = 'returned', reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP,
                manager_comment = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status = 'hr_review'"
        );
        $stmt2->execute([$byLogin, $comment !== '' ? ('Отдел кадров: ' . $comment) : 'Возврат от отдела кадров', $requestId]);
        if ($stmt2->rowCount() === 0) {
            return ['ok' => false, 'message' => 'Заявка уже обработана или не требует подтверждения.'];
        }
        $this->logNotification((int)$row['employee_id'], 'transfer_returned_by_hr', 'email', 'Перенос отпуска возвращён отделом кадров', null);
        return ['ok' => true];
    }

    /* ---------- Отдел кадров ---------- */

    public function approvedForYear(int $year): array
    {
        $stmt = $this->db->prepare(
            "SELECT vr.id AS request_id, vr.reviewed_by, e.full_name, e.department,
                    GROUP_CONCAT(DISTINCT CASE WHEN vi.status = 'active' THEN
                        CONCAT(CASE WHEN vi.bonus_requested = 1 THEN '★ ' ELSE '' END, DATE_FORMAT(vi.start_date, '%d.%m.%Y'), ' – ', DATE_FORMAT(vi.end_date, '%d.%m.%Y'))
                        END ORDER BY vi.start_date SEPARATOR ', ') AS periods,
                    COALESCE(SUM(CASE WHEN vi.status = 'active' THEN vi.days END), 0) AS total_days
             FROM vacation_requests vr
             JOIN vacation_employees e ON e.id = vr.employee_id
             LEFT JOIN vacation_intervals vi ON vi.request_id = vr.id
             WHERE vr.year = ? AND vr.status = 'approved'
             GROUP BY vr.id
             ORDER BY e.full_name"
        );
        $stmt->execute([$year]);
        return $stmt->fetchAll();
    }

    public function setLimit(int $employeeId, int $limit, string $byLogin, string $reason): array
    {
        $emp = $this->employeeById($employeeId);
        if (!$emp) {
            return ['ok' => false, 'message' => 'Сотрудник не найден.'];
        }
        $old = $emp['personal_limit'];
        $this->db->prepare(
            'UPDATE vacation_employees SET personal_limit = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?'
        )->execute([$limit, $employeeId]);
        $this->db->prepare(
            'INSERT INTO vacation_limit_history (employee_id, old_limit, new_limit, changed_by, reason)
             VALUES (?, ?, ?, ?, ?)'
        )->execute([$employeeId, $old, $limit, $byLogin, mb_substr($reason, 0, 500)]);
        return ['ok' => true];
    }

    /**
     * Массовое изменение индивидуальных лимитов (импорт из CSV, v35).
     * Элемент: ['employee_id' => int, 'limit' => int|null]. NULL — сброс на базовый лимит года.
     * Неизменённые значения пропускаются; каждое изменение фиксируется в vacation_limit_history.
     */
    public function importLimits(array $items, string $byLogin, string $reason): array
    {
        $applied = 0;
        $skipped = 0;
        $errors = [];
        $this->db->beginTransaction();
        try {
            $default = (int)$this->latestYearSettings()['default_limit'];
            foreach ($items as $it) {
                if (!is_array($it) || !isset($it['employee_id']) || !array_key_exists('limit', $it)) {
                    $errors[] = 'некорректный элемент списка';
                    continue;
                }
                $id = (int)$it['employee_id'];
                $emp = $this->employeeById($id);
                if (!$emp) {
                    $errors[] = 'сотрудник #' . $id . ' не найден';
                    continue;
                }
                $limit = $it['limit'];
                if ($limit === null) {
                    if ($emp['personal_limit'] === null) {
                        $skipped++;
                        continue;
                    }
                    $this->db->prepare(
                        'UPDATE vacation_employees SET personal_limit = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?'
                    )->execute([$id]);
                    $this->db->prepare(
                        'INSERT INTO vacation_limit_history (employee_id, old_limit, new_limit, changed_by, reason)
                         VALUES (?, ?, ?, ?, ?)'
                    )->execute([$id, $emp['personal_limit'], $default, $byLogin, mb_substr($reason, 0, 500)]);
                    $applied++;
                } else {
                    if (!is_numeric($limit)) {
                        $errors[] = 'некорректный лимит у сотрудника #' . $id;
                        continue;
                    }
                    $limit = (int)$limit;
                    if ($limit < 1 || $limit > 365) {
                        $errors[] = 'лимит вне диапазона 1-365 у сотрудника #' . $id;
                        continue;
                    }
                    if ($emp['personal_limit'] !== null && (int)$emp['personal_limit'] === $limit) {
                        $skipped++;
                        continue;
                    }
                    $this->db->prepare(
                        'UPDATE vacation_employees SET personal_limit = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?'
                    )->execute([$limit, $id]);
                    $this->db->prepare(
                        'INSERT INTO vacation_limit_history (employee_id, old_limit, new_limit, changed_by, reason)
                         VALUES (?, ?, ?, ?, ?)'
                    )->execute([$id, $emp['personal_limit'], $limit, $byLogin, mb_substr($reason, 0, 500)]);
                    $applied++;
                }
            }
            $this->db->commit();
            return ['ok' => true, 'applied' => $applied, 'skipped' => $skipped, 'errors' => $errors];
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function limitHistory(int $employeeId): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM vacation_limit_history WHERE employee_id = ? ORDER BY created_at DESC'
        );
        $stmt->execute([$employeeId]);
        return $stmt->fetchAll();
    }

    public function effectiveLimit(int $employeeId, int $year): int
    {
        $emp = $this->employeeById($employeeId);
        if ($emp && $emp['personal_limit'] !== null) {
            return (int)$emp['personal_limit'];
        }
        $settings = $this->latestYearSettings();
        return (int)$settings['default_limit'];
    }

    /* ---------- Администрирование ---------- */

    public function adminUpdateEmployee(int $employeeId, array $data): void
    {
        $this->db->prepare(
            'UPDATE vacation_employees SET is_manager = ?, is_hr = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?'
        )->execute([
            (int)!empty($data['is_manager']),
            (int)!empty($data['is_hr']),
            $employeeId,
        ]);
    }

    public function logNotification(?int $employeeId, string $type, string $channel, string $subject, ?string $payload): void
    {
        $emp = $employeeId ? $this->employeeById($employeeId) : null;
        $login = $emp['login'] ?? '';
        $this->db->prepare(
            'INSERT INTO vacation_notifications (employee_id, recipient_login, type, channel, subject, payload)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$employeeId, $login, $type, $channel, $subject, $payload]);
    }

    public function notifications(): array
    {
        return $this->db->query(
            'SELECT vn.*, e.full_name FROM vacation_notifications vn
             LEFT JOIN vacation_employees e ON e.id = vn.employee_id
             ORDER BY vn.created_at DESC LIMIT 200'
        )->fetchAll();
    }

    /* ---------- Вспомогательное ---------- */

    private function validatedRange(string $start, string $end): array
    {
        $start = trim($start);
        $end = trim($end);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) {
            return [null, null];
        }
        [$y, $m, $d] = array_map('intval', explode('-', $start));
        if (!checkdate($m, $d, $y)) {
            return [null, null];
        }
        [$y, $m, $d] = array_map('intval', explode('-', $end));
        if (!checkdate($m, $d, $y)) {
            return [null, null];
        }
        if ($end < $start) {
            return [null, null];
        }
        return [$start, $end];
    }

    /** ---------- Шаблоны документов ---------- */

    public function templates(): array
    {
        $rows = $this->db->query(
            'SELECT id, doc_type, filename, uploaded_by, created_at FROM vacation_templates ORDER BY doc_type, id DESC'
        );
        $rows->execute();
        return $rows->fetchAll();
    }

    public function templateLatest(string $docType): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, doc_type, filename, content, uploaded_by, created_at FROM vacation_templates
             WHERE doc_type = ? ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([$docType]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function templateSave(string $docType, string $filename, string $content, string $byLogin): int
    {
        $this->db->prepare(
            'INSERT INTO vacation_templates (doc_type, filename, content, uploaded_by) VALUES (?, ?, ?, ?)'
        )->execute([$docType, $filename, $content, $byLogin]);
        return (int)$this->db->lastInsertId();
    }

    public function templateDelete(int $id): void
    {
        $this->db->prepare('DELETE FROM vacation_templates WHERE id = ?')->execute([$id]);
    }

    public function colorFor(int $employeeId): string
    {
        return self::COLORS[$employeeId % count(self::COLORS)];
    }
}
