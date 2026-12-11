<?php
/**
 * Напоминания о предстоящем отпуске на e-mail — патч v44.
 *
 * Каждый день скрипт проверяет утверждённые интервалы отпусков (заявка status='approved',
 * интервал status='active', сотрудник active=1) и отправляет сотруднику письмо
 * за N1 дней (по умолчанию 30) и за N2 дней (по умолчанию 10) до начала отпуска.
 *
 * Дни настраиваются в «Настройках» портала (site_settings):
 *   vac_remind_days_1 = 30, vac_remind_days_2 = 10 (значения по умолчанию).
 * Чтобы выключить напоминание — задайте 0 или удалите настройку.
 *
 * Повторы исключены: таблица vacation_reminder_log (UNIQUE interval_id + kind).
 * Если письмо не удалось отправить (SMTP недоступен) — запись в лог не пишется,
 * письмо уйдёт при следующем запуске.
 *
 * Запуск из cron (ежедневно):  php /var/www/html/cron/vacation_reminders.php
 * Проверка без отправки:       php /var/www/html/cron/vacation_reminders.php --dry-run
 * Тестовое письмо на адрес:    php /var/www/html/cron/vacation_reminders.php --test-email=user@krasnadzor.ru
 *
 * Внимание: настройки SMTP берутся так же, как на сайте (сначала site_settings,
 * потом константы config.php). Если пароль SMTP задан только переменной окружения
 * Apache (SetEnv), для крона его нужно продублировать в строке crontab:
 *   SMTP_PASSWORD="..." php /var/www/html/cron/vacation_reminders.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('Запуск только из командной строки (cron).');
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/site_settings.php';
require_once __DIR__ . '/../lib/mail_profiles.php'; // v51
require_once __DIR__ . '/../lib/vacation_mail.php';

date_default_timezone_set('Asia/Krasnoyarsk');

/** Ссылка на модуль в письме (при переходе на https поменять здесь). */
const VAC_PORTAL_URL = 'http://portal.krasnadzor.local/page/kadry/otpuska/';

$argvList = $argv ?? [];
$DRY_RUN = in_array('--dry-run', $argvList, true);
$TEST_EMAIL = '';
foreach ($argvList as $a) {
    if (strpos($a, '--test-email=') === 0) {
        $TEST_EMAIL = trim(substr($a, 13));
    }
}

try {
    $pdo = db('test');
} catch (Throwable $e) {
    fwrite(STDERR, 'БД недоступна: ' . $e->getMessage() . "\n");
    exit(1);
}

/* ---------- Доставка накопленных уведомлений согласования (v49) ---------- */
$flush = vac_flush_notifications($pdo, !$DRY_RUN);
echo 'Очередь писем согласования: отправлено ' . $flush['sent'] . ', ошибок ' . $flush['failed']
    . ', просрочено (старше 14 дней) ' . $flush['expired'] . ', осталось в очереди ' . $flush['remaining']
    . ($DRY_RUN ? ' (dry-run: отправка не выполнялась)' : '') . "\n";

/* ---------- Дни напоминаний ---------- */
$days = [];
foreach ([site_settings_int('vac_remind_days_1', 30), site_settings_int('vac_remind_days_2', 10)] as $d) {
    if ($d > 0) {
        $days[] = $d;
    }
}
$days = array_values(array_unique($days));
sort($days);
if (!$days) {
    echo "Напоминания отключены (настройки vac_remind_days_1/2 не заданы или нулевые).\n";
    exit(0);
}

/* ---------- Утилиты ---------- */

function vac_ru_plural(int $n, string $one, string $few, string $many): string
{
    $m10 = $n % 10;
    $m100 = $n % 100;
    if ($m10 === 1 && $m100 !== 11) {
        return $one;
    }
    if ($m10 >= 2 && $m10 <= 4 && ($m100 < 12 || $m100 > 14)) {
        return $few;
    }
    return $many;
}

function vac_days_word(int $n): string
{
    return $n . ' ' . vac_ru_plural($n, 'день', 'дня', 'дней');
}

function vac_date(string $ymd): string
{
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $ymd);
    return $dt ? $dt->format('d.m.Y') : $ymd;
}

function vac_period(string $start, string $end): string
{
    return $start === $end ? vac_date($start) : 'с ' . vac_date($start) . ' по ' . vac_date($end);
}

function vac_vacation_type(int $unpaid): string
{
    return $unpaid === 1 ? 'без сохранения зарплаты' : 'ежегодный оплачиваемый';
}

/** HTML письма с одним или несколькими интервалами. */
function vac_body_html(string $name, array $items, int $kind, bool $isTest): string
{
    $many = count($items) > 1;
    $rows = '';
    foreach ($items as $i => $row) {
        $label = $many ? 'Отпуск №' . ($i + 1) . ' — ' : '';
        $rows .= '<tr>'
            . '<td style="padding:8px 12px;border:1px solid #d5dbea;color:#555;">' . $label . 'период</td>'
            . '<td style="padding:8px 12px;border:1px solid #d5dbea;"><strong>' . vac_period((string)$row['start_date'], (string)$row['end_date']) . '</strong></td>'
            . '</tr>'
            . '<tr>'
            . '<td style="padding:8px 12px;border:1px solid #d5dbea;color:#555;">' . $label . 'длительность</td>'
            . '<td style="padding:8px 12px;border:1px solid #d5dbea;">' . vac_days_word((int)$row['days']) . '</td>'
            . '</tr>'
            . '<tr>'
            . '<td style="padding:8px 12px;border:1px solid #d5dbea;color:#555;">' . $label . 'вид отпуска</td>'
            . '<td style="padding:8px 12px;border:1px solid #d5dbea;">' . vac_vacation_type((int)$row['unpaid']) . '</td>'
            . '</tr>';
    }

    $html = '<div style="font-family:Arial,Helvetica,sans-serif;color:#222;">';
    $html .= '<h2 style="margin:0 0 12px;">Уважаемый(ая) ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '!</h2>';
    $html .= '<p>Напоминаем, что ваш' . ($many ? 'и отпуска начнутся' : ' отпуск начнётся')
        . ' <strong>через ' . vac_days_word($kind) . '</strong>:</p>';
    $html .= '<table border="0" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">' . $rows . '</table>';
    $html .= '<p style="margin-top:12px;">Если отпуск необходимо перенести — заявление подаётся '
        . '<strong>не позднее чем за 14 дней до его начала</strong>, иначе оплата отпускных не будет произведена до начала отпуска.</p>';
    $html .= '<p><a href="' . VAC_PORTAL_URL . '">Открыть «График отпусков» на портале</a></p>';
    if ($isTest) {
        $html .= '<p><em>Это тестовое письмо — в журнал отправок оно не записывается.</em></p>';
    }
    $html .= '<p style="color:#777;"><small>Это автоматическое уведомление портала «База знаний». Отвечать на письмо не нужно.</small></p>';
    $html .= '</div>';

    return $html;
}

/** Отправка письма через PHPMailer и настройки почты портала (v42). */
function vac_send(array $smtp, string $to, string $toName, string $subject, string $html): bool
{
    require_once __DIR__ . '/../PHPMailer-master/src/Exception.php';
    require_once __DIR__ . '/../PHPMailer-master/src/PHPMailer.php';
    require_once __DIR__ . '/../PHPMailer-master/src/SMTP.php';

    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = $smtp['host'];
        $mail->SMTPAuth   = true;
        $mail->Username   = $smtp['user'];
        $mail->Password   = $smtp['password'];
        $mail->SMTPSecure = $smtp['secure'];
        $mail->Port       = (int)$smtp['port'];
        $mail->setFrom($smtp['from'], $smtp['from_name']);
        $mail->addAddress($to, $toName);
        $mail->CharSet = 'UTF-8';
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $html;
        $mail->AltBody = trim(strip_tags(preg_replace('/<(br|\/p)[^>]*>/i', "\n", $html)));
        return (bool)$mail->send();
    } catch (Throwable $e) {
        error_log('vacation_reminders: ошибка отправки на ' . $to . ': ' . $mail->ErrorInfo);
        return false;
    }
}

$today = new DateTimeImmutable('today', new DateTimeZone('Asia/Krasnoyarsk'));

/* ---------- Тестовое письмо ---------- */
if ($TEST_EMAIL !== '') {
    $stmt = $pdo->prepare(
        "SELECT vi.id, vi.start_date, vi.end_date, vi.days, vi.unpaid, e.full_name, e.email
         FROM vacation_intervals vi
         JOIN vacation_requests vr ON vr.id = vi.request_id
         JOIN vacation_employees e ON e.id = vr.employee_id
         WHERE vi.status = 'active' AND vr.status = 'approved' AND e.active = 1 AND vi.start_date >= ?
         ORDER BY vi.start_date LIMIT 1"
    );
    $stmt->execute([$today->format('Y-m-d')]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    $smtp = mail_profile('vacation'); // v51: профиль «Графика отпусков»
    if ($row) {
        $html = vac_body_html($row['full_name'], [$row], 30, true);
        $subject = '[ТЕСТ] Ваш отпуск начнётся через 30 дней — ' . vac_date((string)$row['start_date']);
    } else {
        $html = '<div style="font-family:Arial,Helvetica,sans-serif;color:#222;">'
            . '<p>Тестовая рассылка напоминаний об отпуске работает. Сейчас в базе нет утверждённых будущих отпусков — '
            . 'после их появления письма будут приходить за '
            . vac_days_word((int)$days[0]) . ' и за ' . vac_days_word((int)$days[count($days) - 1]) . ' дня до начала отпуска.</p>'
            . '</div>';
        $subject = '[ТЕСТ] Напоминания об отпуске настроены';
    }

    $ok = vac_send($smtp, $TEST_EMAIL, $TEST_EMAIL, $subject, $html);
    echo $ok ? 'Тестовое письмо отправлено на ' . $TEST_EMAIL . "\n" : 'Ошибка отправки тестового письма (см. лог).' . "\n";
    exit($ok ? 0 : 1);
}

/* ---------- Основной режим: интервалы под напоминания ---------- */
$targets = []; // дата начала => kind («за сколько дней»)
foreach ($days as $d) {
    $targets[$today->modify('+' . $d . ' day')->format('Y-m-d')] = (string)$d;
}

$ph = implode(',', array_fill(0, count($targets), '?'));
$stmt = $pdo->prepare(
    "SELECT vi.id, vi.start_date, vi.end_date, vi.days, vi.unpaid, e.full_name, e.email
     FROM vacation_intervals vi
     JOIN vacation_requests vr ON vr.id = vi.request_id
     JOIN vacation_employees e ON e.id = vr.employee_id
     WHERE vi.status = 'active' AND vr.status = 'approved' AND e.active = 1
       AND e.email <> '' AND vi.start_date IN ($ph)
     ORDER BY e.full_name, vi.start_date"
);
$stmt->execute(array_keys($targets));
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (!$rows) {
    echo "Подходящих интервалов нет.\n";
    exit(0);
}

/* Убираем уже отправленные напоминания */
$ids = array_map('intval', array_column($rows, 'id'));
$ph = implode(',', array_fill(0, count($ids), '?'));
$stmt = $pdo->prepare("SELECT interval_id, kind FROM vacation_reminder_log WHERE interval_id IN ($ph)");
$stmt->execute($ids);
$already = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $l) {
    $already[$l['kind'] . ':' . (int)$l['interval_id']] = true;
}

/* Группировка: один адрес + один kind = одно письмо со всеми периодами */
$groups = [];
foreach ($rows as $row) {
    $kind = $targets[(string)$row['start_date']];
    if (isset($already[$kind . ':' . (int)$row['id']])) {
        continue;
    }
    $key = mb_strtolower(trim((string)$row['email'])) . '|' . $kind;
    if (!isset($groups[$key])) {
        $groups[$key] = [
            'email' => trim((string)$row['email']),
            'name'  => $row['full_name'],
            'kind'  => (int)$kind,
            'items' => [],
        ];
    }
    $groups[$key]['items'][] = $row;
}

if (!$groups) {
    echo "Все напоминания уже отправлены.\n";
    exit(0);
}

$smtp = mail_profile('vacation'); // v51: профиль «Графика отпусков»
$okCount = 0;
$failCount = 0;
$insertLog = $pdo->prepare('INSERT INTO vacation_reminder_log (interval_id, kind) VALUES (?, ?)');

foreach ($groups as $g) {
    $first = $g['items'][0]['start_date'];
    if (count($g['items']) === 1) {
        $subject = 'Ваш отпуск начнётся через ' . vac_days_word($g['kind']) . ' — ' . vac_date((string)$first);
    } else {
        $subject = 'Ваши отпуска начнутся через ' . vac_days_word($g['kind']) . ' — ' . vac_date((string)$first) . ' и др.';
    }
    $html = vac_body_html((string)$g['name'], $g['items'], $g['kind'], false);

    if ($DRY_RUN) {
        echo '[dry-run] ' . $g['email'] . ' — ' . $subject . "\n";
        continue;
    }

    if (vac_send($smtp, $g['email'], (string)$g['name'], $subject, $html)) {
        $okCount++;
        foreach ($g['items'] as $row) {
            $insertLog->execute([(int)$row['id'], (string)$g['kind']]);
        }
    } else {
        $failCount++;
    }
}

echo date('Y-m-d H:i:s') . ' — отправлено писем: ' . $okCount . ', ошибок: ' . $failCount . "\n";
