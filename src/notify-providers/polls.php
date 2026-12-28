<?php
/**
 * Провайдер уведомлений раздела «Анонимные опросы» (v80).
 * Непройденные активные опросы текущего пользователя. Тихий fallback: любая
 * ошибка — пустой массив (error_log), шапка работает дальше.
 */

try {
    if (!empty($GLOBALS['currentLogin'])) {
        $login = (string)$GLOBALS['currentLogin'];
        if (is_file(__DIR__ . '/../poll-bell.php')) {
            require_once __DIR__ . '/../poll-bell.php';
        }
        if (!function_exists('poll_pending_surveys')) { return array(); }

        $pending = poll_pending_surveys($login);
        if (!is_array($pending) || count($pending) === 0) { return array(); }

        $base = '/polls.php';
        if (function_exists('poll_cfg')) {
            try {
                $cfg = poll_cfg('self_url', '/polls.php');
                if (is_string($cfg) && $cfg !== '') { $base = $cfg; }
            } catch (Throwable $e2) { /* база по умолчанию */ }
        }

        $out = array();
        foreach ($pending as $p) {
            $pid = (int)(isset($p['id']) ? $p['id'] : 0);
            $out[] = array(
                'id' => 'poll-' . $pid,
                'label' => (string)(isset($p['title']) ? $p['title'] : 'Опрос'),
                'url' => $base . '?page=poll&id=' . $pid,
                'icon' => 'fa-poll',
                'count' => 1,
                'hint' => 'Вы ещё не участвовали в этом опросе',
            );
        }
        $out[] = array(
            'id' => 'poll-all',
            'label' => 'Все опросы',
            'url' => $base,
            'icon' => 'fa-th-list',
            'count' => 0,
            'hint' => '',
        );
        return $out;
    }
} catch (Throwable $e) {
    error_log('[notify] polls provider: ' . $e->getMessage());
}
return array();
