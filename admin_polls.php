<?php
/**
 * Админка раздела «Анонимные опросы»: список всех опросов (включая скрытые),
 * закрыть/открыть/удалить, настройка «кто может создавать».
 * Гейт: только логины из config_polls.php → admins.
 */

require __DIR__ . '/src/bootstrap.php';
require __DIR__ . '/src/views.php';

$user = require_user();
if (!poll_is_admin($user)) { render_no_access(); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    if ($act === 'close') {
        poll_q("UPDATE polls SET closed = 1 WHERE id = :id", [':id' => $id]);
        flash('ok', 'Опрос закрыт.');
    } elseif ($act === 'open') {
        poll_q("UPDATE polls SET closed = 0 WHERE id = :id", [':id' => $id]);
        flash('ok', 'Опрос открыт.');
    } elseif ($act === 'delete') {
        poll_db()->beginTransaction();
        poll_q("DELETE FROM poll_questions WHERE poll_id = :id", [':id' => $id]);
        poll_q("DELETE FROM poll_options WHERE poll_id = :id", [':id' => $id]);
        poll_q("DELETE FROM poll_votes   WHERE poll_id = :id", [':id' => $id]);
        poll_q("DELETE FROM poll_voters  WHERE poll_id = :id", [':id' => $id]);
        poll_q("DELETE FROM polls        WHERE id = :id", [':id' => $id]);
        poll_db()->commit();
        flash('ok', 'Опрос удалён вместе с голосами.');
    } elseif ($act === 'creator_mode') {
        poll_q("UPDATE poll_settings SET value = :v WHERE k = 'creator_mode'",
          [':v' => (($_POST['mode'] ?? '') === 'all') ? 'all' : 'admins']);
        flash('ok', 'Настройка сохранена.');
    }
    header('Location: ' . $_SERVER['SCRIPT_NAME']);
    exit;
}

$mode = creator_mode();
$rows = poll_q("SELECT p.id, p.title, p.hidden, p.closed, p.deadline, p.created_by, p.created_at, p.imported,
                  (SELECT COUNT(*) FROM poll_voters v WHERE v.poll_id = p.id) voters,
                  (SELECT COUNT(*) FROM poll_options o WHERE o.poll_id = p.id) opts
           FROM polls p ORDER BY p.created_at DESC, p.id DESC")->fetchAll();

$tr = '';
foreach ($rows as $r) {
    $tr .= '<tr><td>' . e($r['title']) . ($r['hidden'] ? ' <span class="pbadge phidden">по ссылке</span>' : '')
        . '</td><td>' . e(creator_label((string)$r['created_by'])) . '</td><td>' . e(fmt_dt($r['created_at'])) . '</td>'
        . '<td>' . e($r['deadline'] ? fmt_dt($r['deadline']) : '—') . '</td>'
        . '<td style="text-align:end">' . (int)$r['voters'] . ' / ' . (int)$r['opts'] . '</td>'
        . '<td>' . ($r['closed'] ? '<span class="pbadge pclosed">закрыт</span>' : '<span class="pbadge pactive">активен</span>') . '</td>'
        . '<td class="pnowrap">'
        . '<a class="plink" href="' . e(poll_self()) . '?page=poll&amp;id=' . (int)$r['id'] . '">открыть</a> · '
        . '<form method="post" style="display:inline">' . csrf_field()
        . '<input type="hidden" name="action" value="' . ($r['closed'] ? 'open' : 'close') . '">'
        . '<input type="hidden" name="id" value="' . (int)$r['id'] . '">'
        . '<button type="submit" class="plink pbtn-link">' . ($r['closed'] ? 'открыть' : 'закрыть') . '</button></form> · '
        . '<form method="post" style="display:inline" data-confirm="Удалить опрос и все голоса безвозвратно?">' . csrf_field()
        . '<input type="hidden" name="action" value="delete">'
        . '<input type="hidden" name="id" value="' . (int)$r['id'] . '">'
        . '<button type="submit" class="plink pbtn-link pdanger">удалить</button></form>'
        . '</td></tr>';
}

$settings = '<div class="ppanel" style="margin-top:18px"><h2 class="ph2" style="font-size:16px">Настройки</h2>'
    . '<form method="post" class="pform">' . csrf_field()
    . '<input type="hidden" name="action" value="creator_mode">'
    . '<label style="margin-top:0">Кто может создавать опросы</label>'
    . '<select name="mode"><option value="admins"' . ($mode === 'admins' ? ' selected' : '') . '>Только администраторы</option>'
    . '<option value="all"' . ($mode === 'all' ? ' selected' : '') . '>Все сотрудники</option></select>'
    . '<div class="pactions"><button class="pbtn pprimary" type="submit">Сохранить</button></div>'
    . '</form><p class="pmut" style="font-size:12.5px">Список администраторов задаётся в src/config_polls.php (ключ admins).</p></div>';

$okMsg = flash('ok');
$content = '<a class="pbacklink" href="' . e(poll_self()) . '?page=list">← К списку анонимных опросов</a>'
    . ($okMsg !== null ? '<div class="pnote pok">' . e($okMsg) . '</div>' : '')
    . '<div class="ppanel"><h2 class="ph2">Все опросы (админка)</h2>'
    . '<table class="pptable"><tr><th>Опрос</th><th>Создал</th><th>Создан</th><th>Дедлайн</th>'
    . '<th style="text-align:end">голосов / вариантов</th><th>Статус</th><th>Действия</th></tr>'
    . ($tr === '' ? '<tr><td colspan="7" class="pmut">Опросов пока нет</td></tr>' : $tr)
    . '</table></div>' . $settings;

echo shell('Админка · Анонимные опросы', $content);
