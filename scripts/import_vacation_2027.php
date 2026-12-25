<?php
/**
 * v74: разовый импорт графика отпусков 2027 из файла Т-7 («ГРАФИК ОТПУСКОВ на 2027»).
 *
 * Что делает:
 *   1) сверяет сотрудников файла с vacation_employees по логину (данные — в
 *      scripts/data/*.csv; если файлов нет, скрипт сам скачивает их с Яндекс
 *      Диска по токену /etc/baza/yd_token — персональные данные в git не коммитятся);
 *   2) создаёт/заменяет draft-заявки и интервалы года 2027: существующие активные
 *      интервалы 2027 (is_unpaid = 0) помечаются status='replaced', заявка
 *      возвращается в draft с пояснением; заявки «без содержания» не затрагиваются;
 *   3) обновляет личные лимиты 2027 по правилу согласованности: если CSV-лимит
 *      равен сумме периодов — берётся CSV; иначе если «всего дней» файла равен
 *      сумме периодов — берётся файл; при расхождении лимит не меняется
 *      (случай попадает в отчёт);
 *   4) по умолчанию работает в сухом режиме: ничего не меняет, печатает отчёт.
 *
 * Запуск на сервере:
 *   sudo php /opt/baza1-src/scripts/import_vacation_2027.php            # dry-run
 *   sudo php /opt/baza1-src/scripts/import_vacation_2027.php --apply    # применить
 *
 * Повторный запуск безопасен: если данные уже внесены — «без изменений».
 * Отчёт сохраняется в scripts/data/import_2027_report_<дата>.txt.
 */

declare(strict_types=1);

const IMPORT_YEAR = 2027;
const DATA_DIR = __DIR__ . '/data';
const DISK_TOKEN_FILE = '/etc/baza/yd_token';
const DISK_FILES = [
    'employees_183.csv' => 'Алиса-канал/vacation-2027/employees_183.csv',
    'periods_492.csv'   => 'Алиса-канал/vacation-2027/periods_492.csv',
];

$sitePath = $argv[1] ?? '/var/www/html';
$apply = in_array('--apply', $argv, true);

if (!is_file($sitePath . '/config.php')) {
    fwrite(STDERR, "Не найден config.php в \"{$sitePath}\". Укажите путь к сайту аргументом.\n");
    exit(1);
}
require_once $sitePath . '/config.php';
/** @var PDO $pdo */
$pdo = db('test');

$out = [];
function out(string $s = ''): void
{
    echo $s . PHP_EOL;
    $GLOBALS['out'][] = $s;
}
function saveReport(): void
{
    $file = DATA_DIR . '/import_2027_report_' . date('Y-m-d_H-i') . '.txt';
    @file_put_contents($file, implode("\n", $GLOBALS['out']) . "\n");
    echo "Отчёт сохранён: {$file}" . PHP_EOL;
}

/** Скачивание файла с Яндекс Диска через токен сервера (только если файла ещё нет). */
function ensureDataFile(string $diskPath, string $dest): void
{
    if (is_file($dest)) {
        return;
    }
    if (!is_dir(DATA_DIR)) {
        @mkdir(DATA_DIR, 0775, true);
    }
    $token = trim((string)@file_get_contents(DISK_TOKEN_FILE));
    if ($token === '') {
        throw new RuntimeException(
            "Файл данных не найден: {$dest}\n" .
            "и токен Диска недоступен ({" . DISK_TOKEN_FILE . "}).\n" .
            "Скачайте файл вручную с Диска (disk:/{$diskPath}) и положите в {$dest}."
        );
    }
    $api = 'https://cloud-api.yandex.net/v1/disk/resources/download?path='
        . rawurlencode('disk:/' . $diskPath);
    $ctx = stream_context_create(['http' => [
        'method' => 'GET',
        'header' => "Authorization: OAuth {$token}\r\n",
        'timeout' => 30,
    ]]);
    $raw = @file_get_contents($api, false, $ctx);
    if ($raw === false) {
        throw new RuntimeException("Не удалось запросить ссылку скачивания для disk:/{$diskPath}.");
    }
    $json = json_decode($raw, true);
    $href = $json['href'] ?? '';
    if ($href === '') {
        throw new RuntimeException("Диск не вернул ссылку для disk:/{$diskPath}: " . $raw);
    }
    $body = @file_get_contents($href);
    if ($body === false || @file_put_contents($dest, $body) === false) {
        throw new RuntimeException("Не удалось скачать disk:/{$diskPath} в {$dest}.");
    }
    @chmod($dest, 0600);
}

/* ---------- Загрузка данных ---------- */

out('=== Импорт графика отпусков 2027 (v74) — ' . ($apply ? 'ПРИМЕНЕНИЕ (--apply)' : 'DRY-RUN, изменений не будет') . ' ===');
out();

foreach (DISK_FILES as $name => $diskPath) {
    ensureDataFile($diskPath, DATA_DIR . '/' . $name);
}

/** CSV с разделителем ';' и снятием BOM. */
function readCsv(string $file): array
{
    $raw = (string)file_get_contents($file);
    if (substr($raw, 0, 3) === "\xEF\xBB\xBF") {
        $raw = substr($raw, 3);
    }
    $lines = preg_split('/\R/u', $raw) ?: [];
    $rows = [];
    foreach ($lines as $line) {
        if (trim($line) === '') {
            continue;
        }
        $rows[] = str_getcsv($line, ';');
    }
    if (!$rows) {
        throw new RuntimeException("Пустой CSV: {$file}");
    }
    $head = array_map('trim', array_shift($rows));
    $out = [];
    foreach ($rows as $r) {
        $row = [];
        foreach ($head as $i => $key) {
            $row[$key] = isset($r[$i]) ? trim((string)$r[$i]) : '';
        }
        $hasData = false;
        foreach ($row as $v) {
            if ($v !== '') {
                $hasData = true;
                break;
            }
        }
        if ($hasData) {
            $out[] = $row;
        }
    }
    return $out;
}

$empRows = readCsv(DATA_DIR . '/employees_183.csv');
$perRows = readCsv(DATA_DIR . '/periods_492.csv');
out("Файл: сотрудников " . count($empRows) . ", периодов " . count($perRows) . ".");
out();

/** Нормализация ФИО для сверки: пробелы, регистр, ё→е. */
function fnorm(string $s): string
{
    $s = preg_replace('/\s+/u', ' ', trim($s)) ?? '';
    return mb_strtolower(str_replace('ё', 'е', $s), 'UTF-8');
}

/** Известные расхождения ФИО «в файле → в системе» (опечатки файла) — без warn. */
$knownFio = [
    'белов андрей петрович',
    'ильиных алина сергеевна',
    'карпов сергею юрьевич',
    'шелковникова светлана игоревна',
    'пищиков олег влдимирович',
    'иванова ксения павловна',
];

$periodsByFio = [];
$markVCount = 0;
foreach ($perRows as $p) {
    $days = ($p['days'] !== '') ? (int)$p['days'] : 0;
    if ($days <= 0) {
        out("[WARN] Период без дней: строка листа " . $p['src_row'] . ", " . $p['fio'] . " — пропущен.");
        continue;
    }
    $periodsByFio[$p['fio']][] = [
        'start' => $p['start'],
        'end'   => $p['end'],
        'days'  => $days,
        'v'     => ($p['mark_v'] === '1'),
        'note'  => $p['note'],
    ];
    if ($p['mark_v'] === '1') {
        $markVCount++;
    }
}
out("Периодов с данными: " . count($periodsByFio) . " (групп), всего дней: "
    . array_sum(array_map(function ($ps) {
        return array_sum(array_column($ps, 'days'));
    }, $periodsByFio)) . ".");
out("Периодов с пометкой (В): {$markVCount} — смысл пометки не подтверждён, сохраняется в комментарий интервала.");
out();

/* ---------- Сверка с БД и план ---------- */

$stats = ['new' => 0, 'repl' => 0, 'same' => 0, 'skip' => 0,
          'limit_set' => 0, 'limit_change' => 0, 'limit_conflict' => 0];
$reportLines = [];
$plan = [];   // действия для --apply

$yearRow = null;
$stmt = $pdo->prepare('SELECT * FROM vacation_year_settings WHERE year = ?');
$stmt->execute([IMPORT_YEAR]);
$yearRow = $stmt->fetch();
if ($yearRow) {
    out("Год " . IMPORT_YEAR . " в настройках: есть (окно сбора: " . (int)$yearRow['collect_open']
        . ", актуальный: " . (int)$yearRow['is_current'] . ", default_limit: " . (int)$yearRow['default_limit'] . ").");
    if ((int)$yearRow['is_current'] !== 1) {
        out("  ВНИМАНИЕ: год " . IMPORT_YEAR . " не актуальный — сотрудники видят и правят график только в актуальном году. После импорта переключите год в админке.");
    }
} else {
    out("Год " . IMPORT_YEAR . " в настройках: НЕТ — будет создан по правилу «Создать год» (дедлайны пустые, окно закрыто, личные лимиты копируются из актуального года).");
}
out();

$stmt = $pdo->prepare('SELECT employee_id, personal_limit FROM vacation_personal_limits WHERE year = ?');
$stmt->execute([IMPORT_YEAR]);
$currentLimits = [];
foreach ($stmt->fetchAll() as $r) {
    $currentLimits[(int)$r['employee_id']] = ($r['personal_limit'] === null) ? null : (int)$r['personal_limit'];
}
$defaultLimit = $yearRow ? (int)$yearRow['default_limit'] : 28;

foreach ($empRows as $e) {
    $fio = $e['fio'];
    $login = $e['login'];
    $sumDays = (int)$e['sum_days'];
    $full = ($e['full'] !== '') ? (int)$e['full'] : null;
    $csvLimit = ($e['csv_limit'] !== '' && preg_match('/^\d+$/', $e['csv_limit'])) ? (int)$e['csv_limit'] : null;

    if ($login === '') {
        $stats['skip']++;
        $reportLines[] = sprintf('[SKIP] %s — нет учётной записи (логин не указан); импорт невозможен, проверить вручную.', $fio);
        continue;
    }
    $stmt = $pdo->prepare('SELECT id, full_name, active FROM vacation_employees WHERE login = ?');
    $stmt->execute([$login]);
    $emp = $stmt->fetch();
    if (!$emp) {
        $stats['skip']++;
        $reportLines[] = sprintf('[SKIP] %s — логин "%s" не найден в vacation_employees.', $fio, $login);
        continue;
    }
    $empId = (int)$emp['id'];
    $dbFio = fnorm((string)$emp['full_name']);
    if ($dbFio !== fnorm($fio) && !in_array(fnorm($fio), $knownFio, true)) {
        $reportLines[] = sprintf('[WARN] %s — ФИО в системе: "%s" (в графике: "%s").', $fio, $emp['full_name'], $fio);
    }
    if ((int)$emp['active'] !== 1) {
        $reportLines[] = sprintf('[WARN] %s — учётная запись неактивна (active=0), данные всё равно будут внесены.', $fio);
    }

    // ---- Лимит ----
    $candidate = null;
    if ($csvLimit !== null && $csvLimit === $sumDays) {
        $candidate = $csvLimit;
    } elseif ($full !== null && $full === $sumDays) {
        $candidate = $full;
    }
    if ($candidate === null) {
        $stats['limit_conflict']++;
        $reportLines[] = sprintf(
            '[LIM!] %s — лимит не меняется: график в файле "%s" (сумма периодов %d), CSV-лимит %s — расхождение требует решения.',
            $fio,
            $e['total_raw'],
            $sumDays,
            ($csvLimit === null ? '—' : (string)$csvLimit)
        );
    } else {
        $cur = array_key_exists($empId, $currentLimits) ? $currentLimits[$empId] : null;
        if ($cur === $candidate) {
            // без изменений
        } elseif ($cur === null) {
            $stats['limit_set']++;
            $reportLines[] = sprintf('[LIM+] %s — личный лимит не был задан, будет установлен %d.', $fio, $candidate);
            $plan[] = ['action' => 'limit_set', 'emp_id' => $empId, 'fio' => $fio, 'limit' => $candidate, 'old' => null];
        } else {
            $stats['limit_change']++;
            $reportLines[] = sprintf('[LIM~] %s — личный лимит %d → %d.', $fio, $cur, $candidate);
            $plan[] = ['action' => 'limit_set', 'emp_id' => $empId, 'fio' => $fio, 'limit' => $candidate, 'old' => $cur];
        }
        if ($sumDays > $candidate) {
            $reportLines[] = sprintf('[WARN] %s — сумма периодов %d больше личного лимита %d: проверьте вручную.', $fio, $sumDays, $candidate);
        }
    }

    // ---- Заявка и интервалы ----
    $stmt = $pdo->prepare('SELECT id, status FROM vacation_requests WHERE employee_id = ? AND year = ? AND is_unpaid = 0');
    $stmt->execute([$empId, IMPORT_YEAR]);
    $req = $stmt->fetch();

    $target = $periodsByFio[$fio] ?? [];
    $sig = array_map(function ($p) {
        return $p['start'] . '|' . $p['end'] . '|' . $p['days'];
    }, $target);
    sort($sig);

    if (!$req) {
        $stats['new']++;
        $reportLines[] = sprintf('[NEW ] %s — заявка создана (draft), интервалов %d, дней %d.', $fio, count($target), $sumDays);
        $plan[] = ['action' => 'new_request', 'emp_id' => $empId, 'fio' => $fio, 'intervals' => $target];
    } else {
        $reqId = (int)$req['id'];
        $stmt = $pdo->prepare("SELECT start_date, end_date, days, is_transfer FROM vacation_intervals WHERE request_id = ? AND status = 'active'");
        $stmt->execute([$reqId]);
        $existing = $stmt->fetchAll();
        $exSig = array_map(function ($iv) {
            return substr((string)$iv['start_date'], 0, 10) . '|' . substr((string)$iv['end_date'], 0, 10) . '|' . (int)$iv['days'];
        }, $existing);
        sort($exSig);
        if ($exSig === $sig) {
            $stats['same']++;
            $reportLines[] = sprintf('[SAME] %s — данные уже внесены, без изменений.', $fio);
        } else {
            $stats['repl']++;
            $transferCount = 0;
            foreach ($existing as $iv) {
                if ((int)$iv['is_transfer'] === 1) {
                    $transferCount++;
                }
            }
            $extra = ($req['status'] !== 'draft') ? sprintf(' (заявка была "%s" — сбрасывается в draft)', $req['status']) : '';
            $transferNote = $transferCount > 0 ? sprintf(', в том числе запросов на перенос %d', $transferCount) : '';
            $reportLines[] = sprintf('[REPL] %s — интервалы заменяются данными файла: %d → %d периодов%s%s.',
                $fio, count($existing), count($target), $transferNote, $extra);
            $plan[] = ['action' => 'replace', 'emp_id' => $empId, 'fio' => $fio, 'request_id' => $reqId, 'intervals' => $target];
        }
    }
}

/* ---------- Сводка и применение ---------- */

out();
out('--- Сводка ---');
out(sprintf('Заявок будет создано: %d', $stats['new']));
out(sprintf('Заявок с заменой интервалов: %d', $stats['repl']));
out(sprintf('Сотрудников уже внесено (без изменений): %d', $stats['same']));
out(sprintf('Пропущено без учётной записи: %d', $stats['skip']));
out(sprintf('Лимитов установлено/изменено: %d (задано: %d, изменено: %d), не изменено из-за расхождений: %d',
    $stats['limit_set'] + $stats['limit_change'], $stats['limit_set'], $stats['limit_change'], $stats['limit_conflict']));
if ($reportLines) {
    out();
    out('--- Детали ---');
    foreach ($reportLines as $line) {
        out($line);
    }
}
out();
out('Пометки: (В) у периода — смысл не подтверждён, комментарий интервала: «в графике помечено (В)»; надбавки не переносятся (в файле данных нет).');
out('Заявки «без сохранения зарплаты» (is_unpaid=1) не затрагиваются.');

if (!$apply) {
    out();
    out('DRY-RUN завершён: ничего не изменено. Для применения запустите: sudo php ' . $argv[0] . ' --apply');
    saveReport();
    exit(0);
}

if (!$plan) {
    out();
    out('Нечего применять: все данные уже внесены.');
    saveReport();
    exit(0);
}

out();
out('--- Применение ---');
$pdo->beginTransaction();
try {
    // 1) Год 2027, если нет — создать (логика createYear из vacation_repository).
    if (!$yearRow) {
        $stmt = $pdo->query('SELECT * FROM vacation_year_settings WHERE is_current = 1 ORDER BY year DESC LIMIT 1');
        $curYear = $stmt->fetch();
        $pdo->prepare(
            'INSERT INTO vacation_year_settings
                (year, default_limit, collect_deadline, sign_deadline, remind_days, collect_open, is_current)
             VALUES (?, ?, NULL, NULL, ?, 0, 0)'
        )->execute([
            IMPORT_YEAR,
            (int)($curYear['default_limit'] ?? 28),
            (int)($curYear['remind_days'] ?? 30),
        ]);
        $pdo->prepare(
            'INSERT INTO vacation_personal_limits (employee_id, year, personal_limit)
             SELECT employee_id, ?, personal_limit FROM vacation_personal_limits
             WHERE year = (SELECT mx FROM (SELECT MAX(year) AS mx FROM vacation_year_settings WHERE is_current = 1) t)'
        )->execute([IMPORT_YEAR]);
        // после копирования пересчитываем «текущие» лимиты по правилу
        $stmt = $pdo->prepare('SELECT employee_id, personal_limit FROM vacation_personal_limits WHERE year = ?');
        $stmt->execute([IMPORT_YEAR]);
        $currentLimits = [];
        foreach ($stmt->fetchAll() as $r) {
            $currentLimits[(int)$r['employee_id']] = ($r['personal_limit'] === null) ? null : (int)$r['personal_limit'];
        }
        out('Год ' . IMPORT_YEAR . ' создан.');
    }

    $limitApplied = 0;
    $requestsCreated = 0;
    $intervalsAdded = 0;
    $intervalsReplaced = 0;
    $transferReplaced = 0;
    $flushNotes = [];

    foreach ($plan as $act) {
        if ($act['action'] === 'limit_set') {
            $empId = (int)$act['emp_id'];
            $limit = (int)$act['limit'];
            $old = $act['old'];
            $stmt = $pdo->prepare(
                'SELECT 1 FROM vacation_personal_limits WHERE employee_id = ? AND year = ?'
            );
            $stmt->execute([$empId, IMPORT_YEAR]);
            if ($stmt->fetchColumn() === false) {
                $stmt = $pdo->prepare(
                    'INSERT INTO vacation_personal_limits (employee_id, year, personal_limit) VALUES (?, ?, ?)'
                );
                $stmt->execute([$empId, IMPORT_YEAR, $limit]);
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE vacation_personal_limits SET personal_limit = ? WHERE employee_id = ? AND year = ?'
                );
                $stmt->execute([$limit, $empId, IMPORT_YEAR]);
            }
            $stmt = $pdo->prepare(
                'INSERT INTO vacation_limit_history (employee_id, year, old_limit, new_limit, changed_by, reason)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$empId, IMPORT_YEAR, $old, $limit, 'import_v74',
                'Импорт графика 2027 из файла Т-7 (v74): ' . ($old === null ? 'установлен по сумме периодов' : 'изменён по сверке с файлом')]);
            $limitApplied++;
            continue;
        }

        if ($act['action'] === 'new_request') {
            $stmt = $pdo->prepare(
                "INSERT INTO vacation_requests (employee_id, year, is_unpaid, status)
                 VALUES (?, ?, 0, 'draft')"
            );
            $stmt->execute([(int)$act['emp_id'], IMPORT_YEAR]);
            $reqId = (int)$pdo->lastInsertId();
            $requestsCreated++;
        } else { // replace
            $reqId = (int)$act['request_id'];
            $stmt = $pdo->prepare(
                "UPDATE vacation_intervals SET status = 'replaced'
                 WHERE request_id = ? AND status = 'active'"
            );
            $stmt->execute([$reqId]);
            $intervalsReplaced += (int)$stmt->rowCount();
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM vacation_intervals WHERE request_id = ? AND status = 'replaced' AND is_transfer = 1"
            );
            $stmt->execute([$reqId]);
            $transferReplaced += (int)$stmt->fetchColumn();
            $stmt = $pdo->prepare(
                "UPDATE vacation_requests SET status = 'draft', manager_comment = NULL, reviewed_by = NULL, reviewed_at = NULL,
                    submitted_at = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?"
            );
            $stmt->execute([$reqId]);
        }

        foreach ($act['intervals'] as $p) {
            $comment = '';
            if (!empty($p['note'])) {
                $comment = $p['note'];
            } elseif (!empty($p['v'])) {
                $comment = 'в графике помечено (В)';
            }
            $stmt = $pdo->prepare(
                "INSERT INTO vacation_intervals
                    (request_id, start_date, end_date, days, bonus_requested, employee_comment, is_transfer, unpaid, status)
                 VALUES (?, ?, ?, ?, 0, ?, 0, 0, 'active')"
            );
            $stmt->execute([$reqId, $p['start'], $p['end'], (int)$p['days'], $comment]);
            $intervalsAdded++;
            if (!empty($p['note'])) {
                $flushNotes[] = sprintf('%s, период %s–%s: %s', $act['fio'], $p['start'], $p['end'], $p['note']);
            }
        }
    }

    $pdo->commit();
} catch (Throwable $ex) {
    $pdo->rollBack();
    out('ОШИБКА: изменения отменены (rollback). ' . $ex->getMessage());
    saveReport();
    exit(1);
}

out(sprintf('Заявок создано: %d.', $requestsCreated));
out(sprintf('Интервалов добавлено: %d.', $intervalsAdded));
out(sprintf('Интервалов заменено: %d (из них запросов на перенос: %d).', $intervalsReplaced, $transferReplaced));
out(sprintf('Лимитов изменено: %d.', $limitApplied));
if ($flushNotes) {
    out();
    out('Технические правки периодов (фиксируются в комментарии интервала):');
    foreach ($flushNotes as $n) {
        out('  • ' . $n);
    }
}
out();
out('Готово. Проверьте сводный график и годовые лимиты в разделе «График отпусков».');
saveReport();
exit(0);
