<?php
/**
 * v79: колокольчик непройденных опросов для header.php.
 * Самодостаточный: использует poll_db(), если доступна, иначе строит свой PDO из config_polls.
 * Статический кэш на один запрос. Ошибки тишайшие: возвращают пустой список.
 */
function poll_pending_surveys(string $login): array {
    static $cache = null;
    static $doneFor = null;
    if ($doneFor !== null && $doneFor === $login) { return is_array($cache) ? $cache : []; }
    $doneFor = $login;
    $out = [];
    try {
        if (function_exists('poll_db')) {
            $db = poll_db();
        } else {
            $confFile = __DIR__ . '/config_polls.php';
            if (!is_file($confFile)) { return $out; }
            $conf = require $confFile;
            if (!is_array($conf)) { return $out; }
            if (!empty($conf['db']['sqlite_file'])) {
                $db = new PDO('sqlite:' . $conf['db']['sqlite_file']);
            } else {
                $db = new PDO((string)($conf['db']['dsn'] ?? ''), (string)($conf['db']['user'] ?? ''), (string)($conf['db']['pass'] ?? ''));
            }
            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        }
        $login = trim($login);
        if (mb_strpos($login, '@') !== false) { $login = explode('@', $login)[0]; }
        $login = mb_strtolower($login);
        if ($login === '') { return $out; }
        $secret = 'change-me';
        if (function_exists('poll_cfg')) { $secret = (string)poll_cfg('secret', $secret); }
        elseif (isset($conf['secret'])) { $secret = (string)$conf['secret']; }
        $h = hash_hmac('sha256', $login, $secret);
        $st = $db->prepare(
            "SELECT p.id, p.title FROM polls p WHERE p.hidden = 0 AND p.closed = 0
             AND (p.deadline IS NULL OR p.deadline > :now)
             AND NOT EXISTS (SELECT 1 FROM poll_voters v WHERE v.poll_id = p.id AND v.login_hash = :h)
             ORDER BY p.created_at DESC LIMIT 20");
        $st->execute([':now' => date('Y-m-d H:i:s'), ':h' => $h]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[] = ['id' => (int)$r['id'], 'title' => (string)$r['title']];
        }
    } catch (Throwable $ex) {
        error_log('[polls] bell: ' . $ex->getMessage());
        return [];
    }
    $cache = $out;
    return $out;
}
