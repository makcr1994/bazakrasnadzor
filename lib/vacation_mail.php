<?php
/**
 * Почтовые уведомления согласования «Графика отпусков» — патч v49.
 *
 * Кому и когда приходят письма:
 *  - РУКОВОДИТЕЛЮ ОТДЕЛА (vacation_employees.is_manager = 1, отдел сотрудника,
 *    плюс создатели групп, в которые входит сотрудник) — когда требуется его
 *    решение: заявка подана, период добавлен/заменён/отозван, запрос на перенос;
 *  - СОТРУДНИКУ — когда руководитель утвердил или вернул график (с комментарием),
 *    а также когда ОК подтвердил или вернул перенос;
 *  - ОТВЕТСТВЕННОМУ В ОТДЕЛЕ КАДРОВ (vacation_employees.is_hr = 1; если таких
 *    с e-mail нет — настройка vac_hr_notify_email в site_settings, адреса через
 *    запятую) — когда период утверждён руководителем (информирование) и когда
 *    требуется подтверждение ОК (перенос, отпуск без сохранения зарплаты).
 *
 * Как работает очередь: vac_notify() записывает письмо в vacation_notifications
 * (channel='email', status='queued', payload=json с адресом и текстом) и сразу
 * пробует отправить. Если SMTP недоступен — письмо остаётся в очереди и досылается
 * кроном vacation_reminders.php при следующем запуске (ежедневно 08:15).
 * Повторы прекращаются через 14 дней (status='failed').
 *
 * Списки с плейсхолдером payload (формат v46: json с ключом "to") — только они
 * считаются очередью на отправку; старые записи журнала (payload NULL) не трогаются.
 *
 * SMTP — те же настройки, что на сайте: portal_smtp_config() (v42):
 * сначала site_settings, потом константы config.php.
 */

declare(strict_types=1);

if (!defined('VAC_PORTAL_URL')) {
    define('VAC_PORTAL_URL', 'http://portal.krasnadzor.local/page/kadry/otpuska/');
}

require_once __DIR__ . '/site_settings.php';
require_once __DIR__ . '/mail_profiles.php';

/* ---------- Вспомогательные функции (префикс vacm_ — не пересекаются с кроном) ---------- */

function vacm_ru_plural(int $n, string $one, string $few, string $many): string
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

function vacm_days_word(int $n): string
{
    return $n . ' ' . vacm_ru_plural($n, 'день', 'дня', 'дней');
}

function vacm_date(string $ymd): string
{
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $ymd);
    return $dt ? $dt->format('d.m.Y') : $ymd;
}

function vacm_period(string $start, string $end): string
{
    return $start === $end ? vacm_date($start) : 'с ' . vacm_date($start) . ' по ' . vacm_date($end);
}

function vacm_type_label(array $row): string
{
    if ((int)($row['unpaid'] ?? 0) === 1) {
        return 'без сохранения зарплаты';
    }
    if ((int)($row['is_transfer'] ?? 0) === 1) {
        return 'запрос на перенос согласованного периода';
    }
    $label = 'ежегодный оплачиваемый';
    if ((int)($row['bonus_requested'] ?? 0) === 1) {
        $label .= ' (с надбавкой)';
    }
    return $label;
}

/** Отправка письма через PHPMailer и настройки почты портала (v42). */
function vac_mail_send(string $to, string $toName, string $subject, string $html): bool
{
    require_once __DIR__ . '/../PHPMailer-master/src/Exception.php';
    require_once __DIR__ . '/../PHPMailer-master/src/PHPMailer.php';
    require_once __DIR__ . '/../PHPMailer-master/src/SMTP.php';

    try {
        $smtp = mail_profile('vacation'); // v51: отдельный почтовый профиль «Графика отпусков»
        if ($smtp['host'] === '' || $to === '') {
            return false;
        }
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            error_log('vacation_mail: некорректный адрес получателя: ' . $to);
            return false;
        }
        $toName = str_replace(["\r", "\n"], '', $toName);
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = (string)$smtp['host'];
        $mail->SMTPAuth   = true;
        $mail->Username   = (string)$smtp['user'];
        $mail->Password   = (string)$smtp['password'];
        $mail->SMTPSecure = (string)$smtp['secure'];
        $mail->Port       = (int)$smtp['port'];
        $mail->setFrom((string)$smtp['from'], (string)$smtp['from_name']);
        $mail->addAddress($to, $toName);
        $mail->CharSet = 'UTF-8';
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $html;
        $mail->AltBody = trim(strip_tags(preg_replace('/<(br|\/p)[^>]*>/i', "\n", $html)));
        return (bool)$mail->send();
    } catch (Throwable $e) {
        error_log('vacation_mail: ошибка отправки на ' . $to . ': '
            . (isset($mail) && $mail instanceof \PHPMailer\PHPMailer\PHPMailer ? $mail->ErrorInfo : $e->getMessage()));
        return false;
    }
}

/** Общая вёрстка письма (в стиле напоминаний v44). */
function vac_mail_notification(string $name, string $intro, array $periods, string $note = ''): string
{
    $rows = '';
    foreach ($periods as $row) {
        $rows .= '<tr>'
            . '<td style="padding:8px 12px;border:1px solid #d5dbea;color:#555;">период</td>'
            . '<td style="padding:8px 12px;border:1px solid #d5dbea;"><strong>'
            . vacm_period((string)$row['start_date'], (string)$row['end_date']) . '</strong></td>'
            . '</tr>'
            . '<tr>'
            . '<td style="padding:8px 12px;border:1px solid #d5dbea;color:#555;">длительность</td>'
            . '<td style="padding:8px 12px;border:1px solid #d5dbea;">' . vacm_days_word((int)$row['days']) . '</td>'
            . '</tr>'
            . '<tr>'
            . '<td style="padding:8px 12px;border:1px solid #d5dbea;color:#555;">вид</td>'
            . '<td style="padding:8px 12px;border:1px solid #d5dbea;">' . vacm_type_label($row) . '</td>'
            . '</tr>';
    }

    $html = '<div style="font-family:Arial,Helvetica,sans-serif;color:#222;">';
    if ($name !== '') {
        $html .= '<h2 style="margin:0 0 12px;">Уважаемый(ая) '
            . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '!</h2>';
    }
    $html .= '<p>' . $intro . '</p>';
    if ($rows !== '') {
        $html .= '<table border="0" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">'
            . $rows . '</table>';
    }
    if ($note !== '') {
        $html .= '<p style="margin-top:12px;">' . $note . '</p>';
    }
    $html .= '<p><a href="' . VAC_PORTAL_URL . '">Открыть «График отпусков» на портале</a></p>';
    $html .= '<p style="color:#777;"><small>Это автоматическое уведомление портала «База знаний». Отвечать на письмо не нужно.</small></p>';
    $html .= '</div>';

    return $html;
}

/**
 * Записывает уведомление в журнал и отправляет письмо.
 * Строка журнала появляется всегда (статус sent/queued); адрес хранится в payload.
 * Если адрес пуст — payload не пишется (письмо не назначено), статус остаётся queued.
 */
function vac_notify(PDO $db, ?int $employeeId, string $recipientLogin, string $type, string $subject, string $html, string $to, string $toName): void
{
    $payload = '';
    if ($to !== '') {
        $data = ['to' => $to, 'to_name' => $toName, 'html' => $html];
        $payload = json_encode($data, JSON_UNESCAPED_UNICODE);
        if ($payload === false || strlen($payload) > 60000) {
            // Слишком длинное тело не храним — повторная отправка невозможна только в теории.
            $payload = json_encode(['to' => $to, 'to_name' => $toName, 'html' => '(текст письма опущен)'], JSON_UNESCAPED_UNICODE);
        }
    }
    $db->prepare(
        "INSERT INTO vacation_notifications (employee_id, recipient_login, type, channel, subject, payload)
         VALUES (?, ?, ?, 'email', ?, ?)"
    )->execute([$employeeId, $recipientLogin, $type, $subject, $payload]);
    $id = (int)$db->lastInsertId();
    if ($to !== '' && vac_mail_send($to, $toName, $subject, $html)) {
        vac_mark_notification($db, $id, 'sent');
    }
}

function vac_mark_notification(PDO $db, int $id, string $status): void
{
    $db->prepare("UPDATE vacation_notifications SET status = ? WHERE id = ?")->execute([$status, $id]);
}

/** Очередь: только строки формата v46 (payload c ключом "to"), не старше 14 дней. */
function vac_pending_notifications(PDO $db, int $limit = 50): array
{
    $stmt = $db->prepare(
        "SELECT id, subject, payload FROM vacation_notifications
         WHERE channel = 'email' AND status = 'queued' AND payload IS NOT NULL AND payload <> ''
           AND payload LIKE '%\"to\"%'
           AND created_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)
         ORDER BY id LIMIT ?"
    );
    $stmt->bindValue(1, $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Доставка накопленных уведомлений. Вызывается кроном vacation_reminders.php.
 * $send=false — режим dry-run: только подсчёт, без отправки и без изменений.
 */
function vac_flush_notifications(PDO $db, bool $send = true, int $limit = 50): array
{
    $rows = vac_pending_notifications($db, $limit);
    $sent = 0;
    $failed = 0;
    $skipped = 0;
    foreach ($rows as $row) {
        $payload = json_decode((string)$row['payload'], true);
        if (!is_array($payload) || empty($payload['to'])) {
            vac_mark_notification($db, (int)$row['id'], 'failed');
            $skipped++;
            continue;
        }
        if (!$send) {
            $skipped++;
            continue;
        }
        $ok = vac_mail_send(
            (string)$payload['to'],
            (string)($payload['to_name'] ?? ''),
            (string)$row['subject'],
            (string)($payload['html'] ?? '')
        );
        if ($ok) {
            vac_mark_notification($db, (int)$row['id'], 'sent');
            $sent++;
        } else {
            $failed++;
        }
    }

    $expired = 0;
    if ($send) {
        $stmt = $db->query(
            "UPDATE vacation_notifications SET status = 'failed'
             WHERE channel = 'email' AND status = 'queued' AND payload IS NOT NULL AND payload <> ''
               AND created_at < DATE_SUB(NOW(), INTERVAL 14 DAY)"
        );
        $expired = (int)$stmt->rowCount();
    }

    $stmt2 = $db->query(
        "SELECT COUNT(*) FROM vacation_notifications
         WHERE channel = 'email' AND status = 'queued' AND payload IS NOT NULL AND payload <> ''
           AND payload LIKE '%\"to\"%'"
    );
    $remaining = (int)$stmt2->fetchColumn();

    return ['sent' => $sent, 'failed' => $failed, 'skipped' => $skipped, 'expired' => $expired, 'remaining' => $remaining];
}

/** Руководители для сотрудника: одноимённый отдел + создатели его групп. */
function vac_manager_recipients(PDO $db, string $department, int $employeeId): array
{
    $rows = [];
    if ($department !== '') {
        $stmt = $db->prepare(
            "SELECT login, full_name, email FROM vacation_employees
             WHERE is_manager = 1 AND active = 1 AND email <> '' AND department = ?"
        );
        $stmt->execute([$department]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    $stmt2 = $db->prepare(
        "SELECT e.login, e.full_name, e.email FROM vacation_employees e
         WHERE e.is_manager = 1 AND e.active = 1 AND e.email <> ''
           AND e.login IN (
               SELECT vg.created_by FROM vacation_groups vg
               JOIN vacation_group_members vgm ON vgm.group_id = vg.id
               WHERE vgm.employee_id = ?)"
    );
    $stmt2->execute([$employeeId]);
    $seen = [];
    foreach ($rows as $r) {
        $seen[mb_strtolower(trim((string)$r['email']))] = true;
    }
    foreach ($stmt2->fetchAll(PDO::FETCH_ASSOC) as $r2) {
        $key = mb_strtolower(trim((string)$r2['email']));
        if (!isset($seen[$key])) {
            $seen[$key] = true;
            $rows[] = $r2;
        }
    }
    return $rows;
}

/** Ответственные в отделе кадров: is_hr=1, если их нет — настройка vac_hr_notify_email. */
function vac_hr_recipients(PDO $db): array
{
    $rows = $db->query(
        "SELECT login, full_name, email FROM vacation_employees
         WHERE is_hr = 1 AND active = 1 AND email <> ''"
    )->fetchAll(PDO::FETCH_ASSOC);
    if ($rows) {
        return $rows;
    }
    $fallback = trim((string)portal_setting('vac_hr_notify_email', ''));
    if ($fallback === '') {
        return [];
    }
    $out = [];
    foreach (explode(',', $fallback) as $addr) {
        $addr = trim($addr);
        if ($addr !== '') {
            $out[] = ['login' => '', 'full_name' => 'Ответственный в отделе кадров', 'email' => $addr];
        }
    }
    return $out;
}
