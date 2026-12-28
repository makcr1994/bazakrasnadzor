<?php
/** Демо-данные для смоука: SQLite в tests/var/polls.sqlite. */

$root = dirname(__DIR__);
$var = $root . '/tests/var';
if (!is_dir($var)) { mkdir($var, 0777, true); }
$dbFile = $var . '/polls.sqlite';
if (is_file($dbFile)) { unlink($dbFile); }

$pdo = new PDO('sqlite:' . $dbFile);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec(file_get_contents($root . '/tests/sqlite_schema.sql'));

$now = '2026-12-28 10:00:00';

function add_poll(PDO $pdo, array $p, array $opts, array $counts, ?string $voterHash): int {
    $st = $pdo->prepare("INSERT INTO polls (title, description, poll_type, max_choices, allow_other, show_results, hidden, deadline, closed, created_by, created_at, imported)
        VALUES (:t,:d,:ty,:mx,:ao,:sr,:hd,:dl,:cl,:by,:ca,:im)");
    $st->execute($p);
    $pid = (int)$pdo->lastInsertId();
    $oi = $pdo->prepare("INSERT INTO poll_options (poll_id, label, sort_order) VALUES (:pid,:l,:so)");
    $vi = $pdo->prepare("INSERT INTO poll_votes (poll_id, option_id, voted_at) VALUES (:pid,:oid,:va)");
    foreach ($opts as $i => $label) {
        $oi->execute([':pid' => $pid, ':l' => $label, ':so' => $i]);
        $oid = (int)$pdo->lastInsertId();
        for ($k = 0; $k < $counts[$i]; $k++) { $vi->execute([':pid' => $pid, ':oid' => $oid, ':va' => '2026-12-27 12:00:00']); }
    }
    if ($voterHash !== null) {
        $pdo->prepare("INSERT INTO poll_voters (poll_id, login_hash, voted_at) VALUES (:pid,:h,:va)")
            ->execute([':pid' => $pid, ':h' => $voterHash, ':va' => '2026-12-27 12:00:00']);
    }
    return $pid;
}

$salt = 'smoke-salt';
$h1 = hash_hmac('sha256', 'other.sotr', $salt);   // некий другой сотрудник

// 1) активный, single, без голосов smoke-пользователя (petrov.s голосует в смоуке)
add_poll($pdo, [
    ':t' => 'Устраивает ли график дежурств?', ':d' => 'Тестовый опрос для смоука.', ':ty' => 'single',
    ':mx' => null, ':ao' => 0, ':sr' => 'after_vote', ':hd' => 0, ':dl' => '2027-03-01 23:59:59',
    ':cl' => 0, ':by' => 'admin', ':ca' => $now, ':im' => 0,
], ['Да', 'Нет, сменили бы'], [3, 1], $h1);

// 2) закрытый, smoke-пользователь уже голосовал
add_poll($pdo, [
    ':t' => 'Нужен ли мини-LMS для обучения стажёров?', ':d' => '', ':ty' => 'single',
    ':mx' => null, ':ao' => 0, ':sr' => 'after_vote', ':hd' => 0, ':dl' => '2026-12-20 18:00:00',
    ':cl' => 1, ':by' => 'admin', ':ca' => '2026-12-10 09:00:00', ':im' => 0,
], ['Да', 'Нет'], [5, 2], hash_hmac('sha256', 'petrov.s', $salt));

// 3) скрытый активный (виден только админу/создателю и по прямой ссылке)
add_poll($pdo, [
    ':t' => 'Скрытый опрос: обсуждение в чате MAX', ':d' => '', ':ty' => 'single',
    ':mx' => null, ':ao' => 0, ':sr' => 'after_close', ':hd' => 1, ':dl' => '2027-02-01 23:59:59',
    ':cl' => 0, ':by' => 'admin', ':ca' => $now, ':im' => 0,
], ['Вариант А', 'Вариант Б'], [0, 0], null);

echo "seed ok: " . $dbFile . "\n";
