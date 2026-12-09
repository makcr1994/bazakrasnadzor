/* Раздел «Выдача оборудования» — клиент (патч v46).
   Внешних зависимостей нет: ES5, как в js/vacation.js. */
(function () {
    'use strict';

    var CSRF = (window.EQUIP_CSRF || '');
    var S = null;                 // состояние из api('state')
    var J_OFFSET = 0;             // журнал: сколько строк уже показано
    var C_OFFSET = 0;             // справочник: сколько строк уже показано
    var C_Q = '';
    var C_STATUS = '';
    var C_CAT = '';                 // выбранная категория (клик по карточке склада)
    var J_STATUS = '';

    /* ---------- утилиты ---------- */
    function $(sel, root) { return (root || document).querySelector(sel); }
    function $all(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }
    /* подписка, которая не падает, если элемента нет (у рядового пользователя нет админ-вкладок) */
    function on(sel, ev, fn) {
        var n = $(sel);
        if (n) { n.addEventListener(ev, fn); }
    }
    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text !== undefined && text !== null && text !== '') e.textContent = text;
        return e;
    }
    function fmtDate(iso) {
        if (!iso) return '';
        var p = String(iso).split(' ')[0].split('-');
        return p.length === 3 ? p[2] + '.' + p[1] + '.' + p[0] : String(iso);
    }
    function toast(message, kind) {
        $all('.eq-toast').forEach(function (t) { t.remove(); });
        var t = el('div', 'eq-toast' + (kind ? ' eq-toast-' + kind : ''), message);
        document.body.appendChild(t);
        setTimeout(function () { t.remove(); }, kind === 'error' ? 7000 : 4000);
    }
    function api(action, payload) {
        payload = payload || {};
        payload.action = action;
        payload.csrf = CSRF;
        return fetch('/page/equipment/api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Equipment-Request': '1' },
            body: JSON.stringify(payload),
        }).then(function (r) {
            return r.text().then(function (t) {
                var j;
                try { j = JSON.parse(t); }
                catch (e) {
                    throw { message: 'Сервер вернул нестандартный ответ (HTTP ' + r.status + '). Подробности — в логах PHP.' };
                }
                if (!r.ok) { throw j; }
                return j;
            });
        }).catch(function (err) {
            if (err && err.message) { toast(err.message, 'error'); }
            else { toast('Ошибка связи с сервером', 'error'); }
            throw err;
        });
    }

    function statusName(s) {
        return {
            pending: 'Ожидает подтверждения',
            confirmed: 'Подтверждено',
            rejected: 'Отклонено',
            returned: 'Возвращено'
        }[s] || s;
    }
    function statusBadge(s) {
        var b = el('span', 'eq-badge eq-b-' + s, statusName(s));
        return b;
    }
    function itemLabel(i) {
        var s = i.category;
        if (i.model) s += ' ' + i.model;
        if (i.inventory_no) s += ', № ' + i.inventory_no;
        return s;
    }
    var EQ_ICONS = {
        'монитор': '🖥️', 'клавиатура': '⌨️', 'мышь': '🖱️',
        'системный блок': '💻', 'гарнитура': '🎧', 'ноутбук': '💼',
        'печатные устройства': '🖨️', 'мфу': '🖨️', 'принтер': '🖨️', 'факс': '🖨️',
        'планшет': '📱', 'сканер': '📄', 'шредер': '🗑️',
        'моноблок': '📺', 'телефон': '☎️', 'прочее': '📦'
    };
    function eqIcon(cat) {
        var key = String(cat || '').toLowerCase().trim();
        if (EQ_ICONS[key]) { return EQ_ICONS[key]; }
        for (var k in EQ_ICONS) {
            if (key.indexOf(k) !== -1) { return EQ_ICONS[k]; }
        }
        return '📦';
    }
    function emptyBox(text) {
        return el('div', 'eq-empty', text);
    }
    function todayIso() {
        var d = new Date();
        var p = function (n) { return (n < 10 ? '0' : '') + n; };
        return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate());
    }

    /* ---------- вкладки ---------- */
    function switchTab(name) {
        $all('.eq-tab').forEach(function (t) { t.classList.toggle('is-active', t.dataset.tab === name); });
        $all('.eq-view').forEach(function (v) { v.classList.toggle('is-active', v.id === 'eq-view-' + name); });
        if (name === 'stock' && S) { refreshStock(true); }
    }
    $all('.eq-tab').forEach(function (t) {
        t.addEventListener('click', function () { switchTab(t.dataset.tab); });
    });

    /* ---------- мой кабинет ---------- */
    function renderKabinet() {
        var pending = S.pending || [];
        var confirmed = S.confirmed || [];
        var history = S.history || [];
        var me = S.me || {};
        console.log('[equipment] вход:', me.login || '(нет)', '| e-mail:', me.email || '(нет)', '| строк в справочнике:', me.directory_rows, '| активных выдач всего:', me.active_total);

        /* бейдж вкладки */
        var badge = $('#eq-badge-kabinet');
        if (badge) { badge.hidden = pending.length === 0; badge.textContent = String(pending.length); }

        /* баннер */
        var banner = $('#eq-banner');
        banner.innerHTML = '';
        if (pending.length) {
            var b = el('div', 'eq-banner');
            if (pending.length === 1) {
                b.appendChild(el('div', 'eq-banner-title', 'Вам выдано оборудование: ' + itemLabel(pending[0])));
            } else {
                b.appendChild(el('div', 'eq-banner-title', 'Вам выдано оборудование (' + pending.length + ' позиций) — подтвердите получение'));
            }
            b.appendChild(el('div', 'eq-banner-sub', 'Если это ваше — нажмите «Да, подтвердить». Если оборудование не ваше или его нужно вернуть — «Это не я / верну».'));
            var acts = el('div', 'eq-banner-actions');
            var ok = el('button', 'eq-btn eq-btn-primary', 'Да, подтвердить');
            ok.type = 'button';
            ok.addEventListener('click', function () { confirmIssue(pending[0].id, b); });
            acts.appendChild(ok);
            var no = el('button', 'eq-btn eq-btn-danger', 'Это не я / верну');
            no.type = 'button';
            no.addEventListener('click', function () { rejectInline(b, pending[0].id); });
            acts.appendChild(no);
            b.appendChild(acts);
            banner.appendChild(b);
        }

        if (me.active_total > 0 && !pending.length && !confirmed.length) {
            var dbg = el('div', 'eq-banner');
            dbg.appendChild(el('div', 'eq-banner-title', 'Оборудование в системе есть, но оно не привязано к вашей учётной записи.'));
            var det = 'Ключи входа: логин «' + (me.login || '—') + '»';
            if (me.email) { det += ', e-mail «' + me.email + '»'; }
            det += '. Сообщите эти данные администратору — он привяжет выдачу.';
            dbg.appendChild(el('div', 'eq-banner-sub', det));
            banner.appendChild(dbg);
        }

        /* ожидающие */
        var pl = $('#eq-pending-list');
        pl.innerHTML = '';
        if (!pending.length) { pl.appendChild(emptyBox('Все выданные вам позиции подтверждены.')); }
        else {
            pending.forEach(function (r) {
                var row = el('div', 'eq-row');
                row.appendChild(el('div', 'eq-row-main', itemLabel(r) + (r.issued_date ? ' — выдано ' + fmtDate(r.issued_date) : '')));
                if (r.issued_by_fio) { row.appendChild(el('div', 'eq-row-sub', 'Выдал: ' + r.issued_by_fio)); }
                var acts = el('div', 'eq-row-actions');
                var ok = el('button', 'eq-btn eq-btn-sm eq-btn-primary', 'Да, подтвердить');
                ok.type = 'button';
                ok.addEventListener('click', function () { confirmIssue(r.id, null); });
                var no = el('button', 'eq-btn eq-btn-sm eq-btn-danger', 'Это не я / верну');
                no.type = 'button';
                no.addEventListener('click', function () { rejectInline(row, r.id); });
                acts.appendChild(ok); acts.appendChild(no);
                row.appendChild(acts);
                if (!r.inventory_no) { row.appendChild(invForm(r)); }
                pl.appendChild(row);
            });
        }

        /* подтверждённые */
        var cl = $('#eq-confirmed-list');
        cl.innerHTML = '';
        if (!confirmed.length) { cl.appendChild(emptyBox('Пока ничего.')); }
        else {
            confirmed.forEach(function (r) {
                var row = el('div', 'eq-row');
                row.appendChild(el('div', 'eq-row-main', itemLabel(r)));
                var meta = [];
                if (r.issued_date) meta.push('выдано ' + fmtDate(r.issued_date));
                if (r.confirmed_at) meta.push('подтверждено ' + fmtDate(r.confirmed_at));
                if (!r.inventory_no) meta.push('инвентарный № не указан');
                row.appendChild(el('div', 'eq-row-sub', meta.join(' · ')));
                var st = el('div', 'eq-row-status'); st.appendChild(statusBadge(r.status)); row.appendChild(st);
                if (!r.inventory_no) { row.appendChild(invForm(r)); }
                cl.appendChild(row);
            });
        }

        /* история */
        var hl = $('#eq-history-list');
        hl.innerHTML = '';
        if (!history.length) { hl.appendChild(emptyBox('История пуста.')); }
        else {
            history.forEach(function (r) {
                var row = el('div', 'eq-row');
                row.appendChild(el('div', 'eq-row-main', itemLabel(r)));
                var when = r.returned_at ? fmtDate(r.returned_at) : (r.rejected_at ? fmtDate(r.rejected_at) : '');
                var meta = [statusName(r.status).toLowerCase()];
                if (when) meta.push(when);
                if (r.status === 'rejected' && r.reject_reason) meta.push('причина: ' + r.reject_reason);
                row.appendChild(el('div', 'eq-row-sub', meta.join(' · ')));
                var st = el('div', 'eq-row-status'); st.appendChild(statusBadge(r.status)); row.appendChild(st);
                hl.appendChild(row);
            });
        }
    }

    /* поле ввода инвентарного № сотрудником (только для единиц без номера) */
    function invForm(r) {
        var wrap = el('div', 'eq-row-actions eq-inv-form');
        var inp = el('input', 'eq-input eq-input-cell');
        inp.type = 'text';
        inp.placeholder = 'Инвентарный №';
        inp.maxLength = 100;
        var btn = el('button', 'eq-btn eq-btn-sm eq-btn-primary', 'Указать №');
        btn.type = 'button';
        btn.addEventListener('click', function () {
            var val = inp.value.trim();
            if (!val) { toast('Укажите инвентарный №', 'error'); return; }
            btn.disabled = true;
            api('set_inventory', { item_id: r.item_id, inventory_no: val }).then(function (res) {
                toast(res.message || 'Инвентарный № сохранён', 'ok');
                reloadState();
            }, function () { btn.disabled = false; });
        });
        inp.addEventListener('keydown', function (ev) {
            if (ev.key === 'Enter') { ev.preventDefault(); btn.click(); }
        });
        wrap.appendChild(inp);
        wrap.appendChild(btn);
        return wrap;
    }

    function confirmIssue(issueId) {
        api('confirm', { issue_id: issueId }).then(function (r) {
            toast(r.message || 'Подтверждено', 'ok');
            reloadState();
        });
    }

    function rejectInline(container, issueId) {
        if ($('.eq-reject-form', container)) return;
        var f = el('div', 'eq-reject-form');
        var inp = el('input');
        inp.type = 'text';
        inp.className = 'eq-input';
        inp.placeholder = 'Причина (необязательно)';
        inp.maxLength = 500;
        var ok = el('button', 'eq-btn eq-btn-sm eq-btn-danger', 'Отклонить');
        ok.type = 'button';
        ok.addEventListener('click', function () {
            api('reject', { issue_id: issueId, reject_reason: inp.value }).then(function (r) {
                toast(r.message || 'Готово', 'ok');
                reloadState();
            });
        });
        var cancel = el('button', 'eq-btn eq-btn-sm', 'Отмена');
        cancel.type = 'button';
        cancel.addEventListener('click', function () { f.remove(); });
        f.appendChild(inp); f.appendChild(ok); f.appendChild(cancel);
        container.appendChild(f);
        inp.focus();
    }

    /* ================= АДМИН ================= */

    function refreshStock(reset) {
        if (reset) C_OFFSET = 0;
        api('catalog', { offset: C_OFFSET, q: C_Q, status: C_STATUS, category: C_CAT }).then(function (r) {
            var tb = $('#eq-catalog-table tbody');
            if (reset) tb.innerHTML = '';
            r.rows.forEach(function (it) {
                tb.appendChild(catalogRow(it, false));
            });
            $('#eq-catalog-empty').hidden = !(reset && !r.rows.length);
            $('#eq-s-more').hidden = !r.has_more;
            updateExportLinks();
        });
    }

    function catalogRow(it, editing) {
        var tr = el('tr');
        if (editing) {
            ['category', 'model', 'inventory_no'].forEach(function (k) {
                var td = el('td');
                var inp = el('input', 'eq-input eq-input-cell');
                inp.value = it[k] || '';
                inp.dataset.k = k;
                if (k === 'category') inp.required = true;
                inp.maxLength = k === 'inventory_no' ? 100 : 255;
                if (it.issue_status && k !== 'model' && !(k === 'inventory_no' && !it.inventory_no)) {
                    inp.disabled = true;
                    inp.title = (k === 'inventory_no' && it.inventory_no)
                        ? 'У выданной единицы нельзя менять инвентарный № — сначала верните её на склад'
                        : 'У выданной единицы нельзя менять это поле — сначала верните её на склад';
                }
                td.appendChild(inp);
                tr.appendChild(td);
            });
            var tdS = el('td', 'eq-cell-status', it.issue_status ? statusName(it.issue_status) : 'На складе');
            tr.appendChild(tdS);
            tr.appendChild(el('td', '', it.holder || ''));
            tr.appendChild(el('td', '', fmtDate(it.created_at)));
            var tdA = el('td', 'eq-cell-actions');
            var save = el('button', 'eq-btn eq-btn-sm eq-btn-primary', 'Сохранить');
            save.type = 'button';
            var cancel = el('button', 'eq-btn eq-btn-sm', 'Отмена');
            cancel.type = 'button';
            save.addEventListener('click', function () {
                var vals = {};
                $all('input', tr).forEach(function (i) { vals[i.dataset.k] = i.value.trim(); });
                api('item_edit', {
                    item_id: it.id,
                    category: vals.category,
                    model: vals.model,
                    inventory_no: vals.inventory_no
                }).then(function (r) {
                    toast(r.message || 'Сохранено', 'ok');
                    reloadState();
                });
            });
            cancel.addEventListener('click', function () { tr.replaceWith(catalogRow(it, false)); });
            tdA.appendChild(save); tdA.appendChild(cancel);
            tr.appendChild(tdA);
        } else {
            tr.appendChild(el('td', '', it.category));
            tr.appendChild(el('td', '', it.model || ''));
            tr.appendChild(el('td', '', it.inventory_no || '—'));
            var tdSt = el('td', 'eq-cell-status');
            if (it.issue_status) {
                tdSt.appendChild(statusBadge(it.issue_status));
                if (it.holder) { tdSt.appendChild(el('div', 'eq-cell-holder', it.holder)); }
            } else {
                tdSt.appendChild(el('span', 'eq-badge eq-b-stock', 'На складе'));
            }
            tr.appendChild(tdSt);
            tr.appendChild(el('td', '', it.created_at ? fmtDate(it.created_at) : ''));
            var tdA2 = el('td', 'eq-cell-actions');
            var edit = el('button', 'eq-btn eq-btn-sm', 'Изменить');
            edit.type = 'button';
            edit.addEventListener('click', function () { tr.replaceWith(catalogRow(it, true)); });
            tdA2.appendChild(edit);
            var del = el('button', 'eq-btn eq-btn-sm eq-btn-danger', 'Удалить');
            del.type = 'button';
            if (it.issue_status) {
                del.disabled = true;
                del.title = 'Сначала верните единицу на склад';
            } else {
                del.addEventListener('click', function () {
                    if (!window.confirm('Удалить единицу «' + itemLabel(it) + '» из справочника? Общее количество по категории уменьшится.')) return;
                    api('item_delete', { item_id: it.id }).then(function (r) {
                        toast(r.message || 'Удалено', 'ok');
                        reloadState();
                    });
                });
            }
            tdA2.appendChild(del);
            tr.appendChild(tdA2);
        }
        return tr;
    }

    /* добавление единицы — inline-форма над таблицей */
    function addFormRow() {
        var form = $('#eq-add-form');
        if (form) { form.remove(); return; }
        var div = el('div', 'eq-add-form');
        div.id = 'eq-add-form';
        var mk = function (ph, k, req, max) {
            var inp = el('input', 'eq-input');
            inp.type = 'text';
            inp.placeholder = ph;
            inp.dataset.k = k;
            inp.maxLength = max;
            if (req) inp.required = true;
            return inp;
        };
        var catInp = mk('Тип оборудования *', 'category', true, 100);
        catInp.setAttribute('list', 'eq-add-cat-list');
        div.appendChild(catInp);
        div.appendChild(mk('Модель', 'model', false, 255));
        div.appendChild(mk('Инвентарный №', 'inventory_no', false, 100));
        var addDl = el('datalist');
        addDl.id = 'eq-add-cat-list';
        (S.catalog_categories || []).forEach(function (c) {
            var o = el('option');
            o.value = c.name;
            addDl.appendChild(o);
        });
        div.appendChild(addDl);
        var qty = el('input', 'eq-input');
        qty.type = 'number';
        qty.min = '1';
        qty.max = '100';
        qty.value = '1';
        qty.dataset.k = 'qty';
        qty.title = 'Сколько единиц добавить (от 1 до 100)';
        div.appendChild(qty);
        var save = el('button', 'eq-btn eq-btn-primary', 'Добавить');
        save.type = 'button';
        save.addEventListener('click', function () {
            var vals = { category: '', model: '', inventory_no: '', qty: '1' };
            $all('input', div).forEach(function (i) {
                if (i.dataset.k) { vals[i.dataset.k] = i.value.trim(); }
            });
            if (!vals.category) { toast('Укажите тип оборудования', 'error'); return; }
            var n = parseInt(vals.qty, 10);
            if (isNaN(n) || n < 1) { n = 1; }
            if (n > 100) { n = 100; }
            if (n > 1 && vals.inventory_no) {
                toast('При количестве больше 1 инвентарный № не указывается — единицы добавятся без номера', 'error');
                return;
            }
            api('item_create', {
                category: vals.category,
                model: vals.model,
                inventory_no: vals.inventory_no,
                qty: n
            }).then(function (r) {
                toast(r.message || 'Добавлено', 'ok');
                div.remove();
                reloadState();
            });
        });
        div.appendChild(save);
        var card = $('#eq-view-stock .eq-card:nth-child(2)');
        card.insertBefore(div, card.querySelector('.eq-toolbar'));
        div.querySelector('input').focus();
    }

    /* ---------- журнал ---------- */
    function journalRow(r) {
        var tr = el('tr');
        tr.appendChild(el('td', '', String(r.id)));
        tr.appendChild(el('td', '', r.category));
        tr.appendChild(el('td', '', r.model || ''));
        tr.appendChild(el('td', '', r.inventory_no || '—'));
        tr.appendChild(el('td', '', r.employee_fio));
        tr.appendChild(el('td', '', r.issued_date ? fmtDate(r.issued_date) : fmtDate(r.issued_at)));
        tr.appendChild(el('td', '', r.issued_by_fio || ''));
        var tdS = el('td');
        tdS.appendChild(statusBadge(r.status));
        if (r.status === 'rejected' && r.reject_reason) {
            tdS.appendChild(el('div', 'eq-cell-holder', 'причина: ' + r.reject_reason));
        }
        tr.appendChild(tdS);
        var tdA = el('td', 'eq-cell-actions');
        if (r.status === 'pending') {
            var rem = el('button', 'eq-btn eq-btn-sm', 'Напомнить');
            rem.type = 'button';
            rem.addEventListener('click', function () {
                rem.disabled = true;
                api('remind', { issue_id: r.id }).then(function (res) {
                    toast(res.message || 'Готово', 'ok');
                    rem.disabled = false;
                }, function () { rem.disabled = false; });
            });
            tdA.appendChild(rem);
            var ret = el('button', 'eq-btn eq-btn-sm eq-btn-danger', 'Возврат');
            ret.type = 'button';
            ret.addEventListener('click', function () {
                if (!window.confirm('Оформить возврат: ' + itemLabel(r) + ' у ' + r.employee_fio + '? Сотруднику будет отправлено письмо «за вами больше не числится».')) return;
                ret.disabled = true;
                api('return', { issue_id: r.id }).then(function (res) {
                    toast(res.message || 'Возврат оформлен', 'ok');
                    reloadState();
                }, function () { ret.disabled = false; });
            });
            tdA.appendChild(ret);
        }
        tr.appendChild(tdA);
        return tr;
    }

    function refreshJournal(reset) {
        if (reset) J_OFFSET = 0;
        api('journal', { offset: J_OFFSET, status: J_STATUS }).then(function (r) {
            var tb = $('#eq-journal-table tbody');
            if (reset) tb.innerHTML = '';
            r.rows.forEach(function (rr) { tb.appendChild(journalRow(rr)); });
            $('#eq-journal-empty').hidden = !!(reset && r.rows.length);
            $('#eq-j-more').hidden = !r.has_more;
            updateExportLinks();
        });
    }

    function updateExportLinks() {
        var j = $('#eq-j-export');
        if (j) {
            j.href = '/page/equipment/export.php?type=journal' + (J_STATUS ? '&status=' + encodeURIComponent(J_STATUS) : '');
        }
        var s = $('#eq-s-export');
        if (s) {
            s.href = '/page/equipment/export.php?type=catalog'
                + (C_Q ? '&q=' + encodeURIComponent(C_Q) : '')
                + (C_STATUS ? '&status=' + encodeURIComponent(C_STATUS) : '')
                + (C_CAT ? '&category=' + encodeURIComponent(C_CAT) : '');
        }
    }

    /* ---------- форма выдачи ---------- */
    function fillIssueForm() {
        var catInput = $('#eq-i-category');
        var modelInput = $('#eq-i-model');
        var dl = $('#eq-i-model-list');
        var emp = $('#eq-i-employee');

        /* Тип — обычный выпадающий список из справочника (как в прототипе v4).
           Раньше наполнялся только datalist, поэтому select оставался пустым. */
        var prevCat = catInput.value;
        var prevEmp = emp.value;
        var cats = S.catalog_categories || [];
        if (!cats.length) {
            catInput.innerHTML = '<option value="">справочник пуст — добавьте оборудование на складе</option>';
        } else {
            catInput.innerHTML = '<option value="">— выберите тип —</option>';
            cats.forEach(function (c) {
                var o = el('option');
                o.value = c.name;
                o.textContent = c.name;
                catInput.appendChild(o);
            });
        }
        var catKept = false;
        cats.forEach(function (c) { if (prevCat && c.name === prevCat) catKept = true; });
        if (catKept) { catInput.value = prevCat; }
        modelInput.value = '';
        dl.innerHTML = '';
        $('#eq-i-unit').innerHTML = '<option value="">— без номера —</option>';
        emp.innerHTML = '';
        var empKept = false;
        (S.employees || []).forEach(function (e) {
            var o = el('option');
            o.value = e.login;
            o.textContent = e.full_name + (e.department ? ' — ' + e.department : '');
            emp.appendChild(o);
            if (prevEmp && e.login === prevEmp) empKept = true;
        });
        if (empKept) { emp.value = prevEmp; }
        $('#eq-i-date').value = todayIso();
        refreshModelList();
    }

    function refreshModelList() {
        var cat = $('#eq-i-category').value.trim().toLowerCase();
        var dl = $('#eq-i-model-list');
        dl.innerHTML = '';
        (S.catalog_categories || []).forEach(function (c) {
            if (c.name.toLowerCase() === cat) {
                (c.models || []).forEach(function (m) {
                    if (!m) return;
                    var o = el('option');
                    o.value = m;
                    dl.appendChild(o);
                });
            }
        });
        refreshUnits();
    }

    function refreshUnits() {
        var cat = $('#eq-i-category').value.trim();
        var model = $('#eq-i-model').value.trim();
        var sel = $('#eq-i-unit');
        sel.innerHTML = '<option value="">— без номера —</option>';
        if (!cat) return;
        api('units', { category: cat, model: model }).then(function (r) {
            (r.units || []).forEach(function (u) {
                var o = el('option');
                o.value = String(u.id);
                o.textContent = (u.inventory_no ? '№ ' + u.inventory_no : 'без номера') + (u.model ? ' — ' + u.model : '');
                sel.appendChild(o);
            });
            $('#eq-issue-hint').textContent = (r.units || []).length
                ? 'Свободных единиц с № : ' + r.units.length
                : 'Свободных единиц с № нет — можно выдать без номера (появится в складе).';
        });
    }

    function bindIssueForm() {
        on('#eq-i-category', 'change', refreshModelList);
        on('#eq-i-model', 'change', refreshUnits);
        on('#eq-issue-form', 'submit', function (ev) {
            ev.preventDefault();
            var btn = $('#eq-issue-form button[type=submit]');
            btn.disabled = true;
            api('issue', {
                category: $('#eq-i-category').value.trim(),
                model: $('#eq-i-model').value.trim(),
                item_id: $('#eq-i-unit').value ? parseInt($('#eq-i-unit').value, 10) : 0,
                employee_login: $('#eq-i-employee').value,
                issued_date: $('#eq-i-date').value || ''
            }).then(function (r) {
                toast(r.message || 'Готово', 'ok');
                btn.disabled = false;
                reloadState();
            }, function () { btn.disabled = false; });
        });
    }

    function renderStockSummary() {
        var box = $('#eq-categories');
        box.innerHTML = '';
        /* если выбранная категория исчезла из справочника — снимаем фильтр */
        if (C_CAT && !(S.categories || []).some(function (c) { return c.category === C_CAT; })) {
            C_CAT = '';
        }
        (S.categories || []).forEach(function (c) {
            var card = el('div', 'eq-cat');
            if (c.category === C_CAT) { card.classList.add('is-active'); }
            card.title = 'Показать в справочнике ниже только «' + c.category + '» (повторный клик — отменить)';
            card.addEventListener('click', function () {
                C_CAT = (C_CAT === c.category) ? '' : c.category;
                renderStockSummary();
                updateCatHint();
                refreshStock(true);
            });
            var head = el('div', 'eq-cat-head');
            head.appendChild(el('div', 'eq-cat-name', eqIcon(c.category) + ' ' + c.category));
            head.appendChild(el('div', 'eq-cat-big', c.total + ' шт.'));
            head.appendChild(el('div', 'eq-cat-nums',
                'на складе: ' + (c.total - c.issued) + ' · выдано: ' + c.issued));
            card.appendChild(head);
            var bar = el('div', 'eq-cat-bar');
            var fill = el('div', 'eq-cat-fill');
            var pct = c.total > 0 ? Math.round(100 * c.issued / c.total) : 0;
            fill.style.width = pct + '%';
            if (pct >= 80) fill.classList.add('eq-cat-fill-hot');
            else if (pct >= 50) fill.classList.add('eq-cat-fill-warn');
            bar.appendChild(fill);
            card.appendChild(bar);
            card.appendChild(el('div', 'eq-cat-pct', pct + '% выдано'));
            box.appendChild(card);
        });
        if (!(S.categories || []).length) {
            box.appendChild(emptyBox('Справочник пуст. Добавьте оборудование кнопкой ниже.'));
        }
        updateCatHint();
    }

    /* подсказка над таблицей: какая категория выбрана */
    function updateCatHint() {
        var hint = $('#eq-cat-filter-hint');
        if (!hint) return;
        hint.innerHTML = '';
        if (!C_CAT) { hint.hidden = true; return; }
        hint.hidden = false;
        hint.appendChild(document.createTextNode('Показана категория: ' + C_CAT + ' '));
        var reset = el('button', 'eq-btn eq-btn-sm', 'Сбросить');
        reset.type = 'button';
        reset.addEventListener('click', function () {
            C_CAT = '';
            renderStockSummary();
            refreshStock(true);
        });
        hint.appendChild(reset);
    }

    function bindStock() {
        var qTimer = null;
        on('#eq-s-q', 'input', function () {
            clearTimeout(qTimer);
            qTimer = setTimeout(function () {
                C_Q = $('#eq-s-q').value.trim();
                refreshStock(true);
            }, 300);
        });
        on('#eq-s-status', 'change', function () {
            C_STATUS = $('#eq-s-status').value;
            refreshStock(true);
        });
        on('#eq-j-status', 'change', function () {
            J_STATUS = $('#eq-j-status').value;
            refreshJournal(true);
        });
        on('#eq-j-more', 'click', function () {
            J_OFFSET += 10;
            refreshJournal(false);
        });
        on('#eq-s-more', 'click', function () {
            C_OFFSET += 10;
            refreshStock(false);
        });
        on('#eq-s-add', 'click', addFormRow);
    }

    /* ---------- общая перезагрузка состояния ---------- */
    function reloadState() {
        return api('state', {}).then(function (s) {
            S = s;
            renderKabinet();
            if (S.is_admin) {
                var ib = $('#eq-badge-issue');
                if (ib) { ib.hidden = !(S.pending_total > 0); ib.textContent = String(S.pending_total); }
                refreshJournal(true);
                refreshStock(true);
                renderStockSummary();
                fillIssueForm();
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        reloadState();
        try {
            bindIssueForm();
            bindStock();
        } catch (e) {
            /* У рядового пользователя админ-элементов нет — это нормально. */
        }
    });
})();
