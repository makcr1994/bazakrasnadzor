<?php
/**
 * HTML-шаблоны раздела «Анонимные опросы». Весь пользовательский вывод — через e().
 * Стили: assets/polls.css (отдаются через polls.php?page=css), JS: polls.js.
 */

function poll_self(): string { return (string)poll_cfg('self_url', '/polls.php'); }

function shell(string $title, string $content): string {
    $qUrl = e((string)poll_cfg('questions_url', '/announcements.php'));
    $sUrl = e(poll_self());
    $css  = e(poll_self()) . '?page=css&v=793';
    $js   = e(poll_self()) . '?page=js&v=793';

    // Каркас сайта: head_end.php (шрифты, FontAwesome, css/style_new.css),
    // header.php (общая шапка с меню и переключателем темы), footer.php.
    // В смоук-режиме файлов сайта нет — каркас просто не подключается.
    $headExtra = '';
    if (is_file(__DIR__ . '/../head_end.php')) {
        ob_start(); include __DIR__ . '/../head_end.php'; $headExtra = ob_get_clean();
    }
    $headerHtml = '';
    if (is_file(__DIR__ . '/../header.php')) {
        ob_start(); include __DIR__ . '/../header.php'; $headerHtml = ob_get_clean();
    }
    $footerHtml = '';
    if (is_file(__DIR__ . '/../footer.php')) {
        ob_start(); include __DIR__ . '/../footer.php'; $footerHtml = ob_get_clean();
    }

    return '<!DOCTYPE html><html lang="ru"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . e($title) . ' | База знаний</title>'
        . $headExtra
        . '<link rel="stylesheet" href="' . $css . '"></head><body>'
        . '<div class="noise"></div><div class="glow-orb orb-1"></div><div class="glow-orb orb-2"></div>'
        . $headerHtml
        . '<main><div class="container">'
        . '<div class="hero polls-hero">'
        . '<div class="hero-tag"><i class="fas fa-poll" aria-hidden="true"></i> анонимные опросы</div>'
        . '<h1 class="hero-title">Анонимные <span class="hero-accent">опросы</span></h1>'
        . '<p class="hero-desc">Голосования коллектива. Результаты показываются только в агрегированном виде — кто как голосовал, нигде не фиксируется.</p>'
        . '</div>'
        . '<nav class="qa-tabs"><a href="' . $qUrl . '"><i class="fas fa-comment-dots" aria-hidden="true"></i> Анонимные вопросы</a>'
        . '<a class="is-active" href="' . $sUrl . '"><i class="fas fa-poll" aria-hidden="true"></i> Анонимные опросы</a></nav>'
        . $content
        . '</div></main>'
        . $footerHtml
        . '<script src="' . $js . '"></script></body></html>';
}

/* =============== Список =============== */

function render_list(string $user, array $polls, string $filter, string $sort, string $qs, bool $mine, array $kpi, int $totalVisible): void {
    $okMsg = flash('ok'); $errMsg = flash('err');
    $kpiHtml = '<div class="pkpis">'
        . kpi('📊', (string)$kpi['active'], 'активных опросов')
        . kpi('🗳️', (string)$kpi['votes'], 'всего голосов')
        . kpi('✅', (string)$kpi['closed'], 'завершённых')
        . kpi('🙋', $kpi['mine_voted'] . ' из ' . count($polls), 'ваше участие')
        . '</div>';

    $seg = '';
    foreach (['active' => 'Активные', 'closed' => 'Завершённые', 'all' => 'Все'] as $k => $lbl) {
        $seg .= '<a class="psegbtn' . ($filter === $k ? ' psegon' : '') . '" href="' . e(poll_self()) . '?page=list&amp;filter=' . $k . '">' . $lbl . '</a>';
    }
    $toolbar = '<div class="ptoolbar">'
        . '<form method="get" action="' . e(poll_self()) . '" class="psearchform">'
        . '<input type="hidden" name="page" value="list"><input type="hidden" name="filter" value="' . e($filter) . '">'
        . '<input type="text" name="q" class="psearch" placeholder="Поиск по опросам…" value="' . e($qs) . '">'
        . '<select name="sort" class="psel" onchange="this.form.submit()">'
        . '<option value="new"' . ($sort === 'new' ? ' selected' : '') . '>Сначала новые</option>'
        . '<option value="votes"' . ($sort === 'votes' ? ' selected' : '') . '>По числу участников</option>'
        . '</select>'
        . '<label class="pcheck"><input type="checkbox" name="mine" value="1"' . ($mine ? ' checked' : '') . '> Мои опросы</label>'
        . '<button class="pbtn" type="submit">Показать</button>'
        . '</form>'
        . '<div class="pspacer"></div>'
        . '<div class="pseg">' . $seg . '</div>'
        . '<div class="pactions">'
        . '<a class="pbtn" href="' . e(poll_self()) . '?page=import">⬇ Импорт из Excel</a>'
        . (can_create() ? '<a class="pbtn pprimary" href="' . e(poll_self()) . '?page=create">+ Создать опрос</a>' : '')
        . '</div></div>';

    $cards = '';
    foreach ($polls as $p) {
        $cards .= poll_card($p, poll_is_admin($user));
    }
    if ($polls === []) { $cards = '<div class="pempty">Опросов по вашему запросу не найдено</div>'; }

    $body = $kpiHtml . $toolbar
        . ($okMsg !== null ? '<div class="pnote pok">' . e($okMsg) . '</div>' : '')
        . ($errMsg !== null ? '<div class="pnote perr">' . flash_err_text($errMsg) . '</div>' : '')
        . '<div class="pgrid">' . $cards . '</div>'
        . '<div class="pnote2">Всего опросов в разделе: ' . (int)$totalVisible . '. Голосование анонимно: кто как голосовал — нигде не фиксируется.</div>';

    echo shell('Анонимные опросы', $body);
}

function flash_err_text(string $code): string {
    if ($code === 'already') { return 'Вы уже голосовали в этом опросе.'; }
    if ($code === 'all') { return 'Ответьте на все вопросы: выберите вариант в каждом из них.'; }
    return $code;
}

function kpi(string $ic, string $num, string $lbl): string {
    return '<div class="pkpi"><div class="pkpi-ic">' . $ic . '</div><div><b>' . e($num) . '</b><span>' . e($lbl) . '</span></div></div>';
}

function poll_card(array $p, bool $admin): string {
    $pid = (int)$p['id'];
    $closed = (bool)$p['is_closed'];
    $opts = get_card_options($pid);
    $tot = array_sum(array_map('intval', array_column($opts, 'cnt')));
    $status = $closed
        ? '<span class="pbadge pclosed">завершён</span>'
        : '<span class="pbadge pactive">активен</span>';
    $dlLeft = '';
    if (!$closed && !empty($p['deadline'])) {
        $n = days_left((string)$p['deadline']);
        if ($n !== null && $n <= 3) { $dlLeft = '<span class="pbadge psoon">заканчивается через ' . max(0, $n) . ' дн.</span>'; }
    }
    $voted = !empty($p['voted']) ? '<span class="pbadge pvoted">вы уже голосовали</span>' : '';
    $hiddenTag = $p['hidden'] ? '<span class="pbadge phidden">только по ссылке</span>' : '';
    $mini = '';
    if ($tot > 0 && ($closed || $p['show_results'] === 'after_vote')) {
        $mini = '<div class="pmini">';
        foreach ($opts as $i => $o) { $mini .= '<div style="width:' . round(100 * (int)$o['cnt'] / $tot, 2) . '%;background:' . poll_color($i) . '"></div>'; }
        $mini .= '</div>';
    }
    $creator = (string)($p['created_by'] ?? '');
    return '<div class="pcard" onclick="location.href=\'' . e(poll_self()) . '?page=poll&amp;id=' . $pid . '\'">'
        . '<h3>' . poll_type_ic($p) . '<span>' . e($p['title']) . '</span></h3>'
        . '<div class="pmeta">' . $status . $dlLeft . $hiddenTag . $voted
        . '<span>' . (int)($p['voters_n'] ?? 0) . ' проголосовало</span></div>'
        . $mini
        . '<div class="pcfoot"><span><span class="pavatar">' . e(initials(creator_label($creator))) . '</span> '
        . e(creator_label($creator)) . ($p['imported'] ? ' · импорт Excel' : '') . '</span>'
        . ($admin ? '<a class="plink" href="' . e(poll_self()) . '?page=admin" onclick="event.stopPropagation()">админка</a>' : '<span class="pmut">открыть →</span>')
        . '</div></div>';
}

function poll_type_ic(array $p): string {
    return $p['poll_type'] === 'single'
        ? '<span class="ptypeic" title="Один ответ">◉</span>'
        : '<span class="ptypeic" title="Несколько ответов">☑</span>';
}

function initials(string $name): string {
    $parts = preg_split('/\s+/u', trim($name));
    $s = '';
    foreach ((array)$parts as $w) { if ($w !== '') { $s .= mb_substr($w, 0, 1); } if (mb_strlen($s) >= 2) { break; } }
    return mb_strtoupper($s !== '' ? $s : '—');
}

function poll_color(int $i): string {
    $pal = ['#2e5d9e', '#3f8f6b', '#c47a3a', '#7a5ba8', '#3a9ab8', '#a83a5b'];
    return $pal[$i % count($pal)];
}

/* =============== Страница опроса =============== */

function render_detail(string $user, array $p, array $questions, bool $voted, bool $closed, bool $showResults, int $voters): void {
    $pid = (int)$p['id'];
    $okMsg = flash('ok'); $errCode = flash('err'); $errMsg = $errCode !== null ? flash_err_text($errCode) : null;
    $isOwner = (string)($p['created_by'] ?? '') === $user;
    $isAdmin = poll_is_admin($user);
    $nq = count($questions);
    $nqWord = $nq === 1 ? 'вопрос' : ($nq < 5 ? 'вопроса' : 'вопросов');

    $status = $closed ? '<span class="pbadge pclosed">завершён</span>' : '<span class="pbadge pactive">активен</span>';
    $dlLeft = '';
    if (!$closed && !empty($p['deadline'])) {
        $n = days_left((string)$p['deadline']);
        if ($n !== null && $n <= 3) { $dlLeft = '<span class="pbadge psoon">заканчивается через ' . max(0, $n) . ' дн.</span>'; }
    }
    $meta = '<div class="pmeta" style="margin-bottom:14px">' . $status . $dlLeft
        . '<span class="pbadge pnum2">' . $nq . ' ' . $nqWord . '</span>'
        . ($p['hidden'] ? '<span class="pbadge phidden">только по ссылке</span>' : '')
        . ($voted ? '<span class="pbadge pvoted">вы уже голосовали</span>' : '') . '</div>';

    $body = '';
    if (!$voted && !$closed) {
        $qBlocks = '';
        foreach ($questions as $i => $q) {
            $qid = (int)$q['id'];
            $inp = $q['poll_type'] === 'single' ? 'radio' : 'checkbox';
            $inpName = 'vote[' . $qid . ']' . ($q['poll_type'] === 'multi' ? '[]' : '');
            $rows = '';
            foreach ($q['opts'] as $o) {
                $rows .= '<label class="popt"><input type="' . $inp . '" name="' . $inpName . '" value="' . (int)$o['id'] . '">'
                    . '<span class="plbl">' . e($o['label']) . '</span></label>';
            }
            if (!empty($q['allow_other'])) {
                $rows .= '<label class="popt pdashed"><input type="' . $inp . '" name="' . $inpName . '" value="other">'
                    . '<span class="plbl pmut">Другое — вписать свой вариант:</span></label>'
                    . '<div class="potherwrap"><input type="text" name="other[' . $qid . ']" maxlength="190" placeholder="Ваш вариант"></div>';
            }
            $maxNote = $q['poll_type'] === 'multi' && !empty($q['max_choices'])
                ? ' <span class="pmut">(не более ' . (int)$q['max_choices'] . ')</span>' : '';
            $qBlocks .= '<div class="pquestion vote"'
                . (($q['poll_type'] === 'multi' && !empty($q['max_choices'])) ? ' data-max="' . (int)$q['max_choices'] . '"' : '') . '>'
                . '<div class="pq-title">' . ($nq > 1 ? ($i + 1) . '. ' : '') . e($q['title']) . $maxNote . '</div>'
                . $rows . '</div>';
        }
        $body = '<form method="post" action="' . e(poll_self()) . '?page=poll&amp;id=' . $pid . '" id="pvoteForm">'
            . poll_csrf_field()
            . '<input type="hidden" name="action" value="vote">'
            . '<input type="hidden" name="poll_id" value="' . $pid . '">'
            . $qBlocks
            . '<div style="margin-top:16px"><button class="pbtn pprimary" type="submit">Проголосовать</button>'
            . '<span class="pmut" style="margin-left:10px;font-size:13px">Голос анонимный, повторное голосование невозможно</span></div>'
            . '</form>';
    } else {
        $body = '<p class="pmut">' . ($voted ? 'Вы уже голосовали в этом опросе.' : 'Опрос завершён.') . '</p>';
    }

    if ($showResults) {
        $resBlocks = '';
        foreach ($questions as $i => $q) {
            $opts = $q['opts'];
            $tot = array_sum(array_map('intval', array_column($opts, 'cnt')));
            $maxV = 0;
            foreach ($opts as $o) { $maxV = max($maxV, (int)$o['cnt']); }
            $rows = '';
            foreach ($opts as $oi => $o) {
                $cnt = (int)$o['cnt'];
                $pct = $tot > 0 ? (int)round(100 * $cnt / $tot) : 0;
                $winner = $cnt === $maxV && $cnt > 0;
                $rows .= '<div class="presult"><div class="pr-top"><span class="pr-l"><span class="pdot" style="background:' . poll_color($oi) . '"></span>'
                    . '<span' . ($winner ? ' class="pwinner"' : '') . '>' . e($o['label']) . ($winner ? ' — лидирует' : '') . '</span></span>'
                    . '<span>' . $cnt . ' · ' . $pct . '%</span></div>'
                    . '<div class="pbar"><div style="width:' . $pct . '%;background:' . poll_color($oi) . '"></div></div></div>';
            }
            $resBlocks .= ($nq > 1 ? '<div class="pq-title" style="margin-top:14px">' . ($i + 1) . '. ' . e($q['title']) . '</div>' : '') . $rows;
        }
        $body .= '<hr><h3 class="ph3">Результаты</h3>' . $resBlocks
            . '<p class="pmut" style="font-size:13px">Участников: ' . (int)$voters . '. '
            . ($nq > 1 ? 'В опросе ' . $nq . ' ' . $nqWord . '. ' : '')
            . 'Голоса анонимны — кто как голосовал, нигде не фиксируется.</p>';
    } else {
        $body .= '<p class="pmut" style="font-size:13px;margin-top:14px">'
            . ($p['show_results'] === 'creator' ? 'Результаты видны только создателю опроса и администраторам.' : 'Результаты появятся '
            . ($p['show_results'] === 'after_close' ? 'после закрытия опроса' : 'после вашего голосования') . '.')
            . ' Уже участвуют: ' . (int)$voters . '.</p>';
    }

    // Донат: для опроса с одним вопросом — как раньше; для нескольких — круг с числом участников.
    $donut = '';
    if ($showResults) {
        $totAll = 0;
        foreach ($questions as $q) { foreach ($q['opts'] as $o) { $totAll += (int)$o['cnt']; } }
        if ($nq === 1 && $totAll > 0) {
            $opts = $questions[0]['opts'];
            $tot = $totAll;
            $stops = []; $acc = 0.0;
            foreach ($opts as $oi => $o) {
                $end = $acc + 100.0 * (int)$o['cnt'] / $tot;
                $stops[] = poll_color($oi) . ' ' . round($acc, 2) . '% ' . round($end, 2) . '%';
                $acc = $end;
            }
            $stops[] = 'var(--ppanel2) ' . round($acc, 2) . '% 100%';
            $legend = '';
            foreach ($opts as $oi => $o) {
                $legend .= '<div><span class="pdot" style="background:' . poll_color($oi) . '"></span><span style="flex:1">' . e($o['label']) . '</span><b>' . (int)$o['cnt'] . '</b></div>';
            }
            $donut = '<div class="pdonut" style="background:conic-gradient(' . e(implode(',', $stops)) . ')">'
                . '<div class="pdonut-c"><b>' . (int)$voters . '</b><span>' . ((string)$questions[0]['poll_type'] === 'multi' ? 'участников' : 'голосов') . '</span></div></div>'
                . '<div class="plegend">' . $legend . '</div>';
        } elseif ($nq > 1 && $totAll > 0) {
            $donut = '<div class="pdonut" style="background:conic-gradient(var(--accent) 0% 100%)">'
                . '<div class="pdonut-c"><b>' . (int)$voters . '</b><span>участников</span></div></div>';
        } else {
            $donut = '<div class="pmut" style="text-align:center;padding:20px 0">Пока нет голосов</div>';
        }
    }

    $aside = '<div class="paside"><h4 style="margin:0 0 8px;font-size:14px">Распределение</h4>' . $donut
        . '<hr class="phr"><div class="paside-info">'
        . '<div>Вопросов: ' . $nq . '</div>'
        . '<div>Создал: ' . e(creator_label((string)($p['created_by'] ?? ''))) . '</div>'
        . '<div>Дедлайн: ' . (fmt_dt($p['deadline']) !== '' ? e(fmt_dt($p['deadline'])) : 'без дедлайна') . '</div>'
        . '<div>Источник: ' . e($p['imported'] ? 'импорт из Excel' : 'создан на сайте') . '</div>'
        . '<div>Результаты: ' . e($p['show_results'] === 'creator' ? 'только создателю' : ($p['show_results'] === 'after_close' ? 'всем после завершения' : 'всем после голосования')) . '</div></div>'
        . '<div class="pactions" style="margin-top:14px">'
        . '<button class="pbtn" type="button" data-copy="' . e(poll_self()) . '?page=poll&amp;id=' . $pid . '">🔗 Скопировать ссылку</button>'
        . (($isOwner || $isAdmin) && !$closed
            ? '<form method="post" action="' . e(poll_self()) . '?page=poll&amp;id=' . $pid . '" style="display:inline">'
              . poll_csrf_field() . '<input type="hidden" name="action" value="close"><input type="hidden" name="poll_id" value="' . $pid . '">'
              . '<button class="pbtn" type="submit">Завершить досрочно</button></form>'
            : '')
        . ($isOwner || $isAdmin
            ? '<form method="post" action="' . e(poll_self()) . '?page=poll&amp;id=' . $pid . '" style="display:inline" data-confirm="Удалить опрос безвозвратно? Вместе с ним удалятся все голоса.">'
              . poll_csrf_field() . '<input type="hidden" name="action" value="delete"><input type="hidden" name="poll_id" value="' . $pid . '">'
              . '<button class="pbtn" type="submit">Удалить опрос</button></form>'
            : '')
        . (poll_is_admin($user) ? '<a class="pbtn" href="' . e(poll_self()) . '?page=admin">Админка</a>' : '')
        . '</div></div>';

    $content = '<a class="pbacklink" href="' . e(poll_self()) . '?page=list">← К списку анонимных опросов</a>'
        . '<div class="pdgrid"><div class="ppanel"><h2 class="ph2">' . e($p['title']) . '</h2>'
        . ((string)$p['description'] !== '' ? '<p class="pmut">' . e((string)$p['description']) . '</p>' : '')
        . $meta . $body . '</div>' . $aside . '</div>'
        . '<div class="pnote2">Прямая ссылка: ' . e(poll_self()) . '?page=poll&id=' . $pid . '</div>';

    $flashes = '';
    if ($okMsg !== null) { $flashes = '<div class="pnote pok">' . e($okMsg) . '</div>'; }
    elseif ($errMsg !== null) { $flashes = '<div class="pnote perr">' . e($errMsg) . '</div>'; }

    echo shell($p['title'], $flashes . $content);
}

/* =============== Создание =============== */

function render_create(string $user, string $errors, array $d): void {
    $val = function (string $k) use ($d) { return isset($d[$k]) ? e((string)$d[$k]) : ''; };
    $qsIn = isset($d['q']) && is_array($d['q']) ? $d['q'] : [];
    if ($qsIn === []) { $qsIn = [0 => ['title' => '', 'type' => 'single', 'maxc' => '', 'opts' => ['', '', ''], 'allow_other' => 0]]; }
    $qsHtml = '';
    foreach ($qsIn as $qi => $q) {
        $qTitle = (string)($q['title'] ?? '');
        $qType = (($q['type'] ?? 'single') === 'multi') ? 'multi' : 'single';
        $qMax = (string)($q['maxc'] ?? '');
        $qOther = !empty($q['allow_other']);
        $optsIn = (array)($q['opts'] ?? []);
        $optsIn = array_values($optsIn);
        while (count($optsIn) < 3) { $optsIn[] = ''; }
        $rows = '';
        foreach ($optsIn as $oi => $o) {
            $n = $oi + 1;
            $rows .= '<div class="prowopt"><span class="pmut">' . $n . '.</span>'
                . '<input type="text" name="q[' . $qi . '][opts][]" maxlength="190" placeholder="Вариант ' . $n . '" value="' . e((string)$o) . '">'
                . '<button type="button" class="prm" data-rm="1">✕</button></div>';
        }
        $qsHtml .= '<div class="pquestion qcreate" data-qi="' . (int)$qi . '">'
            . '<div class="pq-head"><span class="pq-num">Вопрос ' . ($qi + 1) . '</span>'
            . ($qi > 0 ? '<button type="button" class="pqrm" data-rmq="1" title="Удалить вопрос">✕</button>' : '')
            . '</div>'
            . '<input type="text" class="pq-title-input" name="q[' . $qi . '][title]" maxlength="255" placeholder="Текст вопроса" value="' . e($qTitle) . '">'
            . '<div class="pq-row"><select class="psel" name="q[' . $qi . '][type]" data-qtype="1">'
            . '<option value="single"' . ($qType === 'single' ? ' selected' : '') . '>Один ответ</option>'
            . '<option value="multi"' . ($qType === 'multi' ? ' selected' : '') . '>Несколько ответов</option></select>'
            . '<input type="text" class="pmaxc-input" name="q[' . $qi . '][maxc]" maxlength="2" inputmode="numeric" placeholder="Лимит (напр. 2)" value="' . e($qMax) . '"' . ($qType === 'multi' ? '' : ' style="display:none"') . '>'
            . '<label class="pcheck"><input type="checkbox" name="q[' . $qi . '][allow_other]" value="1"' . ($qOther ? ' checked' : '') . '> <span>Добавить «Другое»</span></label></div>'
            . '<div class="poptRows">' . $rows . '</div>'
            . '<button type="button" class="pbtn pbtn-sm" data-addopt="1">+ Добавить вариант</button>'
            . '</div>';
    }
    $body = '<div class="ppanel pform fade"><h2 class="ph2">Создать опрос</h2>'
        . ($errors !== '' ? '<div class="pnote perr">' . e($errors) . '</div>' : '')
        . '<form method="post" action="' . e(poll_self()) . '?page=create" id="pcreateForm">'
        . poll_csrf_field() . '<input type="hidden" name="action" value="create">'
        . '<label>Название опроса *</label><input type="text" name="title" maxlength="255" required value="' . $val('title') . '">'
        . '<label>Описание (необязательно)</label><textarea name="description" maxlength="2000">' . $val('description') . '</textarea>'
        . '<label>Вопросы (минимум 1, максимум 10; в каждом — от 2 до 12 вариантов)</label>'
        . '<div id="pqs">' . $qsHtml . '</div>'
        . '<button type="button" class="pbtn" data-addq="1">+ Добавить вопрос</button>'
        . '<label>Дедлайн (необязательно)</label><input type="datetime-local" name="deadline" value="' . $val('deadline') . '">'
        . '<div class="pcheck"><input type="checkbox" name="hidden" value="1"><span>Скрыть из общего списка (доступен только по прямой ссылке)</span></div>'
        . '<label>Кому видны результаты</label><select name="show_results">'
        . '<option value="after_vote"' . ((isset($d['show_results']) && (string)$d['show_results'] === 'after_vote') || !isset($d['show_results']) ? ' selected' : '') . '>Всем — после голосования участника</option>'
        . '<option value="after_close"' . (isset($d['show_results']) && (string)$d['show_results'] === 'after_close' ? ' selected' : '') . '>Всем — только после завершения опроса</option>'
        . '<option value="creator"' . (isset($d['show_results']) && (string)$d['show_results'] === 'creator' ? ' selected' : '') . '>Только мне (создателю)</option>'
        . '</select>'
        . '<div style="margin-top:18px"><button class="pbtn pprimary" type="submit">Опубликовать</button>'
        . '<a class="pbtn" href="' . e(poll_self()) . '?page=list">Отмена</a></div>'
        . '</form><p class="pmut" style="font-size:12.5px;margin-top:12px">Часовой пояс: ' . e((string)poll_cfg('timezone', 'Europe/Krasnoyarsk')) . '.</p></div>';
    echo shell('Создать опрос', $body);
}

/* =============== Импорт =============== */

function render_import_step1(): void {
    $body = '<div class="ppanel fade"><h2 class="ph2">Импорт опроса из Excel</h2>'
        . '<div class="psteps"><div class="pstpon"></div><div></div><div></div></div>'
        . '<p class="pmut" style="font-size:13.5px">Формат .xlsx или .csv, до 5 МБ. Один файл = один опрос: '
        . 'строка, у которой заполнен только столбец A, — название опроса (например, «Название опроса: график дежурств»); '
        . 'далее строки вопросов: A — текст вопроса, B — тип («один»/«несколько»), C — дедлайн ДД.ММ.ГГГГ (достаточно указать один раз), '
        . 'D — первый вариант; продолжение вариантов — по одному в столбце D следующих строк (столбец A у них пустой). '
        . '<a href="' . e(poll_self()) . '?page=template">Скачать шаблон .xlsx</a></p>'
        . '<form method="post" action="' . e(poll_self()) . '?page=import" enctype="multipart/form-data">'
        . poll_csrf_field() . '<input type="hidden" name="action" value="import_preview">'
        . '<input type="file" name="file" accept=".xlsx,.csv" required>'
        . '<div class="pactions"><button class="pbtn pprimary" type="submit">Далее: разбор файла</button>'
        . '<a class="pbtn" href="' . e(poll_self()) . '?page=list">Отмена</a></div></form>'
        . '<p class="pmut" style="font-size:12.5px;margin-top:10px">Повторный импорт того же файла дублей не создаст: сверка по нормализованному тексту вопроса.</p></div>';
    echo shell('Импорт опроса', $body);
}

function render_import_step2(array $data): void {
    $blocks = $data['blocks'];
    $rowsHtml = '';
    $errCnt = 0;
    foreach ($blocks as $b) {
        if (!empty($b['err'])) { $errCnt++; }
        $rowsHtml .= '<tr><td>' . e($b['q']) . (empty($b['err']) ? '' : '<div class="perr">⚠ ' . e($b['err']) . '</div>')
            . '</td><td>' . e($b['type'] === 'multi' ? 'несколько' : 'один') . '</td>'
            . '<td>' . e(implode('; ', $b['opts'])) . '</td></tr>';
    }
    $okCnt = count($blocks) - $errCnt;
    $body = '<div class="ppanel fade"><h2 class="ph2">Предпросмотр</h2>'
        . '<div class="psteps"><div class="pstpon"></div><div class="pstpon"></div><div></div></div>'
        . '<p class="pmut" style="font-size:13.5px">Все распознанные вопросы попадут в <b>один</b> опрос.</p>'
        . '<table class="pptable"><tr><th>Вопрос</th><th>Тип</th><th>Варианты</th></tr>' . $rowsHtml . '</table>'
        . '<p class="poknote">Распознано вопросов: ' . count($blocks) . ', с ошибками: ' . $errCnt . '. Строки с ошибками будут пропущены.</p>'
        . '<form method="post" action="' . e(poll_self()) . '?page=import">' . poll_csrf_field()
        . '<input type="hidden" name="action" value="import_commit">'
        . '<label>Название опроса</label>'
        . '<input type="text" name="poll_title" maxlength="255" value="' . e((string)($data['title'] ?? '')) . '" placeholder="Опрос из импорта">'
        . '<p class="pmut" style="font-size:12.5px">Дедлайн: ' . e(($data['deadline'] ?? '') !== '' ? (string)$data['deadline'] : 'не задан') . '.</p>'
        . '<div class="pactions"><button class="pbtn pprimary" type="submit"' . ($okCnt === 0 ? ' disabled' : '') . '>Импортировать (' . $okCnt . ')</button>'
        . '<a class="pbtn" href="' . e(poll_self()) . '?page=import">Назад</a>'
        . '<a class="pbtn" href="' . e(poll_self()) . '?page=list">Отмена</a></div></form></div>';
    echo shell('Импорт опроса — предпросмотр', $body);
}

function render_import_step3(int $ok, int $skip, string $title): void {
    $body = '<div class="ppanel fade"><h2 class="ph2">Готово</h2>'
        . '<div class="psteps"><div class="pstpon"></div><div class="pstpon"></div><div class="pstpon"></div></div>'
        . '<p class="poknote">Импортировано вопросов: ' . (int)$ok . ' в опрос «' . e($title) . '». Пропущено с ошибками: ' . (int)$skip . '.</p>'
        . '<a class="pbtn pprimary" href="' . e(poll_self()) . '?page=list">К списку опросов</a></div>';
    echo shell('Импорт опроса — готово', $body);
}

function render_no_access(): void {
    http_response_code(403);
    echo shell('Нет доступа', '<div class="ppanel fade"><h2 class="ph2">Недостаточно прав</h2>'
        . '<p>Создание и импорт опросов доступно только администраторам. Настройку «кто может создавать» меняет админ в <a href="' . e(poll_self()) . '?page=admin">админке</a>.</p></div>');
}
