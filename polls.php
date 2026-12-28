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

function get_poll_questions_full(int $pid): array {
    $qs = poll_q("SELECT id, title, poll_type, max_choices, allow_other, sort_order FROM poll_questions WHERE poll_id = :id ORDER BY sort_order, id", [':id' => $pid])->fetchAll();
    if (!$qs) { return []; }
    $cnts = [];
    foreach (poll_q("SELECT option_id, COUNT(*) AS c FROM poll_votes WHERE poll_id = :id GROUP BY option_id", [':id' => $pid])->fetchAll() as $r) {
        $cnts[(int)$r['option_id']] = (int)$r['c'];
    }
    $out = [];
    foreach ($qs as $q) {
        $qid = (int)$q['id'];
        $out[$qid] = [
            'id' => $qid, 'title' => (string)$q['title'],
            'poll_type' => $q['poll_type'] === 'multi' ? 'multi' : 'single',
            'max_choices' => $q['max_choices'] !== null ? (int)$q['max_choices'] : 0,
            'allow_other' => (bool)(int)$q['allow_other'], 'opts' => [],
        ];
        foreach (poll_q("SELECT id, label FROM poll_options WHERE poll_id = :id AND question_id = :qid ORDER BY id", [':id' => $pid, ':qid' => $qid])->fetchAll() as $o) {
            $out[$qid]['opts'][] = ['id' => (int)$o['id'], 'label' => (string)$o['label'], 'cnt' => (int)($cnts[(int)$o['id']] ?? 0)];
        }
    }
    return $out;
}

function get_card_options(int $pid): array {
    $qs = get_poll_questions_full($pid);
    $ret = [];
    foreach ($qs as $q) {
        $ret[] = ['title' => $q['title'], 'poll_type' => $q['poll_type'],
            'max_choices' => $q['max_choices'], 'allow_other' => $q['allow_other'], 'opts' => $q['opts']];
    }
    return $ret;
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
    $questions = get_poll_questions_full($id);
    if ($questions === []) { flash('err', 'Опрос не настроен: в нём нет вопросов.'); redirect_self('?page=list'); }
    $voters = (int)poll_q("SELECT COUNT(*) c FROM poll_voters WHERE poll_id = :pid", [':pid' => $id])->fetch()['c'];
    render_detail($user, $p, $questions, $voted, $closed, $showResults, $voters);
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
        poll_q("DELETE FROM poll_questions WHERE poll_id = :id", [':id' => $id]);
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

    $questions = get_poll_questions_full($id);
    if ($questions === []) { flash('err', 'all'); redirect_self($base); }

    // Привязка вариантов к вопросам.
    $optsByQ = [];
    foreach (poll_q("SELECT id, question_id FROM poll_options WHERE poll_id = :pid", [':pid' => $id])->fetchAll() as $r) {
        $optsByQ[(int)$r['question_id']][(int)$r['id']] = true;
    }

    // Разбор POST vote[QID] / vote[QID][], other[QID].
    $byQ = [];
    foreach ($questions as $qid => $q) { $byQ[$qid] = ['opt' => [], 'other' => '']; }
    foreach ((array)($_POST['vote'] ?? []) as $qid => $vals) {
        $qid = (int)$qid;
        if (!isset($byQ[$qid])) { continue; }
        foreach ((array)$vals as $v) {
            if ($v === 'other') { continue; }
            $v = (int)$v;
            if ($v > 0) { $byQ[$qid]['opt'][] = $v; }
        }
    }
    foreach ((array)($_POST['other'] ?? []) as $qid => $t) {
        $qid = (int)$qid;
        if (!isset($byQ[$qid])) { continue; }
        $t = trim((string)$t);
        if ($t !== '') { $byQ[$qid]['other'] = $t; }
    }

    // Все вопросы должны быть отвечены.
    foreach ($questions as $qid => $q) {
        if ($byQ[$qid]['opt'] === [] && $byQ[$qid]['other'] === '') {
            flash('err', 'all');
            redirect_self($base);
        }
    }

    $now = now_s();
    try {
        poll_db()->beginTransaction();
        poll_q("INSERT INTO poll_voters (poll_id, login_hash, voted_at) VALUES (:pid, :h, :now)",
          [':pid' => $id, ':h' => login_hash($user), ':now' => $now]);
        $stO = poll_db()->prepare("INSERT INTO poll_options (poll_id, question_id, label, sort_order) VALUES (:pid, :qid, :l, :so)");
        $stV = poll_db()->prepare("INSERT INTO poll_votes (poll_id, question_id, option_id, voted_at) VALUES (:pid, :qid, :oid, :now)");
        foreach ($questions as $qid => $q) {
            $picked = [];
            foreach ($byQ[$qid]['opt'] as $oid) {
                if (isset($optsByQ[$qid][$oid])) { $picked[] = $oid; }
            }
            if ($q['allow_other'] && $byQ[$qid]['other'] !== '') {
                if ($picked !== []) {
                    poll_db()->rollBack();
                    flash('err', 'Вариант «Другое» нельзя совмещать с выбором из списка.');
                    redirect_self($base);
                }
                $n = count($optsByQ[$qid] ?? []);
                if ($n < 50) {
                    $stO->execute([':pid' => $id, ':qid' => $qid, ':l' => mb_substr($byQ[$qid]['other'], 0, 190), ':so' => $n + 1000]);
                    $newId = (int)poll_db()->lastInsertId();
                    $picked = [$newId];
                    $optsByQ[$qid][$newId] = true;
                }
            }
            if ($picked === []) {
                poll_db()->rollBack();
                flash('err', 'Выберите хотя бы один вариант.');
                redirect_self($base);
            }
            $lim = $q['poll_type'] === 'multi' ? (int)$q['max_choices'] : 1;
            if ($lim > 0 && count($picked) > $lim) {
                poll_db()->rollBack();
                flash('err', 'В вопросе «' . $q['title'] . '» можно выбрать не более ' . $lim . ' вариантов.');
                redirect_self($base);
            }
            foreach ($picked as $oid) {
                $stV->execute([':pid' => $id, ':qid' => $qid, ':oid' => $oid, ':now' => $now]);
            }
        }
        poll_db()->commit();
    } catch (Exception $ex) {
        if (poll_db()->inTransaction()) { poll_db()->rollBack(); }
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
        $hidden = !empty($_POST['hidden']);
        $rIn = (string)($_POST['show_results'] ?? 'after_vote');
        $results = in_array($rIn, ['after_vote', 'after_close', 'creator'], true) ? $rIn : 'after_vote';
        $deadline = parse_dt_local((string)($_POST['deadline'] ?? ''));
        $qIn = (array)($_POST['q'] ?? []);

        $questions = [];
        $errors = [];
        foreach ($qIn as $qi => $q) {
            $qt = trim((string)($q['title'] ?? ''));
            if ($qt === '') { continue; }
            $rawOpts = (array)($q['opts'] ?? []);
            $opts = [];
            foreach ($rawOpts as $o) { $o = trim((string)$o); if ($o !== '') { $opts[] = mb_substr($o, 0, 190); } }
            // дубли вариантов внутри вопроса (без учёта регистра) — вычищаем
            $seen = []; $uniq = [];
            foreach ($opts as $o) { $k = lc($o); if (!isset($seen[$k])) { $seen[$k] = 1; $uniq[] = $o; } }
            $opts = array_slice($uniq, 0, 12);
            $type = (($q['type'] ?? 'single') === 'multi') ? 'multi' : 'single';
            $maxc = isset($q['maxc']) && $q['maxc'] !== '' ? (int)$q['maxc'] : null;
            if ($type === 'multi' && $maxc !== null) {
                if ($maxc < 2) { $maxc = null; }
                elseif ($maxc > count($opts)) { $maxc = max(2, count($opts)); }
            }
            if (count($opts) < 2) { $errors[] = 'Вопрос ' . (count($questions) + 1) . ': нужно минимум 2 варианта ответа.'; continue; }
            $questions[] = ['title' => mb_substr($qt, 0, 255), 'type' => $type, 'maxc' => $maxc, 'allow_other' => !empty($q['allow_other']), 'opts' => $opts];
        }
        if ($title === '') { $errors[] = 'Укажите название опроса.'; }
        if (count($questions) < 1) { $errors[] = 'Нужно хотя бы один вопрос с вариантами.'; }
        if (count($questions) > 10) { $questions = array_slice($questions, 0, 10); }
        if ($deadline === null && trim((string)($_POST['deadline'] ?? '')) !== '') { $errors[] = 'Не удалось разобрать дедлайн.'; }
        if ($errors) { render_create($user, implode(' ', $errors), $_POST); exit; }

        $first = $questions[0];
        try {
            poll_db()->beginTransaction();
            poll_q("INSERT INTO polls (title, description, poll_type, max_choices, allow_other, show_results, hidden, deadline, created_by, created_at)
               VALUES (:t,:d,:ty,:mx,:ao,:sr,:hd,:dl,:by,:ca)",
              [':t' => mb_substr($title, 0, 255), ':d' => mb_substr($desc, 0, 2000), ':ty' => $first['type'],
               ':mx' => $first['maxc'], ':ao' => $first['allow_other'] ? 1 : 0, ':sr' => $results, ':hd' => $hidden ? 1 : 0,
               ':dl' => $deadline, ':by' => $user, ':ca' => now_s()]);
            $pid = (int)poll_db()->lastInsertId();
            $stQ = poll_db()->prepare("INSERT INTO poll_questions (poll_id, title, poll_type, max_choices, allow_other, sort_order) VALUES (:pid, :t, :ty, :mx, :ao, :so)");
            $stO = poll_db()->prepare("INSERT INTO poll_options (poll_id, question_id, label, sort_order) VALUES (:pid, :qid, :l, :so)");
            foreach ($questions as $qi => $q) {
                $stQ->execute([':pid' => $pid, ':t' => $q['title'], ':ty' => $q['type'], ':mx' => $q['maxc'],
                    ':ao' => $q['allow_other'] ? 1 : 0, ':so' => $qi]);
                $qid = (int)poll_db()->lastInsertId();
                $opts = $q['opts'];
                if ($q['allow_other']) { $opts[] = 'Другое (свой вариант)'; }
                foreach ($opts as $i2 => $label) { $stO->execute([':pid' => $pid, ':qid' => $qid, ':l' => $label, ':so' => $i2]); }
            }
            poll_db()->commit();
        } catch (Exception $ex) {
            if (poll_db()->inTransaction()) { poll_db()->rollBack(); }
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

    $data = parse_poll_blocks($rows);
    $blocks = isset($data['blocks']) && is_array($data['blocks']) ? $data['blocks'] : [];
    $fileTitle = isset($data['title']) && is_string($data['title']) ? (string)$data['title'] : '';
    if (count($blocks) > 20) { $blocks = array_slice($blocks, 0, 20); }
    // Дедуп по нормализованному названию вопроса (теперь — poll_questions.title).
    $existing = [];
    foreach (poll_q("SELECT title FROM poll_questions")->fetchAll(PDO::FETCH_COLUMN) as $t) { $existing[norm_title($t)] = 1; }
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
    $_SESSION['import_preview'] = ['blocks' => $blocks, 'title' => $fileTitle,
        'deadline' => (isset($blocks[0]['dl']) && (string)$blocks[0]['dl'] !== '') ? (string)$blocks[0]['dl'] : ''];
    render_import_step2(['blocks' => $blocks, 'title' => $fileTitle,
        'deadline' => (isset($blocks[0]['dl']) && (string)$blocks[0]['dl'] !== '') ? (string)$blocks[0]['dl'] : '']);
}

function import_commit(): void {
    $st = isset($_SESSION['import_preview']) && is_array($_SESSION['import_preview']) ? $_SESSION['import_preview'] : [];
    unset($_SESSION['import_preview']);
    $blocks = isset($st['blocks']) && is_array($st['blocks']) ? $st['blocks'] : [];
    $fileTitle = isset($st['title']) && is_string($st['title']) ? $st['title'] : '';
    $pollTitle = trim((string)($_POST['poll_title'] ?? ''));
    if ($pollTitle === '') { $pollTitle = $fileTitle !== '' ? $fileTitle : 'Опрос из импорта'; }
    $dt = isset($st['deadline']) && is_string($st['deadline']) && $st['deadline'] !== '' ? parse_block_deadline($st['deadline'])[0] : null;
    $ok = 0; $skip = 0;
    try {
        poll_db()->beginTransaction();
        poll_q("INSERT INTO polls (title, description, poll_type, allow_other, show_results, hidden, deadline, created_by, created_at, imported)
           VALUES (:t,'','single',0,'after_vote',0,:dl,:by,:ca,1)",
          [':t' => mb_substr($pollTitle, 0, 255), ':dl' => $dt, ':by' => current_user(), ':ca' => now_s()]);
        $pid = (int)poll_db()->lastInsertId();
        $stQ = poll_db()->prepare("INSERT INTO poll_questions (poll_id, title, poll_type, allow_other, sort_order) VALUES (:pid, :t, :ty, :ao, :so)");
        $stO = poll_db()->prepare("INSERT INTO poll_options (poll_id, question_id, label, sort_order) VALUES (:pid, :qid, :l, :so)");
        foreach ($blocks as $qi => $b) {
            if (!empty($b['err'])) { $skip++; continue; }
            $stQ->execute([':pid' => $pid, ':t' => mb_substr($b['q'], 0, 255), ':ty' => $b['type'],
                ':ao' => !empty($b['allow_other']) ? 1 : 0, ':so' => $qi]);
            $qid = (int)poll_db()->lastInsertId();
            $n = 0;
            foreach ($b['opts'] as $o) { $stO->execute([':pid' => $pid, ':qid' => $qid, ':l' => mb_substr((string)$o, 0, 190), ':so' => $n]); $n++; }
            $ok++;
        }
        poll_db()->commit();
    } catch (Exception $ex) {
        if (poll_db()->inTransaction()) { poll_db()->rollBack(); }
        render_import_step3(0, count($blocks), $pollTitle); exit;
    }
    render_import_step3($ok, $skip, $pollTitle);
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
