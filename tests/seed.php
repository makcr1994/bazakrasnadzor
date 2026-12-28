<?php
/* Тестовое наполнение sqlite-базы для смоука. v79: опрос с несколькими вопросами. */
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/lib_xlsx.php';

function login_hash_test(string $login): string {
    return hash_hmac('sha256', poll_norm_login($login), poll_cfg('secret', 'change-me'));
}

poll_db()->exec("DELETE FROM poll_votes; DELETE FROM poll_options; DELETE FROM poll_questions;
  DELETE FROM poll_voters; DELETE FROM polls; DELETE FROM poll_settings;");

poll_q("INSERT INTO polls (title, description, poll_type, max_choices, allow_other, show_results, hidden, closed, deadline, created_by, created_at, imported)
  VALUES ('Устройство дежурств и обучения', 'Пара вопросов о новом графике.', 'single', NULL, 1, 'after_vote', 0, 0, NULL, 'макс', '2026-12-28 10:00:00', 0)");
$pid1 = (int)poll_db()->lastInsertId();
poll_q("INSERT INTO poll_questions (poll_id, title, poll_type, max_choices, allow_other, sort_order)
  VALUES (:pid, 'Устраивает ли график дежурств?', 'single', NULL, 0, 0)", [':pid' => $pid1]);
$q1 = (int)poll_db()->lastInsertId();
poll_q("INSERT INTO poll_questions (poll_id, title, poll_type, max_choices, allow_other, sort_order)
  VALUES (:pid, 'Какие темы вынести на собрание?', 'multi', 3, 1, 1)", [':pid' => $pid1]);
$q2 = (int)poll_db()->lastInsertId();
poll_q("INSERT INTO poll_options (poll_id, question_id, label, sort_order) VALUES (:pid, :q, :l, :so)",
  [':pid' => $pid1, ':q' => $q1, ':l' => 'Да', ':so' => 0]);
$o11 = (int)poll_db()->lastInsertId();
poll_q("INSERT INTO poll_options (poll_id, question_id, label, sort_order) VALUES (:pid, :q, :l, :so)",
  [':pid' => $pid1, ':q' => $q1, ':l' => 'Нет', ':so' => 1]);
$o12 = (int)poll_db()->lastInsertId();
poll_q("INSERT INTO poll_options (poll_id, question_id, label, sort_order) VALUES (:pid, :q, :l, :so)",
  [':pid' => $pid1, ':q' => $q2, ':l' => 'Безопасность', ':so' => 0]);
$o21 = (int)poll_db()->lastInsertId();
poll_q("INSERT INTO poll_options (poll_id, question_id, label, sort_order) VALUES (:pid, :q, :l, :so)",
  [':pid' => $pid1, ':q' => $q2, ':l' => 'Оборудование', ':so' => 1]);
$o22 = (int)poll_db()->lastInsertId();
poll_q("INSERT INTO poll_options (poll_id, question_id, label, sort_order) VALUES (:pid, :q, :l, :so)",
  [':pid' => $pid1, ':q' => $q2, ':l' => 'Организационные вопросы', ':so' => 2]);
$o23 = (int)poll_db()->lastInsertId();
// q1: Да=3, Нет=1 ; q2: Безопасность=2, Оборудование=1, Организационные=2, other=1
poll_q("INSERT INTO poll_options (poll_id, question_id, label, sort_order) VALUES (:pid, :q, :l, :so)",
  [':pid' => $pid1, ':q' => $q2, ':l' => 'Делаем визуализацию оборудования', ':so' => 1000 + 3]);
$oOther = (int)poll_db()->lastInsertId();
// 4 участника, у каждого голос по каждому вопросу (q2 — multi: 2 варианта максимум).
$plan = [
  'spasov'    => [['q1', $o11], ['q2', [$o21]]],
  'sokolova'  => [['q1', $o11], ['q2', [$o22, $o23]]],
  'mironov'   => [['q1', $o11], ['q2', [$o21, $o23]]],
  'other.sotr'=> [['q1', $o12], ['q2', [$oOther]]],
];
foreach ($plan as $u => $marks) {
    poll_q("INSERT INTO poll_voters (poll_id, login_hash, voted_at) VALUES (:p, :h, :now)",
      [':p' => $pid1, ':h' => login_hash_test($u), ':now' => '2026-12-27 12:00:00']);
    $st = poll_db()->prepare("INSERT INTO poll_votes (poll_id, question_id, option_id, voted_at) VALUES (:pid, :qid, :oid, :now)");
    foreach ($marks as $m) {
        $qid = $m[0] === 'q1' ? $q1 : $q2;
        foreach ((array)$m[1] as $oid) {
            $st->execute([':pid' => $pid1, ':qid' => $qid, ':oid' => $oid, ':now' => '2026-12-27 12:00:00']);
        }
    }
}

poll_q("INSERT INTO polls (title, description, poll_type, max_choices, allow_other, show_results, hidden, closed, deadline, created_by, created_at, imported)
  VALUES ('Нужен ли мини-LMS?', 'Закрытый опрос по обучению.', 'single', NULL, 0, 'after_vote', 0, 1, NULL, 'макс', '2026-12-20 10:00:00', 0)");
$pid2 = (int)poll_db()->lastInsertId();
poll_q("INSERT INTO poll_questions (poll_id, title, poll_type, max_choices, allow_other, sort_order)
  VALUES (:pid, 'Нужен ли мини-LMS?', 'single', NULL, 0, 0)", [':pid' => $pid2]);
$q3 = (int)poll_db()->lastInsertId();
poll_q("INSERT INTO poll_options (poll_id, question_id, label, sort_order) VALUES (:pid, :q, :l, :so)",
  [':pid' => $pid2, ':q' => $q3, ':l' => 'Вариант А', ':so' => 0]);
$o31 = (int)poll_db()->lastInsertId();
poll_q("INSERT INTO poll_options (poll_id, question_id, label, sort_order) VALUES (:pid, :q, :l, :so)",
  [':pid' => $pid2, ':q' => $q3, ':l' => 'Вариант Б', ':so' => 1]);
$o32 = (int)poll_db()->lastInsertId();
$votes2 = [$o31, $o31, $o31, $o32, $o31, $o32, $o32];
poll_q("INSERT INTO poll_voters (poll_id, login_hash, voted_at) VALUES (:p, :h, :now)",
  [':p' => $pid2, ':h' => login_hash_test('petrov.s'), ':now' => '2026-12-21 10:00:00']);
$st = poll_db()->prepare("INSERT INTO poll_votes (poll_id, question_id, option_id, voted_at) VALUES (:pid, :qid, :oid, :now)");
foreach ($votes2 as $oid) { $st->execute([':pid' => $pid2, ':qid' => $q3, ':oid' => $oid, ':now' => '2026-12-21 10:00:00']); }

poll_q("INSERT INTO polls (title, description, poll_type, max_choices, allow_other, show_results, hidden, closed, deadline, created_by, created_at, imported)
  VALUES ('Вариант А или Б?', '', 'single', NULL, 0, 'after_close', 1, 0, NULL, 'макс', '2026-12-26 10:00:00', 0)");
$pid3 = (int)poll_db()->lastInsertId();
poll_q("INSERT INTO poll_questions (poll_id, title, poll_type, max_choices, allow_other, sort_order)
  VALUES (:pid, 'Вариант А или Б?', 'single', NULL, 0, 0)", [':pid' => $pid3]);
poll_q("INSERT INTO poll_options (poll_id, question_id, label, sort_order) VALUES (:pid, :q, :l, :so)",
  [':pid' => $pid3, ':q' => (int)poll_db()->lastInsertId(), ':l' => 'Вариант А', ':so' => 0]);
echo "seed: p1=$pid1 p2=$pid2 p3=$pid3 q1=$q1 q2=$q2 q3=$q3\n";
