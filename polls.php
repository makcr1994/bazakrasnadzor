<?php
/**
 * Раздел «Анонимные опросы» — контроллер. Смоук-режим: см. tests/smoke.sh.
 * Интеграция: файл кладётся в корень сайта (DocumentRoot), папка src/ — рядом.
 */

require __DIR__ . '/src/bootstrap.php';
poll_migrate();
require __DIR__ . '/src/views.php';
require __DIR__ . '/src/lib_xlsx.php';

$user = require_user();

$page = isset($_GET['page']) ? (string)$_GET['page'] : 'list';

if ($page === 'css') { header('Content-Type: text/css; charset=utf-8'); readfile(__DIR__ . '/assets/polls.css'); exit; }
if ($page === 'js')  { header('Content-Type: text/javascript; charset=utf-8'); readfile(__DIR__ . '/assets/polls.js'); exit; }
if ($page === 'template') { send_import_template(); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') { csrf_check(); }

switch ($page) {
    case 'poll':   handle_poll($user);   break;
    case 'create': handle_create($user); break;
    case 'import': handle_import($user); break;
    default:       handle_list($user);
}

/* =============== Список =============== */

function handle_list(string $user): void {
    $filter = isset($_GET['filter']) ? (string)$_GET['filter'] : 'active';
    if (!in_array($filter, ['active', 'closed', 'all'], true)) { $filter = 'active'; }
    $sort = isset($_GET['sort']) && $_GET['sort'] === 'votes' ? 'votes' : 'new';
    $qs   = isset($_GET['q']) ? trim((string)$_GET['q']) : '';
    $mine = isset($_GET['mine']) && $_GET['mine'] === '1';
    $admin = poll_is_admin($user);

    $polls = poll_q("SELECT * FROM polls ORDER BY created_at DESC, id DESC")->fetchAll();
    $voteCounts  = poll_q("SELECT poll_id, COUNT(*) c FROM poll_votes GROUP BY poll_id")->fetchAll();
    $voterCounts = poll_q("SELECT poll_id, COUNT(*) c FROM poll_voters GROUP BY poll_id")->fetchAll();
    $votedMap = [];
    $vot = poll_q("SELECT poll_id FROM poll_voters WHERE login_hash = :h", [':h' => login_hash($user)])->fetchAll();
    foreach ($vot as $r) { $votedMap[(int)$r['poll_id']] = true; }

    $votes = []; foreach ($voteCounts as $r) { $votes[(int)$r['poll_id']] = (int)$r['c']; }
    $voters = []; foreach ($voterCounts as $r) { $voters[(int)$r['poll_id']] = (int)$r['c']; }

    $visible = [];
    foreach ($polls as $p) {
        $pid = (int)$p['id'];
        $p['votes'] = isset($votes[$pid]) ? $votes[$pid] : 0;
        $p['voters_n'] = isset($voters[$pid]) ? $voters[$pid] : 0;
        $p['voted'] = isset($votedMap[$pid]);
        $p['is_closed'] = poll_is_closed($p);
        if ($p['hidden'] && !$admin && ($p['created_by'] ?? '') !== $user) { continue; }
        if ($filter === 'active' && $p['is_closed']) { continue; }
        if ($filter === 'closed' && !$p['is_closed']) { continue; }
        if ($mine && ($p['created_by'] ?? '') !== $user) { continue; }
        if ($qs !== '' && stripos((string)$p['title'], $qs) === false) { continue; }
        $visible[] = $p;
    }
    if ($sort === 'votes') {
        usort($visible, function ($a, $b) { return $b['voters_n'] <=> $a['voters_n'] ?: $b['id'] <=> $a['id']; });
    }

    $all = [];
    foreach ($polls as $p) {
        if ($p['hidden'] && !$admin && ($p['created_by'] ?? '') !== $user) { continue; }
        $all[] = $p;
    }
    $kpi = [
        'active' => count(array_filter($all, function ($p) { return !poll_is_closed($p); })),
        'closed' => count(array_filter($all, function ($p) { return poll_is_closed($p); })),
        'votes'  => array_sum(array_map(function ($p) use ($votes) { return isset($votes[(int)$p['id']]) ? $votes[(int)$p['id']] : 0; }, $all)),
    ];
    $kpi['mine_voted'] = count(array_filter($all, function ($p) use ($votedMap) { return isset($votedMap[(int)$p['id']]); }));

    render_list($user, $visible, $filter, $sort, $qs, $mine, $kpi, count($all));
}

/* =============== Страница опроса + голосование =============== */

function get_poll(int $id): ?array {
    $p = poll_q("SELECT * FROM polls WHERE id = :id", [':id' => $id])->fetch();
    return $p ?: null;
}

function get_poll_options(int $pid, bool $withCounts): array {
    if ($withCounts) {
        return poll_q("SELECT o.id, o.label, o.sort_order, COALESCE(v.cnt,0) cnt
                  FROM poll_options o
                  LEFT JOIN (SELECT option_id, COUNT(*) cnt FROM poll_votes WHERE poll_id = :pid GROUP BY option_id) v
                       ON v.option_id = o.id
                  WHERE o.poll_id = :pid ORDER BY o.sort_order, o.id", [':pid' => $pid])->fetchAll();
    }
    return poll_q("SELECT id, label, sort_order, 0 AS cnt FROM poll_options WHERE poll_id = :pid ORDER BY sort_order, id", [':pid' => $pid])->fetchAll();
}

function handle_poll(string $user): void {
    $id = (int)($_GET['id'] ?? 0);
    $p = get_poll($id);
    if (!$p) { http_response_code(404); exit('Опрос не найден.'); }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $act = (string)($_POST['action'] ?? 'vote');
        if ($act === 'close') { poll_close_delete($user, $p, 'close'); }
        if ($act === 'delete') { poll_close_delete($user, $p, 'delete'); }
        cast_vote($user, $p); /* cast_vote делает redirect/exit */
    }

    $lh = login_hash($user);
    $voted = (bool)poll_q("SELECT 1 FROM poll_voters WHERE poll_id = :pid AND login_hash = :h", [':pid' => $id, ':h' => $lh])->fetch();
    $closed = poll_is_closed($p);
    // Видимость результатов: создатель и админ видят всегда; иначе — по настройке опроса.
    $isOwner = (string)($p['created_by'] ?? '') === $user;
    $isAdmin = poll_is_admin($user);
    $sr = (string)$p['show_results'];
    if ($sr === 'creator') { $showResults = $isOwner || $isAdmin; }
    elseif ($sr === 'after_vote') { $showResults = $voted || $closed || $isOwner || $isAdmin; }
    else { $showResults = $closed || $isOwner || $isAdmin; }
    $opts = get_poll_options($id, $showResults);
    $voters = (int)poll_q("SELECT COUNT(*) c FROM poll_voters WHERE poll_id = :pid", [':pid' => $id])->fetch()['c'];
    render_detail($user, $p, $opts, $voted, $closed, $showResults, $voters);
}

/* Завершить досрочно / удалить опрос: создатель или админ */
function poll_close_delete(string $user, array $p, string $mode): void {
    $id = (int)$p['id'];
    $base = '?page=poll&id=' . $id;
    $isOwner = (string)($p['created_by'] ?? '') === $user;
    if (!$isOwner && !poll_is_admin($user)) { http_response_code(403); exit('Нет прав на это действие.'); }
    if ($mode === 'close') {
        poll_q("UPDATE polls SET closed = 1 WHERE id = :id", [':id' => $id]);
        flash('ok', 'Опрос завершён досрочно.');
        redirect_self($base);
    }
    poll_db()->beginTransaction();
    try {
        poll_q("DELETE FROM poll_votes WHERE poll_id = :id", [':id' => $id]);
        poll_q("DELETE FROM poll_voters WHERE poll_id = :id", [':id' => $id]);
        poll_q("DELETE FROM poll_options WHERE poll_id = :id", [':id' => $id]);
        poll_q("DELETE FROM polls WHERE id = :id", [':id' => $id]);
        poll_db()->commit();
    } catch (Exception $ex) {
        poll_db()->rollBack();
        flash('err', 'Не удалось удалить опрос.');
        redirect_self($base);
    }
    flash('ok', 'Опрос удалён.');
    redirect_self('?page=list');
}

function redirect_self(string $qs): void {
    header('Location: ' . poll_cfg('self_url', '/polls.php') . $qs);
    exit;
}

function cast_vote(string $user, array $p): void {
    $id = (int)$p['id'];
    $base = '?page=poll&id=' . $id;
    if (poll_is_closed($p)) { flash('err', 'Опрос закрыт — голос не учтён.'); redirect_self($base); }
    if ((bool)poll_q("SELECT 1 FROM poll_voters WHERE poll_id = :pid AND login_hash = :h", [':pid' => $id, ':h' => login_hash($user)])->fetch()) {
        flash('err', 'already');
        redirect_self($base);
    }

    $optionIds = array_map('intval', poll_q("SELECT id FROM poll_options WHERE poll_id = :pid", [':pid' => $id])->fetchAll(PDO::FETCH_COLUMN));

    if ($p['poll_type'] === 'single') {
        $picked = isset($_POST['option_id']) ? [intval($_POST['option_id'])] : [];
    } else {
        $picked = array_map('intval', (array)(isset($_POST['option_ids']) ? $_POST['option_ids'] : []));
    }

    // Вариант «Другое»: добавить как новый вариант и голосовать за него.
    $otherText = isset($_POST['other_text']) ? trim((string)$_POST['other_text']) : '';
    if (!empty($p['allow_other']) && $otherText !== '') {
        $n = poll_q("SELECT COUNT(*) c FROM poll_options WHERE poll_id = :pid", [':pid' => $id])->fetch()['c'];
        if ($n < 50) {
            poll_q("INSERT INTO poll_options (poll_id, label, sort_order) VALUES (:pid, :label, :so)",
              [':pid' => $id, ':label' => mb_substr($otherText, 0, 190), ':so' => (int)$n + 1000]);
            // «Другое» нельзя комбинировать с обычными вариантами (по ТЗ §3.5)
            $picked = [(int)poll_db()->lastInsertId()];
        }
    }

    $picked = array_values(array_unique(array_filter($picked, function ($v) { return $v > 0; })));
    $valid = [];
    foreach ($picked as $i) { if (in_array($i, $optionIds, false)) { $valid[] = $i; } }
    if (count($valid) === 0) { flash('err', 'Выберите хотя бы один вариант.'); redirect_self($base); }
    if (!empty($p['max_choices']) && count($valid) > (int)$p['max_choices']) {
        flash('err', 'Можно выбрать не более ' . (int)$p['max_choices'] . ' вариантов.');
        redirect_self($base);
    }

    $now = now_s();
    try {
        poll_db()->beginTransaction();
        poll_q("INSERT INTO poll_voters (poll_id, login_hash, voted_at) VALUES (:pid, :h, :now)",
          [':pid' => $id, ':h' => login_hash($user), ':now' => $now]);
        $st = poll_db()->prepare("INSERT INTO poll_votes (poll_id, option_id, voted_at) VALUES (:pid, :oid, :now)");
        foreach ($valid as $i) { $st->execute([':pid' => $id, ':oid' => $i, ':now' => $now]); }
        poll_db()->commit();
    } catch (Exception $ex) {
        poll_db()->rollBack();
        flash('err', 'Не удалось учесть голос. Если видите это сообщение второй раз — вы уже голосовали.');
        redirect_self($base);
    }
    flash('ok', 'Голос учтён. Спасибо!');
    redirect_self($base . '&voted=1');
}

/* =============== Создание опроса =============== */

function handle_create(string $user): void {
    if (!can_create()) { render_no_access(); exit; }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $title = trim((string)($_POST['title'] ?? ''));
        $desc  = trim((string)($_POST['description'] ?? ''));
        $type  = ($_POST['poll_type'] ?? 'single') === 'multi' ? 'multi' : 'single';
        $raw   = (array)($_POST['options'] ?? []);
        $opts  = [];
        foreach ($raw as $o) { $o = trim((string)$o); if ($o !== '') { $opts[] = mb_substr($o, 0, 190); } }
        // дубли вариантов (без учёта регистра) — вычищаем
        $seen = []; $uniq = [];
        foreach ($opts as $o) { $k = lc($o); if (!isset($seen[$k])) { $seen[$k] = 1; $uniq[] = $o; } }
        $opts = array_slice($uniq, 0, 12);
        $maxc = isset($_POST['max_choices']) && $_POST['max_choices'] !== '' ? (int)$_POST['max_choices'] : null;
        if ($type === 'multi' && $maxc !== null) {
            if ($maxc < 2) { $maxc = null; }
            elseif ($maxc > count($opts)) { $maxc = max(2, count($opts)); }
        }
        $allowOther = !empty($_POST['allow_other']);
        $hidden = !empty($_POST['hidden']);
        $rIn = (string)($_POST['show_results'] ?? 'after_vote');
        $results = in_array($rIn, ['after_vote', 'after_close', 'creator'], true) ? $rIn : 'after_vote';
        $deadline = parse_dt_local((string)($_POST['deadline'] ?? ''));

        $errors = [];
        if ($title === '') { $errors[] = 'Укажите вопрос.'; }
        if (count($opts) < 2) { $errors[] = 'Нужно минимум 2 варианта ответа.'; }
        if (count($opts) > 12) { $errors[] = 'Не более 12 вариантов.'; }
        if ($deadline === null && trim((string)($_POST['deadline'] ?? '')) !== '') { $errors[] = 'Не удалось разобрать дедлайн.'; }

        if ($errors) { render_create($user, implode(' ', $errors), $_POST); exit; }

        poll_db()->beginTransaction();
        try {
            poll_q("INSERT INTO polls (title, description, poll_type, max_choices, allow_other, show_results, hidden, deadline, created_by, created_at)
               VALUES (:t,:d,:ty,:mx,:ao,:sr,:hd,:dl,:by,:ca)",
              [':t' => mb_substr($title, 0, 255), ':d' => mb_substr($desc, 0, 2000), ':ty' => $type,
               ':mx' => $maxc, ':ao' => $allowOther ? 1 : 0, ':sr' => $results, ':hd' => $hidden ? 1 : 0,
               ':dl' => $deadline, ':by' => $user, ':ca' => now_s()]);
            $pid = (int)poll_db()->lastInsertId();
            $st = poll_db()->prepare("INSERT INTO poll_options (poll_id, label, sort_order) VALUES (:pid, :l, :so)");
            foreach ($opts as $i => $label) { $st->execute([':pid' => $pid, ':l' => $label, ':so' => $i]); }
            poll_db()->commit();
        } catch (Exception $ex) {
            poll_db()->rollBack();
            render_create($user, 'Ошибка сохранения.', $_POST); exit;
        }
        flash('ok', 'Опрос опубликован.');
        redirect_self('?page=poll&id=' . $pid);
    }
    render_create($user, '', []);
}

/* =============== Импорт из Excel/CSV =============== */

function handle_import(string $user): void {
    if (!can_create()) { render_no_access(); exit; }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'import_preview') { import_preview(); exit; }
        if ($action === 'import_commit')  { import_commit();  exit; }
    }
    render_import_step1();
}

function import_preview(): void {
    if (empty($_FILES['file']) || !is_uploaded_file($_FILES['file']['tmp_name'])) { flash('err', 'Выберите файл.'); redirect_self('?page=import'); }
    if ((int)$_FILES['file']['size'] > 5 * 1024 * 1024) { flash('err', 'Файл больше 5 МБ.'); redirect_self('?page=import'); }
    $name = (string)$_FILES['file']['name'];
    $tmp  = (string)$_FILES['file']['tmp_name'];
    $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    try {
        if ($ext === 'xlsx') { $rows = xlsx_read_first_sheet($tmp); }
        elseif ($ext === 'csv') { $rows = csv_read_rows($tmp); }
        else { throw new RuntimeException('Поддерживаются только .xlsx и .csv.'); }
    } catch (RuntimeException $ex) { flash('err', $ex->getMessage()); redirect_self('?page=import'); }

    $blocks = parse_poll_blocks($rows);
    if (count($blocks) > 20) { $blocks = array_slice($blocks, 0, 20); }
    $existing = [];
    foreach (poll_q("SELECT title FROM polls")->fetchAll(PDO::FETCH_COLUMN) as $t) { $existing[norm_title($t)] = 1; }
    $seenInFile = [];
    foreach ($blocks as &$b) {
        if ($b['err'] === null) {
            $nk = norm_title($b['q']);
            if (isset($existing[$nk])) { $b['err'] = 'опрос с таким вопросом уже есть (дубль)'; }
            elseif (isset($seenInFile[$nk])) { $b['err'] = 'дубль внутри файла'; }
            else { $seenInFile[$nk] = 1; }
        }
        if ($b['err'] === null) {
            if (count($b['opts']) > 50) { $b['err'] = 'более 50 вариантов'; }
            elseif ($b['dl'] !== '') { list($dt, $derr) = parse_block_deadline($b['dl']); if ($derr) { $b['err'] = $derr; } else { $b['dl_sql'] = $dt; } }
        }
    }
    unset($b);
    $_SESSION['import_preview'] = $blocks;
    render_import_step2($blocks);
}

function import_commit(): void {
    $blocks = isset($_SESSION['import_preview']) && is_array($_SESSION['import_preview']) ? $_SESSION['import_preview'] : [];
    unset($_SESSION['import_preview']);
    $ok = 0; $skip = 0;
    foreach ($blocks as $b) {
        if (!empty($b['err'])) { $skip++; continue; }
        $dt = isset($b['dl_sql']) ? $b['dl_sql'] : null;
        if ($dt === null && ($b['dl'] ?? '') !== '') { list($dt, ) = parse_block_deadline($b['dl']); }
        $now = now_s();
        try {
            poll_db()->beginTransaction();
            poll_q("INSERT INTO polls (title, description, poll_type, allow_other, show_results, hidden, deadline, created_by, created_at, imported)
               VALUES (:t,'','single',0,'after_vote',0,:dl,:by,:ca,1)",
              [':t' => mb_substr($b['q'], 0, 255), ':dl' => $dt, ':by' => $b['created_by'] ?? current_user(), ':ca' => $now]);
            $pid = (int)poll_db()->lastInsertId();
            $st = poll_db()->prepare("INSERT INTO poll_options (poll_id, label, sort_order) VALUES (:pid, :l, :so)");
            $n = 0;
            foreach ($b['opts'] as $o) { $st->execute([':pid' => $pid, ':l' => mb_substr((string)$o, 0, 190), ':so' => $n]); $n++; }
            poll_db()->commit();
            $ok++;
        } catch (Exception $ex) { poll_db()->rollBack(); $skip++; }
    }
    render_import_step3($ok, $skip);
}

function send_import_template(): void {
    $path = sys_get_temp_dir() . '/polls_template_' . uniqid() . '.xlsx';
    if (!xlsx_write_template($path)) { http_response_code(500); exit('Не удалось сформировать шаблон.'); }
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="poll_import_template.xlsx"');
    header('Content-Length: ' . (string)filesize($path));
    readfile($path);
    @unlink($path);
    exit;
}
