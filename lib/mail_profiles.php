<?php
/**
 * Почтовые профили портала — патч v51.
 *
 * Три независимых ящика отправки:
 *   transport — письма по заявкам на автотранспорт (общие настройки smtp_*, v42);
 *   vacation  — «График отпусков»: согласования и напоминания (vac_smtp_*);
 *   equipment — «Выдача оборудования»: выдача, возврат, напоминания (eq_smtp_*).
 *
 * Приоритет для vacation/equipment: {vac|eq}_smtp_* из «Настроек портала» →
 * общие smtp_* из «Настроек портала» → константы config.php.
 * Пустое значение в настройках = «наследовать общий».
 */

declare(strict_types=1);

require_once __DIR__ . '/site_settings.php';

/**
 * Конфиг SMTP для модуля. Структура та же, что у portal_smtp_config():
 * host, port, secure, user, from, from_name, password.
 */
function mail_profile(string $scope): array
{
    $base = portal_smtp_config();
    if ($scope === 'transport') {
        return $base;
    }
    $prefix = $scope === 'vacation' ? 'vac_' : 'eq_';
    $map = [
        'host'      => $prefix . 'smtp_host',
        'port'      => $prefix . 'smtp_port',
        'secure'    => $prefix . 'smtp_secure',
        'user'      => $prefix . 'smtp_user',
        'from'      => $prefix . 'smtp_from',
        'from_name' => $prefix . 'smtp_from_name',
        'password'  => $prefix . 'smtp_password',
    ];
    $out = $base;
    foreach ($map as $field => $key) {
        $v = trim(site_settings_get($key, ''));
        if ($v === '') {
            continue;
        }
        if ($field === 'port') {
            $out['port'] = site_settings_int($key, (int)$base['port']);
        } elseif ($field === 'secure') {
            $out['secure'] = in_array($v, ['tls', 'ssl'], true) ? $v : (string)$base['secure'];
        } else {
            $out[$field] = $v;
        }
    }
    return $out;
}

/**
 * Тестовое письмо профилем $scope на адрес $to.
 * Возвращает [ok => bool, msg => string]. msg уже с готовым текстом для страницы
 * настроек; части, пришедшие от пользователя, экранируются на месте вызова.
 */
function mail_profile_test(string $scope, string $to): array
{
    $profile = mail_profile($scope);
    if ($scope !== 'transport' && trim((string)$profile['from']) === '' && trim((string)$profile['user']) === '') {
        return ['ok' => false, 'msg' => 'SMTP-настройки профиля не заданы и общий почтовый профиль тоже пуст.'];
    }
    if (trim((string)$profile['host']) === '') {
        return ['ok' => false, 'msg' => 'Сервер SMTP не задан ни в настройках, ни в config.php.'];
    }
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'msg' => 'Укажите корректный адрес для тестового письма.'];
    }

    require_once __DIR__ . '/../PHPMailer-master/src/Exception.php';
    require_once __DIR__ . '/../PHPMailer-master/src/PHPMailer.php';
    require_once __DIR__ . '/../PHPMailer-master/src/SMTP.php';

    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = (string)$profile['host'];
        $mail->SMTPAuth   = true;
        $mail->Username   = (string)$profile['user'];
        $mail->Password   = (string)$profile['password'];
        $mail->SMTPSecure = (string)$profile['secure'];
        $mail->Port       = (int)$profile['port'];
        $mail->setFrom((string)$profile['from'], (string)$profile['from_name']);
        $mail->addAddress($to);
        $mail->CharSet = 'UTF-8';
        $mail->isHTML(true);
        $mail->Subject = 'Тестовое письмо портала «База знаний»';
        $mail->Body = '<div style="font-family:Arial,Helvetica,sans-serif;color:#222;">'
            . '<h2 style="margin:0 0 10px;">Тестовое письмо</h2>'
            . '<p>Это проверка почтового профиля портала. Письмо отправлено с адреса '
            . '<strong>' . htmlspecialchars((string)$profile['from'], ENT_QUOTES, 'UTF-8') . '</strong> '
            . '(' . htmlspecialchars((string)$profile['from_name'], ENT_QUOTES, 'UTF-8') . ') '
            . 'через сервер ' . htmlspecialchars((string)$profile['host'], ENT_QUOTES, 'UTF-8') . '.</p>'
            . '<p style="color:#777;"><small>Если вы не запрашивали проверку — просто удалите это письмо.</small></p></div>';
        $mail->AltBody = 'Тестовое письмо портала «База знаний». Письмо отправлено с адреса '
            . (string)$profile['from'] . ' через сервер ' . (string)$profile['host'] . '.';
        $ok = (bool)$mail->send();
        return $ok
            ? ['ok' => true, 'msg' => 'письмо отправлено на ' . $to . ' с адреса ' . (string)$profile['from'] . '.']
            : ['ok' => false, 'msg' => 'сервер не принял письмо: ' . $mail->ErrorInfo];
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'ошибка отправки: '
            . (isset($mail) && $mail instanceof \PHPMailer\PHPMailer\PHPMailer ? $mail->ErrorInfo : $e->getMessage())];
    }
}
