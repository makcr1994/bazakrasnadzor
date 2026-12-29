/* Анонимные опросы — интерактив (v79: опрос из нескольких вопросов; v79.4: имена полей динамических вариантов и вопросов) */
(function () {
    'use strict';

    function $sel(sel, root) { return (root || document).querySelector(sel); }
    function $all(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }

    /* ---------- Форма создания: динамические вопросы ---------- */
    function renumber() {
        var qs = $all('#pqs .qcreate');
        qs.forEach(function (q, i) {
            q.setAttribute('data-qi', i);
            $all('input,select,button', q).forEach(function (el) {
                var n = el.getAttribute('name');
                if (!n) return;
                el.setAttribute('name', n.replace(/^q\[\d+\]/, 'q[' + i + ']'));
            });
            var num = $sel('.pq-num', q);
            if (num) { num.textContent = 'Вопрос ' + (i + 1); }
            var rm = $sel('[data-rmq]', q);
            if (rm) { rm.style.display = i === 0 ? 'none' : ''; }
        });
    }

    function addOptionRow(q) {
        var rows = $sel('.poptRows', q);
        if (!rows) return;
        if ($all('.prowopt', rows).length >= 12) return;
        var qi = q.getAttribute('data-qi');
        if (!qi) { qi = '0'; }
        var div = document.createElement('div');
        div.className = 'prowopt';
        div.innerHTML = '<span class="pmut">' + ($all('.prowopt', rows).length + 1) + '.</span>'
            + '<input type="text" name="q[' + qi + '][opts][]" maxlength="190" placeholder="Вариант">'
            + '<button type="button" class="prm" data-rm="1">✕</button>';
        rows.appendChild(div);
        renumber();
    }

    function addQuestion() {
        var qs = $all('#pqs .qcreate');
        if (qs.length >= 10) return;
        var div = document.createElement('div');
        div.className = 'pquestion qcreate';
        div.setAttribute('data-qi', String(qs.length));
        var N = qs.length;
        div.innerHTML = '<div class="pq-head"><span class="pq-num">Вопрос ' + (qs.length + 1) + '</span>'
            + '<button type="button" class="pqrm" data-rmq="1" title="Удалить вопрос">✕</button></div>'
            + '<input type="text" class="pq-title-input" name="q[' + N + '][title]" maxlength="255" placeholder="Текст вопроса">'
            + '<div class="pq-row"><select class="psel" name="q[' + N + '][type]" data-qtype="1">'
            + '<option value="single">Один ответ</option><option value="multi">Несколько ответов</option></select>'
            + '<input type="text" class="pmaxc-input" name="q[' + N + '][maxc]" maxlength="2" inputmode="numeric" placeholder="Лимит (напр. 2)" style="display:none">'
            + '<label class="pcheck"><input type="checkbox" name="q[' + N + '][allow_other]" value="1"> <span>Добавить «Другое»</span></label></div>'
            + '<div class="poptRows"></div>'
            + '<button type="button" class="pbtn pbtn-sm" data-addopt="1">+ Добавить вариант</button>';
        var box = $sel('#pqs');
        if (!box) return;
        box.appendChild(div);
        for (var k = 0; k < 2; k++) { addOptionRow(div); }
        renumber();
        syncType(div);
    }

    function syncType(q) {
        var sel = $sel('[data-qtype]', q);
        var mx = $sel('.pmaxc-input', q);
        if (sel && mx) { mx.style.display = sel.value === 'multi' ? '' : 'none'; }
    }

    function removeOptionRow(row) {
        var q = row.closest('.qcreate');
        var rows = q ? $all('.prowopt', $sel('.poptRows', q)) : [];
        if (rows.length <= 2) return;
        row.remove();
        renumber();
    }

    function removeQuestion(btn) {
        var q = btn.closest('.qcreate');
        if (!q) return;
        if ($all('#pqs .qcreate').length <= 1) return;
        q.remove();
        renumber();
    }

    function bindCreateForm() {
        var box = $sel('#pqs');
        if (!box) return;
        // v79.3: слушаем всю форму — кнопка «+ Добавить вопрос» лежит вне #pqs.
        var host = $sel('#pcreateForm') || box;
        host.addEventListener('click', function (e) {
            var t = e.target;
            if (t.closest('[data-addq]')) { addQuestion(); return; }
            if (t.closest('[data-addopt]')) { addOptionRow(t.closest('.qcreate')); return; }
            var rm = t.closest('[data-rm]');
            if (rm) { removeOptionRow(rm.closest('.prowopt')); return; }
            var rmq = t.closest('[data-rmq]');
            if (rmq) { removeQuestion(rmq); return; }
        });
        host.addEventListener('change', function (e) {
            if (e.target.hasAttribute('data-qtype')) { syncType(e.target.closest('.qcreate')); }
        });
        renumber();
    }

    /* ---------- Голосование: все вопросы отвечены ---------- */
    function groupsFromForm(form) {
        var groups = {};
        $all('input[type=radio], input[type=checkbox]', form).forEach(function (i) {
            var m = /^vote\[(\d+)\]/.exec(i.name);
            if (!m) return;
            var qid = m[1];
            if (!groups[qid]) { groups[qid] = { q: $sel('.pquestion[data-max="' + qid + '"]') || null, inputs: [] }; }
            groups[qid].inputs.push(i);
        });
        return groups;
    }

    function allAnswered(form) {
        var groups = groupsFromForm(form);
        var qids = Object.keys(groups);
        if (!qids.length) return false;
        for (var k = 0; k < qids.length; k++) {
            var any = groups[qids[k]].inputs.some(function (i) { return i.checked; });
            if (!any) return false;
        }
        return true;
    }

    function refresh(form) {
        var btn = $sel('button[type=submit]', form);
        if (btn) { btn.disabled = !allAnswered(form); }
        bindPerQuestionLimits(form);
    }

    function bindPerQuestionLimits(form) {
        var groups = groupsFromForm(form);
        Object.keys(groups).forEach(function (qid) {
            var isMulti = groups[qid].inputs.filter(function (i) { return i.type === 'checkbox'; });
            var q = isMulti.length ? isMulti[0].closest('.pquestion') : null;
            if (!q) return;
            var max = parseInt(q.getAttribute('data-max') || '', 10);
            if (!max) return;
            var normalChecked = isMulti.filter(function (i) { return i.checked && i.value !== 'other'; }).length;
            isMulti.forEach(function (i) {
                if (!i.checked && normalChecked >= max) { i.disabled = true; } else { i.disabled = false; }
            });
        });
    }

    function bindVoteForm() {
        var form = $sel('#pvoteForm');
        if (!form) return;
        refresh(form);
        form.addEventListener('change', function () { refresh(form); });
    }

    /* ---------- Общее: копирование ссылки, подтверждения ---------- */
    function bindCommon() {
        $all('[data-copy]').forEach(function (el) {
            el.addEventListener('click', function (e) {
                e.preventDefault();
                var txt = el.getAttribute('data-copy');
                if (navigator.clipboard) { navigator.clipboard.writeText(txt); }
                else {
                    var ta = document.createElement('textarea');
                    ta.value = txt; document.body.appendChild(ta); ta.select();
                    document.execCommand('copy'); document.body.removeChild(ta);
                }
                if (el.dataset.copied !== '1') {
                    el.dataset.copied = '1';
                    var old = el.textContent;
                    el.textContent = 'Скопировано';
                    setTimeout(function () { el.textContent = old; el.dataset.copied = ''; }, 1600);
                }
            });
        });
        $all('form[data-confirm]').forEach(function (f) {
            f.addEventListener('submit', function (e) {
                if (!window.confirm(f.getAttribute('data-confirm'))) { e.preventDefault(); }
            });
        });
    }

    function init() {
        bindCreateForm();
        bindVoteForm();
        bindCommon();
    }

    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); }
    else { init(); }

    window.__pollsAllAnswered = allAnswered;
})();
