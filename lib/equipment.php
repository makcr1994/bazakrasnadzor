<?php
/**
 * Общая логика раздела «Выдача оборудования» — патч v46.
 *
 * База данных — отдельная база `equipment` (ключ db('equipment') в config.php,
 * заводится вручную — см. docs/equipment_db_setup.md). Справочник сотрудников —
 * единый справочник doc-akt (патч v40, lib/employees.php): логин, ФИО, e-mail,
 * отдел. Его использует и «График отпусков».
 *
 * Письма — SMTP-механизм v42: сначала настройки «Настроек портала»
 * (site_settings), затем константы config.php. PHPMailer — как в v44.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config.php';

/* Ссылка для писем (как const в v44). При переходе на https поменять здесь. */
if (!defined('EQUIPMENT_PORTAL_URL')) {
    define('EQUIPMENT_PORTAL_URL', 'http://portal.krasnadzor.local/page/equipment/index.php');
}

/* ---------------- Статусы ---------------- */

function equipment_status_name(string $status): string
{
    switch ($status) {
        case 'pending':   return 'Ожидает подтверждения';
        case 'confirmed': return 'Подтверждено';
        case 'rejected':  return 'Отклонено';
        case 'returned':  return 'Возвращено';
    }
    return $status;
}

/* «Активная» выдача — единица числится выданной */
function equipment_status_sql_active(): string
{
    return "('pending','confirmed')";
}

function equipment_pdo(): PDO
{
    try {
        return db('equipment');
    } catch (PDOException $e) {
        throw new RuntimeException(
            'База оборудования недоступна. Проверьте блок «equipment» в config.php и права пользователя БД.'
        );
    }
}

/* ---------------- Пользователи ---------------- */

function equipment_admin(): bool
{
    return function_exists('is_admin') ? is_admin() : false;
}

/** Приводит логин к единому виду: домен-префикс и @-суффикс отбрасываются. */
function eq_norm_login(string $login): string
{
    $login = trim($login);
    if (strpos($login, '\\') !== false) {
        $parts = explode('\\', $login);
        $login = trim(end($parts));
    }
    $at = strpos($login, '@');
    if ($at !== false) {
        $login = trim(substr($login, 0, $at));
    }
    return mb_strtolower($login, 'UTF-8');
}

/** Сотрудник из справочника по логину; если точного совпадения нет — сравниваем в нормализованном виде. */
function equipment_employee_by_login(string $login): ?array
{
    if (!function_exists('directory_employee_by_login')) {
        require_once __DIR__ . '/employees.php';
    }
    try {
        $emp = directory_employee_by_login($login);
        if ($emp) {
            return $emp;
        }
    } catch (Throwable $e) {
        $emp = null;
    }
    $norm = eq_norm_login($login);
    foreach (equipment_employees() as $e) {
        if ((string)($e['login'] ?? '') !== '' && eq_norm_login((string)$e['login']) === $norm) {
            return $e;
        }
        $mail = eq_mail_local((string)($e['email'] ?? ''));
        if ($mail !== '' && $mail === $norm) {
            return $e;
        }
    }
    return null;
}

/** Локальная часть e-mail в нижнем регистре (до @). */
function eq_mail_local(string $email): string
{
    $email = trim($email);
    $at = strpos($email, '@');
    if ($at === false) {
        return '';
    }
    return mb_strtolower(trim(substr($email, 0, $at)), 'UTF-8');
}

/** Индекс справочника: нормализованный логин => локальная часть e-mail. */
function equipment_directory_mail_index(): array
{
    static $index = null;
    if ($index !== null) {
        return $index;
    }
    $index = [];
    foreach (equipment_employees() as $e) {
        $login = (string)($e['login'] ?? '');
        $mail = eq_mail_local((string)($e['email'] ?? ''));
        if ($login === '' || $mail === '') {
            continue;
        }
        $index[eq_norm_login($login)] = $mail;
    }
    return $index;
}

/** Ключи личности из записи выдачи: нормализованный логин и локальная часть e-mail справочника. */
function eq_issue_identity_keys(array $issue): array
{
    $index = equipment_directory_mail_index();
    $normLogin = eq_norm_login((string)($issue['employee_login'] ?? ''));
    $keys = [$normLogin];
    if (isset($index[$normLogin]) && $index[$normLogin] !== '') {
        $keys[] = $index[$normLogin];
    }
    return $keys;
}

/** Нечёткие варианты ключа: «savkov-mv» -> «savkov» (до дефиса) и «savkovmv» (без дефисов). */
function eq_key_variants(string $key): array
{
    $out = [];
    $pos = strpos($key, '-');
    if ($pos > 0) {
        $out[] = substr($key, 0, $pos);
    }
    $dashless = str_replace('-', '', $key);
    if ($dashless !== $key && $dashless !== '') {
        $out[] = $dashless;
    }
    return $out;
}

/** Совпадает ли выдача с текущим пользователем: логин сессии или его e-mail из kerberos/ldap. */
function eq_issue_is_mine(array $issue, string $currentLogin, string $currentEmail = ''): bool
{
    $mine = [eq_norm_login($currentLogin)];
    $mailLocal = eq_mail_local($currentEmail);
    if ($mailLocal !== '') {
        $mine[] = $mailLocal;
    }
    $issueKeys = eq_issue_identity_keys($issue);
    foreach ($mine as $k) {
        if (in_array($k, $issueKeys, true)) {
            return true;
        }
    }
    /* Нечёткое сопоставление: вариант должен быть уникален в справочнике,
       чтобы выдача не «перетекла» на однофамильца. */
    $dirIndex = equipment_directory_mail_index();
    if (count($dirIndex) === 0) {
        return false;
    }
    $counts = [];
    foreach ($dirIndex as $mailLocalOfRow) {
        foreach (array_unique(eq_key_variants($mailLocalOfRow)) as $v) {
            $counts[$v] = ($counts[$v] ?? 0) + 1;
        }
    }
    foreach ($mine as $sk) {
        foreach (eq_key_variants($sk) as $v) {
            if ($v === '' || ($counts[$v] ?? 0) !== 1) {
                continue;
            }
            foreach ($issueKeys as $ik) {
                if (in_array($v, eq_key_variants($ik), true)) {
                    return true;
                }
            }
        }
    }
    return false;
}

/** Полный список активных сотрудников справочника. */
function equipment_employees(): array
{
    if (!function_exists('directory_employees')) {
        require_once __DIR__ . '/employees.php';
    }
    try {
        return directory_employees(true);
    } catch (Throwable $e) {
        return [];
    }
}

/* ---------------- Даты ---------------- */

/** «Сегодня» по Красноярску. */
function equipment_today(): string
{
    return (new DateTimeImmutable('today', new DateTimeZone('Asia/Krasnoyarsk')))->format('Y-m-d');
}

/** Валидная дата YYYY-MM-DD в разумных пределах или null. */
function equipment_valid_date(?string $s): ?string
{
    $s = trim((string)$s);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
        return null;
    }
    [$y, $m, $d] = array_map('intval', explode('-', $s));
    if (!checkdate($m, $d, $y) || $y < 2000 || $y > 2100) {
        return null;
    }
    return $s;
}

/** Человекочитаемая дата из ISO. */
function equipment_date_ru(string $iso): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $iso, $m)) {
        return '';
    }
    return $m[3] . '.' . $m[2] . '.' . $m[1];
}

/* ---------------- Письма ---------------- */

function equipment_send_mail(array $smtp, string $to, string $toName, string $subject, string $html): bool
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
        error_log('equipment: ошибка отправки на ' . $to . ': ' . $mail->ErrorInfo);
        return false;
    }
}

/** Письмо «вам выдано оборудование». */
function equipment_mail_issue(array $smtp, array $issue, string $itemLabel, string $issuerName): bool
{
    $name = trim((string)$issue['employee_fio']);
    $url  = EQUIPMENT_PORTAL_URL . '?tab=kabinet';
    $html = '<div style="font-family:Arial,Helvetica,sans-serif;color:#222;">'
        . '<h2 style="margin:0 0 12px;">Уважаемый(ая) ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '!</h2>'
        . '<p>Вам выдано оборудование: <strong>' . htmlspecialchars($itemLabel, ENT_QUOTES, 'UTF-8') . '</strong>'
        . ($issue['issued_date'] ? ' — ' . equipment_date_ru((string)$issue['issued_date']) : '')
        . ' (выдал: ' . htmlspecialchars($issuerName, ENT_QUOTES, 'UTF-8') . ').</p>'
        . '<p>Пожалуйста, подтвердите получение оборудования — перейдите в раздел портала и нажмите '
        . '«Да, подтвердить»: <a href="' . $url . '">«Выдача оборудования»</a></p>'
        . '<p style="color:#555;">Если это не ваше оборудование, на той же странице есть кнопка '
        . '«Это не я / верну».</p>'
        . '<p style="color:#777;"><small>Это автоматическое уведомление портала «База знаний». '
        . 'Отвечать на письмо не нужно.</small></p></div>';
    return equipment_send_mail($smtp, (string)$issue['employee_email'], $name, 'Выдано оборудование: ' . $itemLabel, $html);
}

/** Письмо «за вами больше не числится» (возврат). */
function equipment_mail_return(array $smtp, array $issue, string $itemLabel): bool
{
    $name = trim((string)$issue['employee_fio']);
    $url  = EQUIPMENT_PORTAL_URL . '?tab=kabinet';
    $html = '<div style="font-family:Arial,Helvetica,sans-serif;color:#222;">'
        . '<h2 style="margin:0 0 12px;">Уважаемый(ая) ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '!</h2>'
        . '<p>Оборудование <strong>' . htmlspecialchars($itemLabel, ENT_QUOTES, 'UTF-8') . '</strong> '
        . 'больше не числится за вами (выполнен возврат на склад).</p>'
        . '<p style="color:#777;"><small>Это автоматическое уведомление портала «База знаний». '
        . 'Отвечать на письмо не нужно.</small></p></div>';
    return equipment_send_mail($smtp, (string)$issue['employee_email'], $name, 'Оборудование больше не числится за вами: ' . $itemLabel, $html);
}

/** Письмо-напоминание о неподтверждённой выдаче. */
function equipment_mail_remind(array $smtp, array $issue, string $itemLabel, bool $isTest = false): bool
{
    $name = trim((string)$issue['employee_fio']);
    $url  = EQUIPMENT_PORTAL_URL . '?tab=kabinet';
    $html = '<div style="font-family:Arial,Helvetica,sans-serif;color:#222;">'
        . '<h2 style="margin:0 0 12px;">Уважаемый(ая) ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '!</h2>'
        . '<p>Напоминаем: вам выдано оборудование <strong>' . htmlspecialchars($itemLabel, ENT_QUOTES, 'UTF-8') . '</strong>, '
        . 'а подтверждение до сих пор не получено.</p>'
        . '<p>Подтвердите, пожалуйста, получение: <a href="' . $url . '">«Выдача оборудования» на портале</a></p>'
        . ($isTest ? '<p><em>Это тестовое письмо — в журнал отправок оно не записывается.</em></p>' : '')
        . '<p style="color:#777;"><small>Это автоматическое уведомление портала «База знаний». '
        . 'Отвечать на письмо не нужно.</small></p></div>';
    return equipment_send_mail($smtp, (string)$issue['employee_email'], $name, 'Напоминание: подтвердите получение оборудования', $html);
}

/** Запись отправки в equipment_notify_log. */
function equipment_log_notify(PDO $pdo, int $issueId, string $kind, string $sentBy, bool $ok): void
{
    $st = $pdo->prepare('INSERT INTO equipment_notify_log (issue_id, kind, sent_by, ok) VALUES (?, ?, ?, ?)');
    $st->execute([$issueId, $kind, $sentBy, $ok ? 1 : 0]);
}
