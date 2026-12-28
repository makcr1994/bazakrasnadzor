/* Модуль «График отпусков» — клиент. Внешних зависимостей нет. */
(function () {
    'use strict';

    var CSRF = (window.VAC_CSRF || '');
    var YEAR = 0;
    var STATE = null;
    var MANAGER = null;
    var HR = null;
    var ADMIN = null;
    var MGR_FILTER = {}; // сводный график: employee_id -> true; пусто = показывать всех
    /* v75: сводный график всей организации — виден всем сотрудникам */
    var COMPANY = null;
    var COMPANY_LOADED_YEAR = 0;
    var COMPANY_FILTER = {}; // employee_id -> true; пусто = показывать всех
    var COMPANY_SEARCH = '';

    var MONTHS = ['Январь','Февраль','Март','Апрель','Май','Июнь','Июль','Август','Сентябрь','Октябрь','Ноябрь','Декабрь'];
    var WD = ['пн','вт','ср','чт','пт','сб','вс'];
    var STATUS_NAMES = { draft: 'Черновик', submitted: 'На согласовании', approved: 'Утверждён', returned: 'Возвращён', transfer_pending: 'Перенос на согласовании', hr_review: 'На подтверждении у ОК' };
    var STATUS_CLASSES = { draft: 'vac-b-draft', submitted: 'vac-b-submitted', approved: 'vac-b-approved', returned: 'vac-b-returned', transfer_pending: 'vac-b-returned', hr_review: 'vac-b-submitted' };

    /* ---------- утилиты ---------- */
    function $(sel, root) { return (root || document).querySelector(sel); }
    function $all(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }
    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text !== undefined) e.textContent = text;
        return e;
    }
    function fmtRu(iso) {
        if (!iso) return '';
        var p = iso.split('-');
        return p[2] + '.' + p[1] + (p.length > 2 ? '.' + p[0] : '');
    }
    function fmtRange(a, b) {
        var pa = a.split('-'), pb = b.split('-');
        if (pa[0] === pb[0] && pa[1] === pb[1]) return pa[2] + '.' + pa[1] + '–' + pb[2] + '.' + pb[1];
        if (pa[0] === pb[0]) return pa[2] + '.' + pa[1] + '–' + pb[2] + '.' + pb[1];
        return fmtRu(a) + ' – ' + fmtRu(b);
    }
    function toast(message, kind) {
        $all('.vac-toast').forEach(function (t) { t.remove(); });
        var t = el('div', 'vac-toast' + (kind ? ' vac-toast-' + kind : ''), message);
        document.body.appendChild(t);
        setTimeout(function () { t.remove(); }, kind === 'error' ? 7000 : 4000);
    }
    function api(action, payload) {
        payload = payload || {};
        if (payload.year === undefined && typeof YEAR === 'number' && YEAR) payload.year = YEAR;
        payload = payload || {};
        payload.action = action;
        payload.csrf = CSRF;
        return fetch('vacation_api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Vacation-Request': '1' },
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

    /* ---------- подсчёт дней (предварительный, как на сервере: календарные минус праздники) ---------- */
    function holidaysSet() {
        var s = {};
        (STATE ? Object.keys(STATE.holidays) : []).forEach(function (d) { s[d] = true; });
        return s;
    }
    function countDays(start, end, hol) {
        if (!start || !end || end < start) return 0;
        var cur = new Date(start + 'T00:00:00');
        var stop = new Date(end + 'T00:00:00');
        var n = 0;
        while (cur <= stop) {
            var iso = cur.getFullYear() + '-' + String(cur.getMonth() + 1).padStart(2, '0') + '-' + String(cur.getDate()).padStart(2, '0');
            if (!hol[iso]) n++;
            cur.setDate(cur.getDate() + 1);
        }
        return n;
    }

    /* ---------- календарь года ---------- */
    /* own: [{start_date, end_date}], others: [{employee_id, start_date, end_date, request_status}], colors: {id: color} */
    function renderYear(container, year, hol, own, others, colors, opts) {
        opts = opts || {};
        container.innerHTML = '';
        var grid = el('div', 'vac-year');
        var today = new Date();
        var todayIso = today.getFullYear() + '-' + String(today.getMonth() + 1).padStart(2, '0') + '-' + String(today.getDate()).padStart(2, '0');

        var covered = {};  // iso -> {id: true} сотрудников
        (others || []).forEach(function (iv) {
            var cur = new Date(iv.start_date + 'T00:00:00');
            var stop = new Date(iv.end_date + 'T00:00:00');
            while (cur <= stop) {
                var iso = cur.getFullYear() + '-' + String(cur.getMonth() + 1).padStart(2, '0') + '-' + String(cur.getDate()).padStart(2, '0');
                (covered[iso] = covered[iso] || {})[iv.employee_id] = true;
                cur.setDate(cur.getDate() + 1);
            }
        });
        var unpaidCovered = {}; // дни интервалов «без сохранения зарплаты»
        (own || []).concat(others || []).forEach(function (iv) {
            if (!+iv.unpaid) return;
            var cur = new Date(iv.start_date + 'T00:00:00');
            var stop = new Date(iv.end_date + 'T00:00:00');
            while (cur <= stop) {
                var iso = cur.getFullYear() + '-' + String(cur.getMonth() + 1).padStart(2, '0') + '-' + String(cur.getDate()).padStart(2, '0');
                unpaidCovered[iso] = true;
                cur.setDate(cur.getDate() + 1);
            }
        });
        var bonusCovered = {};  // дни интервалов с надбавкой
        (own || []).concat(others || []).forEach(function (iv) {
            if (!+iv.bonus_requested) return;
            var cur = new Date(iv.start_date + 'T00:00:00');
            var stop = new Date(iv.end_date + 'T00:00:00');
            while (cur <= stop) {
                var iso = cur.getFullYear() + '-' + String(cur.getMonth() + 1).padStart(2, '0') + '-' + String(cur.getDate()).padStart(2, '0');
                bonusCovered[iso] = true;
                cur.setDate(cur.getDate() + 1);
            }
        });
        var ownCovered = {};
        (own || []).forEach(function (iv) {
            var cur = new Date(iv.start_date + 'T00:00:00');
            var stop = new Date(iv.end_date + 'T00:00:00');
            while (cur <= stop) {
                var iso = cur.getFullYear() + '-' + String(cur.getMonth() + 1).padStart(2, '0') + '-' + String(cur.getDate()).padStart(2, '0');
                ownCovered[iso] = true;
                cur.setDate(cur.getDate() + 1);
            }
        });

        for (var m = 0; m < 12; m++) {
            var box = el('div', 'vac-month');
            box.appendChild(el('div', 'vac-month-name', MONTHS[m]));
            var table = document.createElement('table');
            var tr = document.createElement('tr');
            WD.forEach(function (w) { tr.appendChild(el('th', '', w)); });
            table.appendChild(tr);
            var first = new Date(year, m, 1);
            var shift = (first.getDay() + 6) % 7; // пн=0
            var daysIn = new Date(year, m + 1, 0).getDate();
            var cells = [];
            for (var i = 0; i < shift; i++) cells.push(null);
            for (var d = 1; d <= daysIn; d++) cells.push(d);
            while (cells.length % 7) cells.push(null);
            for (var r = 0; r < cells.length / 7; r++) {
                tr = document.createElement('tr');
                for (var c = 0; c < 7; c++) {
                    var td = document.createElement('td');
                    var day = cells[r * 7 + c];
                    if (day === null) {
                        td.appendChild(el('span', 'vac-day vac-out', ' '));
                    } else {
                        var iso = year + '-' + String(m + 1).padStart(2, '0') + '-' + String(day).padStart(2, '0');
                        var cls = 'vac-day';
                        var dow = new Date(year, m, day).getDay();
                        if (dow === 0 || dow === 6) cls += ' vac-weekend';
                        if (hol[iso]) cls += ' vac-holiday';
                        if (iso < todayIso) cls += ' vac-past';
                        var span = el('span', cls, String(day));
                        span.title = iso;
                        if (bonusCovered[iso]) span.classList.add('vac-bonus');
                        if (unpaidCovered[iso]) span.classList.add('vac-unpaid');
                        if (ownCovered[iso]) span.classList.add('vac-owned');
                        var coveredIds = covered[iso] ? Object.keys(covered[iso]) : [];
                        if (coveredIds.length) {
                            if (opts.solidColors !== false || coveredIds.length === 1) {
                                var cid = coveredIds[0];
                                span.style.background = (colors[cid] || '#888');
                                span.style.color = '#0a0a14';
                                span.classList.add('vac-other');
                                if (ownCovered[iso]) span.classList.add('vac-overlap');
                            }
                            if (coveredIds.length > 1) span.classList.add('vac-overlap');
                        }
                        if (opts.onDate && !hol[iso] && iso >= todayIso) {
                            (function (iso2) {
                                span.addEventListener('click', function (evt) { opts.onDate(iso2, evt); });
                            })(iso);
                        }
                        if (opts.selectedIsoStart === iso) span.classList.add('vac-sel-start');
                        if (opts.selectedIsoEnd === iso) span.classList.add('vac-sel-end');
                        if (opts.selectedIsoStart && opts.selectedIsoEnd && iso > opts.selectedIsoStart && iso < opts.selectedIsoEnd) span.classList.add('vac-sel-range');
                        td.appendChild(span);
                    }
                    tr.appendChild(td);
                }
                table.appendChild(tr);
            }
            box.appendChild(table);
            grid.appendChild(box);
        }
        container.appendChild(grid);
    }

    /* ---------- вкладки ---------- */
    var currentTab = 'my';
    function switchYear(y) {
        y = +y;
        if (!y || y === YEAR) return;
        loadState(y).then(function () {
            renderMy();
            showTab(currentTab);
            toast('Год переключён: ' + y, 'ok');
        }).catch(function (e) {
            toast((e && e.message) ? e.message : 'Не удалось переключить год', 'error');
        });
    }
    function showTab(name) {
        currentTab = name;
        $all('.vac-tab').forEach(function (t) { t.classList.toggle('is-active', t.dataset.tab === name); });
        $all('.vac-view').forEach(function (v) { v.classList.toggle('is-active', v.id === 'view-' + name); });
        if (name === 'company') loadCompany();
        if (name === 'manager') loadManager();
        if (name === 'hr') loadHr();
        if (name === 'admin') loadAdmin();
    }

    /* ---------- Мой график ---------- */
    var selStart = null, selEnd = null;

    function renderLegend() {
        var box = $('#vacLegend');
        box.innerHTML = '';
        box.appendChild(el('h3', '', ''));
        box.lastChild.textContent = (STATE.colleague_basis === 'group') ? 'Ваши коллеги (группы пересечений)' : 'Ваши коллеги (отдел)';
        if (!STATE.colleagues.length) {
            box.appendChild(el('div', 'vac-legend-empty', 'Группы пересечений ещё не заданы руководителем.'));
            return;
        }
        var list = el('div', 'vac-legend');
        var perEmp = {};
        STATE.colleague_intervals.forEach(function (iv) {
            (perEmp[iv.employee_id] = perEmp[iv.employee_id] || []).push(iv);
        });
        Object.keys(perEmp).forEach(function (k) {
            perEmp[k].sort(function (a, b) { return a.start_date < b.start_date ? -1 : 1; });
        });
        STATE.colleagues.forEach(function (c) {
            var item = el('div', 'vac-legend-item');
            item.appendChild(el('div', 'vac-dot'));
            item.firstChild.style.background = c.color;
            var txt = el('div');
            txt.appendChild(el('div', 'vac-legend-name', c.full_name));
            txt.appendChild(el('div', 'vac-legend-dep', c.department || ''));
            var periods = el('div', 'vac-legend-periods');
            (perEmp[c.id] || []).forEach(function (iv) {
                periods.appendChild(el('span', '', fmtRange(iv.start_date, iv.end_date) + (iv.request_status ? ' · ' + (STATUS_NAMES[iv.request_status] || iv.request_status) : '') + (+iv.bonus_requested ? ' · ★ надбавка' : '')));
            });
            if (!(perEmp[c.id] || []).length) {
                periods.appendChild(el('span', '', 'нет заявок'));
            }
            txt.appendChild(periods);
            item.appendChild(txt);
            list.appendChild(item);
        });
        box.appendChild(list);
    }

    function renderMyCalendar() {
        var hol = holidaysSet();
        var own = STATE.intervals.filter(function (i) { return i.status === 'active'; });
        var others = STATE.colleague_intervals;
        var colors = {};
        STATE.colleagues.forEach(function (c) { colors[c.id] = c.color; });
        renderYear($('#vacCalendar'), YEAR, hol, own, others, colors, {
            onDate: onDateClick,
            selectedIsoStart: selStart,
            selectedIsoEnd: selEnd,
        });
    }

    function onDateClick(iso) {
        if (!selStart || (selStart && selEnd)) {
            selStart = iso; selEnd = null;
        } else if (iso < selStart) {
            selStart = iso;
        } else {
            selEnd = iso;
        }
        updatePreview();
        renderMyCalendar();
    }

    function updatePreview() {
        $('#fStart').value = selStart || '';
        $('#fEnd').value = selEnd || '';
        var hol = holidaysSet();
        var days = selStart && selEnd ? countDays(selStart, selEnd, hol) : 0;
        $('#fDays').textContent = selStart && selEnd ? String(days) : '—';
        var left = STATE.me.limit - STATE.me.used;
        $('#fLeft').textContent = selStart && selEnd ? String(Math.max(0, left - days)) : '—';

        // пересечения с коллегами
        var warn = $('#vacWarning');
        warn.classList.remove('show');
        warn.textContent = '';
        if (selStart && selEnd) {
            var msgs = [];
            STATE.colleague_intervals.forEach(function (iv) {
                if (iv.end_date >= selStart && iv.start_date <= selEnd) {
                    msgs.push(iv.full_name + ': ' + fmtRange(iv.start_date, iv.end_date));
                }
            });
            if (msgs.length) {
                warn.textContent = 'Пересекается с коллегами: ' + msgs.join('; ') + '. Даты можно оставить — финальное решение за руководителем.';
                warn.classList.add('show');
            }
        }
    }

    function resetSelection() {
        selStart = null; selEnd = null;
        updatePreview();
        renderMyCalendar();
    }

    var NOTE14 = 'Перенос согласованного отпуска: заявление необходимо подать не позднее чем за 14 дней до начала отпуска, иначе оплата отпускных не будет произведена до его начала';
    function renderIntervals() {
        var box = $('#vacIntervals');
        box.innerHTML = '';
        var list = el('div', 'vac-interval-list');
        list.appendChild(el('div', 'vac-fixed-note', NOTE14));
        var active = STATE.intervals.filter(function (i) { return i.status === 'active'; });
        if (!active.length) {
            list.appendChild(el('div', 'vac-legend-empty', 'Интервалы ещё не добавлены. Кликните по дате начала, затем по дате окончания в календаре.'));
        }
        active.forEach(function (i) {
            var row = el('div', 'vac-interval');
            row.appendChild(el('span', 'vac-int-range', fmtRu(i.start_date) + ' – ' + fmtRu(i.end_date)));
            row.appendChild(el('span', 'vac-int-days', i.days + ' дн.'));
            if (+i.bonus_requested) row.appendChild(el('span', 'vac-int-bonus', 'надбавка'));
            if (+i.unpaid) row.appendChild(el('span', 'vac-int-unpaid', 'без содержания'));
            if (i.employee_comment) row.appendChild(el('span', 'vac-int-days', i.employee_comment));
            var ownStatus = i.request_status || (STATE.request ? STATE.request.status : null);
            var act = el('div', 'vac-int-actions');
            if (ownStatus === 'draft' || ownStatus === 'returned') {
                var edit = el('button', 'vac-btn vac-btn-sm', 'Изменить');
                edit.addEventListener('click', function () { beginEditInterval(i); });
                var del = el('button', 'vac-btn vac-btn-sm vac-btn-danger', 'Удалить');
                del.addEventListener('click', function () {
                    api('delete_interval', { interval_id: i.id }).then(reloadMy);
                });
                act.appendChild(edit); act.appendChild(del);
            } else {
                var replace = el('button', 'vac-btn vac-btn-sm', 'Заменить период');
                replace.title = 'Замена конкретного периода: новые даты пройдут согласование заново';
                replace.addEventListener('click', function () { beginEditInterval(i); });
                var cancel = el('button', 'vac-btn vac-btn-sm vac-btn-danger', 'Отозвать период');
                cancel.addEventListener('click', function () {
                    if (confirm('Отозвать этот период? Заявка снова встанет на согласование.')) {
                        api('cancel_interval', { interval_id: i.id }).then(reloadMy);
                    }
                });
                act.appendChild(replace); act.appendChild(cancel);
            }
            if (+i.unpaid) {
                var claim = el('a', 'vac-btn vac-btn-sm', 'Заявление (DOCX)');
                claim.href = 'vacation_doc.php?interval_id=' + i.id + '&doc_type=unpaid';
                claim.setAttribute('download', '');
                claim.title = 'Скачать заявление на отпуск без сохранения зарплаты';
                act.appendChild(claim);
            } else {
                var notice = el('a', 'vac-btn vac-btn-sm', 'Уведомление (DOCX)');
                notice.href = 'vacation_doc.php?interval_id=' + i.id;
                notice.setAttribute('download', '');
                notice.title = 'Скачать уведомление о времени начала отпуска для печати';
                act.appendChild(notice);
            }
            var reqStatus = ownStatus;
            if ((reqStatus === 'transfer_pending' || reqStatus === 'hr_review') && +i.is_transfer && !+i.unpaid) {
                var tr = el('a', 'vac-btn vac-btn-sm', 'Документ о переносе (DOCX)');
                tr.href = 'vacation_doc.php?interval_id=' + i.id + '&doc_type=transfer';
                tr.setAttribute('download', '');
                tr.title = 'Скачать документ о переносе отпуска: распечатайте, подпишите и согласуйте с руководителем';
                act.appendChild(tr);
            }
            row.appendChild(act);
            list.appendChild(row);
        });
        STATE.intervals.filter(function (i) { return i.status !== 'active'; }).forEach(function (i) {
            var row = el('div', 'vac-interval');
            row.appendChild(el('span', 'vac-int-range', fmtRu(i.start_date) + ' – ' + fmtRu(i.end_date)));
            row.appendChild(el('span', 'vac-int-replaced', i.status === 'replaced' ? 'заменён' : 'отозван'));
            list.appendChild(row);
        });
        box.appendChild(list);
    }

    function bonusLockedFor(editId) {
        return STATE.intervals.some(function (x) {
            return x.status === 'active' && +x.bonus_requested === 1 && String(x.id) !== String(editId || '');
        });
    }

    function syncBonusCheckbox() {
        var editId = $('#fEditId').value;
        var locked = bonusLockedFor(editId);
        var cb = $('#fBonus');
        cb.disabled = locked;
        if (locked) cb.checked = false;
        var hint = $('#fBonusHint');
        if (hint) hint.textContent = locked ? 'надбавка уже запрошена за другой период (только одна)' : 'надбавка за период (только одна на год)';
    }

    function beginEditInterval(i) {
        selStart = i.start_date; selEnd = i.end_date;
        $('#fBonus').checked = +i.bonus_requested === 1;
        if ($('#fUnpaid')) { $('#fUnpaid').checked = +i.unpaid === 1; $('#fUnpaid').disabled = true; $('#fBonus').disabled = +i.unpaid === 1; }
        $('#fComment').value = i.employee_comment || '';
        $('#fEditId').value = i.id;
        $('#vacFormTitle').textContent = 'Изменение интервала';
        $('#vacAddBtn').textContent = 'Сохранить интервал';
        $('#vacCancelEdit').style.display = '';
        updatePreview();
        syncBonusCheckbox();
        renderMyCalendar();
    }

    function resetEdit() {
        $('#fEditId').value = '';
        $('#fBonus').checked = false;
        if ($('#fUnpaid')) { $('#fUnpaid').checked = false; $('#fUnpaid').disabled = false; }
        $('#fComment').value = '';
        $('#vacFormTitle').textContent = 'Выбор интервала';
        $('#vacAddBtn').textContent = 'Добавить интервал';
        $('#vacCancelEdit').style.display = 'none';
        resetSelection();
        syncBonusCheckbox();
    }

    function addOrSaveInterval() {
        var editId = $('#fEditId').value;
        var payload = {
            start_date: selStart || '',
            end_date: selEnd || '',
            bonus_requested: $('#fBonus').checked,
            unpaid: !editId && $('#fUnpaid') ? $('#fUnpaid').checked : false,
            comment: $('#fComment').value.trim(),
        };
        if (!payload.start_date || !payload.end_date) { toast('Выберите даты интервала в календаре', 'error'); return; }
        if (payload.unpaid && payload.bonus_requested) { toast('Не отмечайте «без сохранения зарплаты» и надбавку одновременно', 'error'); return; }
        syncBonusCheckbox();
        var p = editId
            ? api('update_interval', Object.assign({ interval_id: editId }, payload))
            : api('add_interval', payload);
        p.then(function (r) {
            if (r.ok) {
                if (r.resubmitted) toast('Период заменён: график снова на согласовании у руководителя', 'ok');
                resetEdit();
                reloadMy();
            } else if (r.message) {
                toast(r.message, 'error');
            }
        }).catch(function () {});
    }

    $('#hrTransferRefresh').addEventListener('click', loadHr);

    function submitRequest(force) {
        api('submit', { force: force ? 1 : 0 }).then(function (r) {
            if (r.ok) {
                toast('График отправлен на согласование руководителю', 'ok');
                reloadMy();
            } else if (r.message) {
                toast(r.message, 'error');
            }
        }).catch(function () {});
    }

    function renderStats() {
        $('#stLimit').textContent = STATE.me.limit;
        $('#stUsed').textContent = STATE.me.used + (STATE.unpaid_used ? ' (+' + STATE.unpaid_used + ' за свой счёт)' : '');
        $('#stLeft').textContent = STATE.me.left;
        var st = STATE.request ? STATE.request.status : 'draft';
        var b = $('#stStatus');
        b.textContent = STATUS_NAMES[st] || 'Черновик';
        b.className = 'vac-badge ' + (STATUS_CLASSES[st] || 'vac-b-draft');

        var note = $('#vacReturnNote');
        if (STATE.request && STATE.request.status === 'returned' && STATE.request.manager_comment) {
            $('#vacReturnText').textContent = 'Комментарий руководителя: «' + STATE.request.manager_comment + '»' +
                (STATE.request.reviewed_by ? ' — ' + STATE.request.reviewed_by : '');
            note.style.display = '';
        } else {
            note.style.display = 'none';
        }

        var info = $('#vacWindowInfo');
        info.textContent = 'Распределение до ' + fmtRu(STATE.settings.collect_deadline) +
            ' · ознакомление до ' + fmtRu(STATE.settings.sign_deadline) +
            (STATE.settings.collect_open ? '' : ' · окно планирования закрыто: доступно только изменение конкретных периодов');
        var windowClosed = !STATE.settings.collect_open && !(STATE.request && STATE.request.status === 'returned');
        var staff = STATE.roles && (STATE.roles.is_hr || STATE.roles.is_admin);
        $('#vacAddBtn').disabled = windowClosed && !staff;
        if (windowClosed && staff) {
            info.textContent += ' · для кадровика и администратора добавление доступно и вне окна';
        }
    }

    function reloadMy() {
        return loadState().then(function () { renderMy(); });
    }

    function renderMy() {
        renderStats();
        renderLegend();
        renderMyCalendar();
        renderIntervals();
    }

    /* ---------- v75: сводный график всей организации ---------- */

    function companyFilterCount() {
        var n = 0;
        for (var k in COMPANY_FILTER) { if (COMPANY_FILTER.hasOwnProperty(k)) n++; }
        return n;
    }

    function companyVisibleIntervals() {
        var ivs = (COMPANY && COMPANY.intervals) || [];
        if (!companyFilterCount()) return ivs;
        return ivs.filter(function (iv) { return COMPANY_FILTER[String(iv.employee_id)]; });
    }

    function ensureCompanyView() {
        if ($('#view-company')) return;
        var sec = el('section', 'vac-view' + (currentTab === 'company' ? ' is-active' : ''));
        sec.id = 'view-company';
        sec.innerHTML = '<div class="vac-stats" id="companyStats"></div>'
            + '<div class="vac-card"><h3>Сводный график всей организации <span class="vac-hint">легенда слева: выберите сотрудников — в календаре останутся только их дни</span></h3>'
            + '<p class="vac-info" style="margin-top:0">Доступно всем сотрудникам: видно, когда в отпуске любой коллега. Статусы периодов (черновик, согласование, утверждён) — как в сводном графике отдела.</p>'
            + '<div class="mgr-layout"><div class="mgr-side">'
            + '<div class="mgr-side-title">Легенда · фильтр сотрудников</div>'
            + '<input type="text" id="companySearch" placeholder="Поиск сотрудника…" style="width:100%;box-sizing:border-box;margin:4px 0;background:var(--bg-input);color:var(--text-light);border:1px solid var(--border-card);border-radius:8px;padding:6px 10px;">'
            + '<div class="mgr-filter-bar"><span class="mgr-filter-info" id="companyFilterInfo"></span><button type="button" class="vac-btn vac-btn-sm" id="companyFilterReset" style="display:none">Показать всех</button></div>'
            + '<div class="vac-legend" id="companyLegend"></div>'
            + '</div><div class="mgr-main"><div id="companyCalendar"></div><div id="companyDayInfo" class="vac-info" style="margin-top:10px"></div></div></div></div>';
        $('#vacTabs').parentNode.appendChild(sec);
        $('#companySearch').addEventListener('input', function (ev) {
            COMPANY_SEARCH = String(ev.target.value || '').trim().toLowerCase();
            companySyncLegend();
        });
        $('#companyFilterReset').addEventListener('click', function () { COMPANY_FILTER = {}; companyApplyFilter(); });
    }

    function loadCompany() {
        if (COMPANY && COMPANY_LOADED_YEAR === YEAR) { renderCompany(); return; }
        ensureCompanyView();
        api('company_state').then(function (r) {
            COMPANY = r;
            COMPANY_LOADED_YEAR = YEAR;
            renderCompany();
        }).catch(function () {});
    }

    function renderCompany() {
        var d = COMPANY;
        if (!d || !$('#view-company')) return;
        var colors = {};
        d.employees.forEach(function (e) { colors[e.id] = paletteFor(e.id); });
        var totalDays = 0;
        (d.intervals || []).forEach(function (iv) { totalDays += (+iv.days || 0); });
        var st = $('#companyStats');
        st.innerHTML = '';
        [[d.employees.length, 'сотрудников'], [(d.intervals || []).length, 'периодов отпусков'], [totalDays, 'дней запланировано']].forEach(function (s) {
            var c = el('div', 'vac-stat');
            c.appendChild(el('div', 'vac-stat-value vac-accent', String(s[0])));
            c.appendChild(el('div', 'vac-stat-label', s[1]));
            st.appendChild(c);
        });
        renderYear($('#companyCalendar'), d.year, holidaysSetFrom(d.holidays), [], companyVisibleIntervals(), colors, {
            solidColors: true,
            onDate: function (iso, evt) { companyOnDate(iso, evt); }
        });
        renderCompanyLegend();
        companyUpdateFilterBar();
    }

    function companyOnDate(iso, evt) {
        var busy = companyVisibleIntervals().filter(function (iv) { return iv.start_date <= iso && iv.end_date >= iso; });
        var label = iso.split('-').reverse().join('.');
        var text;
        if (!busy.length) {
            text = label + ': свободно';
        } else {
            var withNames = busy.map(function (iv) {
                var st = iv.request_status ? (STATUS_NAMES[iv.request_status] || iv.request_status) : null;
                return (st ? st + ' · ' : '') + (iv.full_name || '') + (+iv.bonus_requested ? ' · ★ надбавка' : '');
            });
            var order = { approved: 0, submitted: 1, transfer_pending: 2, hr_review: 3, returned: 4, draft: 5 };
            withNames.sort(function (a, b) {
                var ka = a.split(' · ')[0], kb = b.split(' · ')[0];
                return (order[ka] !== undefined ? order[ka] : 9) - (order[kb] !== undefined ? order[kb] : 9);
            });
            text = label + ' — отпуск: ' + withNames.join(', ') + (busy.length > 1 ? ' — ⚠ пересечение' : '');
        }
        $('#companyDayInfo').textContent = text;
        $all('.vac-daytip').forEach(function (t) { t.remove(); });
        var tip = el('div', 'vac-daytip', text);
        document.body.appendChild(tip);
        if (evt && evt.clientX !== undefined) {
            var x = Math.min(evt.clientX + 12, window.innerWidth - tip.offsetWidth - 10);
            var y = Math.min(evt.clientY + 14, window.innerHeight - tip.offsetHeight - 10);
            tip.style.left = x + 'px';
            tip.style.top = y + 'px';
        }
        setTimeout(function () { tip.remove(); }, 6000);
    }

    function companyApplyFilter() {
        renderCompany();
    }

    function companyToggleFilter(id) {
        if (COMPANY_FILTER[id]) { delete COMPANY_FILTER[id]; } else { COMPANY_FILTER[id] = true; }
        companyApplyFilter();
    }

    function companySyncLegend() {
        $all('#companyLegend .vac-legend-item').forEach(function (item) {
            var id = item.getAttribute('data-emp');
            var sel = !!id && !!COMPANY_FILTER[id];
            item.classList.toggle('is-selected', sel);
            var c = item.querySelector('.mgr-legend-check');
            if (c) c.checked = sel;
            var name = item.getAttribute('data-name') || '';
            item.style.display = (!COMPANY_SEARCH || name.indexOf(COMPANY_SEARCH) >= 0) ? '' : 'none';
        });
    }

    function companyUpdateFilterBar() {
        var info = $('#companyFilterInfo');
        if (!info || !COMPANY) return;
        var n = companyFilterCount();
        info.textContent = n
            ? ('в календаре: ' + n + ' из ' + COMPANY.employees.length + ' сотрудников')
            : ('в календаре: все — ' + COMPANY.employees.length);
        var btn = $('#companyFilterReset');
        if (btn) btn.style.display = n ? '' : 'none';
    }

    function renderCompanyLegend() {
        var box = $('#companyLegend');
        box.innerHTML = '';
        var perEmp = {};
        (COMPANY.intervals || []).forEach(function (iv) {
            (perEmp[iv.employee_id] = perEmp[iv.employee_id] || []).push(iv);
        });
        Object.keys(perEmp).forEach(function (k) {
            perEmp[k].sort(function (a, b) { return a.start_date < b.start_date ? -1 : 1; });
        });
        COMPANY.employees.forEach(function (e) {
            var item = el('div', 'vac-legend-item is-picked');
            item.setAttribute('data-emp', String(e.id));
            item.setAttribute('data-name', String(e.full_name || '').toLowerCase());
            item.title = 'Нажмите, чтобы показать в календаре только этого сотрудника';
            var chk = document.createElement('input');
            chk.type = 'checkbox';
            chk.className = 'mgr-legend-check';
            chk.title = 'Показывать в сводном графике';
            chk.addEventListener('click', function (ev) {
                ev.stopPropagation();
                companyToggleFilter(String(e.id));
            });
            item.appendChild(chk);
            item.addEventListener('click', function () { companyToggleFilter(String(e.id)); });
            item.appendChild(el('div', 'vac-dot'));
            item.querySelector('.vac-dot').style.background = paletteFor(e.id);
            var txt = el('div');
            txt.appendChild(el('div', 'vac-legend-name', e.full_name));
            txt.appendChild(el('div', 'vac-legend-dep', e.position || e.department || ''));
            var periods = el('div', 'vac-legend-periods');
            (perEmp[e.id] || []).forEach(function (iv) {
                periods.appendChild(el('span', '', fmtRange(iv.start_date, iv.end_date) + (iv.request_status ? ' · ' + (STATUS_NAMES[iv.request_status] || iv.request_status) : '') + (+iv.bonus_requested ? ' · ★ надбавка' : '')));
            });
            if (!(perEmp[e.id] || []).length) {
                periods.appendChild(el('span', '', 'нет заявок'));
            }
            txt.appendChild(periods);
            item.appendChild(txt);
            box.appendChild(item);
        });
        companySyncLegend();
    }

    /* ---------- Согласование (начальник) ---------- */
    function loadManager() {
        api('manager_state').then(function (d) {
            MANAGER = d;
            renderManager();
        }).catch(function () {});
    }

    function renderManager() {
        var d = MANAGER;
        $('#mgrDep').textContent = d.department;
        var total = d.employees.length;
        var approved = d.employees.filter(function (e) { return e.status === 'approved'; }).length;
        var submitted = d.employees.filter(function (e) { return e.status === 'submitted'; }).length;
        var returned = d.employees.filter(function (e) { return e.status === 'returned'; }).length;
        $('#mgrStats').innerHTML = '';
        var stats = [[total, 'сотрудников в отделе'], [approved, 'утверждено графиков'], [submitted, 'на согласовании'], [returned, 'требуют решения']];
        stats.forEach(function (s) {
            var c = el('div', 'vac-stat');
            c.appendChild(el('div', 'vac-stat-value vac-accent', String(s[0])));
            c.appendChild(el('div', 'vac-stat-label', s[1]));
            $('#mgrStats').appendChild(c);
        });

        var mgrNote = $('#mgrNotice14');
        if (!mgrNote) {
            mgrNote = el('div', 'vac-fixed-note', NOTE14);
            mgrNote.id = 'mgrNotice14';
            $('#mgrTable').parentNode.insertBefore(mgrNote, $('#mgrTable'));
        }

        // таблица
        var tb = $('#mgrTable tbody');
        tb.innerHTML = '';
        if (!d.employees.length) {
            tb.innerHTML = '<tr><td colspan="7" style="color:var(--text-muted)">Подчинённые не назначены. Создайте группу ниже и добавьте в неё сотрудников — они появятся здесь.</td></tr>';
        }
        d.employees.forEach(function (e) {
            var tr = document.createElement('tr');
            var td;
            td = document.createElement('td'); td.textContent = e.full_name; tr.appendChild(td);
            td = document.createElement('td');
            var dot = el('div', 'vac-dot');
            dot.style.background = paletteFor(e.id);
            dot.style.width = '18px';
            dot.style.height = '18px';
            dot.style.borderRadius = '50%';
            dot.title = e.position || '';
            td.appendChild(dot); tr.appendChild(td);
            td = document.createElement('td'); td.textContent = e.limit; tr.appendChild(td);
            td = document.createElement('td'); td.textContent = e.used; tr.appendChild(td);
            td = document.createElement('td');
            var bonusPeriods = (d.intervals || []).filter(function (iv) {
                return iv.employee_id === e.id && +iv.bonus_requested;
            }).map(function (iv) { return fmtRange(iv.start_date, iv.end_date); });
            if (bonusPeriods.length) {
                var bp = el('span', 'vac-bonus-periods', '★ ' + bonusPeriods.join('; '));
                td.appendChild(bp);
            }
            tr.appendChild(td);
            td = document.createElement('td');
            var b = el('span', 'vac-badge ' + (STATUS_CLASSES[e.status] || 'vac-b-draft'), e.status ? STATUS_NAMES[e.status] : '—');
            td.appendChild(b); tr.appendChild(td);
            td = document.createElement('td');
            if (e.status === 'submitted') {
                var ok = el('button', 'vac-btn vac-btn-sm vac-btn-ok', 'Утвердить');
                ok.addEventListener('click', function () {
                    api('approve', { employee_id: e.id }).then(function (r) {
                        if (r.ok) { toast('График утверждён', 'ok'); loadManager(); }
                        else if (r.message) toast(r.message, 'error');
                    }).catch(function () {});
                });
                var back = el('button', 'vac-btn vac-btn-sm vac-btn-danger', 'Вернуть');
                back.addEventListener('click', function () { openReturnModal(e); });
                td.appendChild(ok); td.appendChild(document.createTextNode(' ')); td.appendChild(back);
            } else if (e.status === 'transfer_pending') {
                var ok2 = el('button', 'vac-btn vac-btn-sm vac-btn-ok', 'Согласовать перенос');
                ok2.addEventListener('click', function () {
                    api('approve', { employee_id: e.id }).then(function (r) {
                        if (r.ok) { toast('Перенос согласован: ушёл на подтверждение в отдел кадров', 'ok'); loadManager(); }
                        else if (r.message) toast(r.message, 'error');
                    }).catch(function () {});
                });
                var back2 = el('button', 'vac-btn vac-btn-sm vac-btn-danger', 'Вернуть');
                back2.addEventListener('click', function () { openReturnModal(e); });
                td.appendChild(ok2); td.appendChild(document.createTextNode(' ')); td.appendChild(back2);
            } else if (e.status === 'hr_review') {
                td.textContent = 'на подтверждении у отдела кадров';
            } else if (e.status === 'returned') {
                td.textContent = 'ожидает доработки';
            } else if (e.status === 'approved') {
                td.textContent = '✓';
            } else {
                td.textContent = '— ожидает отправки —';
            }
            if (e.unpaid && e.unpaid.status === 'submitted') {
                td.appendChild(document.createElement('br'));
                var ok3 = el('button', 'vac-btn vac-btn-sm vac-btn-ok', 'Утвердить (без содержания)');
                ok3.addEventListener('click', function () {
                    api('approve', { employee_id: e.id, unpaid: true }).then(function (r) {
                        if (r.ok) { toast('Отпуск без сохранения зарплаты согласован: на подтверждении в ОК', 'ok'); loadManager(); }
                        else if (r.message) toast(r.message, 'error');
                    }).catch(function () {});
                });
                var back3 = el('button', 'vac-btn vac-btn-sm vac-btn-danger', 'Вернуть (без содержания)');
                back3.addEventListener('click', function () { openReturnModal(e, true); });
                td.appendChild(ok3); td.appendChild(document.createTextNode(' ')); td.appendChild(back3);
            }
            tr.appendChild(td);
            tb.appendChild(tr);
        });

        // сводный календарь (v50: учитывает выбор сотрудников в легенде)
        mgrRenderCalendar();

        renderMgrLegend(d);
        renderGroups(d);
    }

    function mgrOnDate(iso, evt) {
        var d = MANAGER;
        var busy = mgrVisibleIntervals().filter(function (iv) { return iv.start_date <= iso && iv.end_date >= iso; });
        var label = iso.split('-').reverse().join('.');
        var text;
        if (!busy.length) {
            text = label + ': свободно';
        } else {
            var withNames = busy.map(function (iv) {
                var name = iv.full_name || ((d.employees.find(function (e) { return e.id === iv.employee_id; }) || {}).full_name) || ('#' + iv.employee_id);
                var st = iv.request_status ? (STATUS_NAMES[iv.request_status] || iv.request_status) : null;
                return (st ? st + ' · ' : '') + name + (+iv.bonus_requested ? ' · ★ надбавка' : '');
            });
            var order = { approved: 0, submitted: 1, transfer_pending: 2, hr_review: 3, returned: 4, draft: 5 };
            withNames.sort(function (a, b) {
                var ka = a.split(' · ')[0], kb = b.split(' · ')[0];
                return (order[ka] !== undefined ? order[ka] : 9) - (order[kb] !== undefined ? order[kb] : 9);
            });
            text = label + ' — отпуск: ' + withNames.join(', ') + (busy.length > 1 ? ' — ⚠ пересечение' : '');
        }
        $('#mgrDayInfo').textContent = text;
        // всплывающее окно рядом с выбранным днём
        $all('.vac-daytip').forEach(function (t) { t.remove(); });
        var tip = el('div', 'vac-daytip', text);
        document.body.appendChild(tip);
        if (evt && evt.clientX !== undefined) {
            var x = Math.min(evt.clientX + 12, window.innerWidth - tip.offsetWidth - 10);
            var y = Math.min(evt.clientY + 14, window.innerHeight - tip.offsetHeight - 10);
            tip.style.left = x + 'px';
            tip.style.top = y + 'px';
        }
        setTimeout(function () { tip.remove(); }, 6000);
    }

    /* ---------- v50: фильтр сотрудников на сводном графике ---------- */

    function mgrFilterCount() {
        var n = 0;
        for (var k in MGR_FILTER) { if (MGR_FILTER.hasOwnProperty(k)) n++; }
        return n;
    }

    function mgrVisibleIntervals() {
        var d = MANAGER;
        var ivs = (d && d.intervals) || [];
        if (!mgrFilterCount()) return ivs;
        return ivs.filter(function (iv) { return MGR_FILTER[String(iv.employee_id)]; });
    }

    function mgrRenderCalendar() {
        var d = MANAGER;
        var colors = {};
        // цвета по id детерминированы — считаем сами
        d.employees.forEach(function (e) { colors[e.id] = paletteFor(e.id); });
        renderYear($('#mgrCalendar'), d.year, holidaysSetFrom(d.holidays), [], mgrVisibleIntervals(), colors, {
            solidColors: true,
            onDate: function (iso, evt) { mgrOnDate(iso, evt); }
        });
    }

    function mgrUpdateFilterBar() {
        var d = MANAGER;
        var info = $('#mgrFilterInfo');
        if (!info || !d) return;
        var n = mgrFilterCount();
        info.textContent = n
            ? ('в календаре: ' + n + ' из ' + d.employees.length + ' сотрудников')
            : ('в календаре: все — ' + d.employees.length);
        var btn = $('#mgrFilterReset');
        if (btn) btn.style.display = n ? '' : 'none';
    }

    function mgrSyncLegendSelection() {
        $all('#mgrLegend .vac-legend-item').forEach(function (item) {
            var id = item.getAttribute('data-emp');
            var sel = !!id && !!MGR_FILTER[id];
            item.classList.toggle('is-selected', sel);
            var c = item.querySelector('.mgr-legend-check');
            if (c) c.checked = sel;
        });
    }

    function mgrApplyFilter() {
        if (!MANAGER) return;
        mgrRenderCalendar();
        mgrSyncLegendSelection();
        mgrUpdateFilterBar();
    }

    function mgrToggleFilter(id) {
        if (MGR_FILTER[id]) { delete MGR_FILTER[id]; } else { MGR_FILTER[id] = true; }
        mgrApplyFilter();
    }

    function renderMgrLegend(d) {
        var box = $('#mgrLegend');
        box.innerHTML = '';
        var perEmp = {};
        (d.intervals || []).forEach(function (iv) {
            (perEmp[iv.employee_id] = perEmp[iv.employee_id] || []).push(iv);
        });
        Object.keys(perEmp).forEach(function (k) {
            perEmp[k].sort(function (a, b) { return a.start_date < b.start_date ? -1 : 1; });
        });
        var list = el('div', 'vac-legend');
        d.employees.forEach(function (e) {
            var item = el('div', 'vac-legend-item is-picked');
            item.setAttribute('data-emp', String(e.id));
            item.title = 'Нажмите, чтобы показать в календаре только этого сотрудника';
            var chk = document.createElement('input');
            chk.type = 'checkbox';
            chk.className = 'mgr-legend-check';
            chk.title = 'Показывать в сводном графике';
            chk.addEventListener('click', function (ev) {
                ev.stopPropagation();
                mgrToggleFilter(String(e.id));
            });
            item.appendChild(chk);
            item.addEventListener('click', function () { mgrToggleFilter(String(e.id)); });
            item.appendChild(el('div', 'vac-dot'));
            item.querySelector('.vac-dot').style.background = paletteFor(e.id);
            var txt = el('div');
            txt.appendChild(el('div', 'vac-legend-name', e.full_name));
            txt.appendChild(el('div', 'vac-legend-dep', e.position || e.department || ''));
            var periods = el('div', 'vac-legend-periods');
            (perEmp[e.id] || []).forEach(function (iv) {
                periods.appendChild(el('span', '', fmtRange(iv.start_date, iv.end_date) + (iv.request_status ? ' · ' + (STATUS_NAMES[iv.request_status] || iv.request_status) : '') + (+iv.bonus_requested ? ' · ★ надбавка' : '')));
            });
            if (!(perEmp[e.id] || []).length) {
                periods.appendChild(el('span', '', 'нет заявок'));
            }
            txt.appendChild(periods);
            item.appendChild(txt);
            list.appendChild(item);
        });
        box.appendChild(list);
        mgrSyncLegendSelection();
        mgrUpdateFilterBar();
    }

    function holidaysSetFrom(list) {
        var s = {};
        (list || []).forEach(function (h) { s[h.holiday_date] = h.title; });
        return s;
    }

    var PALETTE = ['#91aff7', '#f7a8c4', '#a8f7c8', '#f7e0a8', '#c8a8f7', '#a8d4f7', '#f7b8a8', '#b8f7a8', '#f7a8f7', '#a8f7ef', '#e0f7a8', '#f7d4a8'];
    function paletteFor(id) { return PALETTE[id % PALETTE.length]; }

    function renderGroups(d) {
        var box = $('#mgrGroups');
        box.innerHTML = '';
        var people = (d.names && d.names.length) ? d.names : d.employees;
        d.groups.forEach(function (g) {
            var card = el('div', 'vac-group');
            var head = el('div', 'vac-group-head');
            head.appendChild(el('span', 'vac-group-name', g.name));
            var del = el('button', 'vac-btn vac-btn-sm vac-btn-danger', 'Удалить группу');
            del.addEventListener('click', function () {
                if (confirm('Удалить группу «' + g.name + '»?')) {
                    api('group_delete', { group_id: g.id }).then(function () { loadManager(); });
                }
            });
            head.appendChild(del);
            card.appendChild(head);
            var mem = el('div', 'vac-group-members');
            if (!g.members.length) mem.appendChild(el('span', 'vac-legend-empty', 'пусто'));
            g.members.forEach(function (m) {
                var chip = el('span', 'vac-chip', m.full_name);
                var x = el('span', 'vac-chip-x', '✕');
                x.addEventListener('click', function () {
                    api('group_remove_member', { member_id: m.id }).then(function () { loadManager(); });
                });
                chip.appendChild(x);
                mem.appendChild(chip);
            });
            card.appendChild(mem);
            var add = el('div', 'vac-group-add');
            var listId = 'vacEmpList' + g.id;
            var dl = el('datalist');
            dl.id = listId;
            people.forEach(function (e) {
                var o = document.createElement('option');
                o.value = e.full_name;
                dl.appendChild(o);
            });
            var inp = document.createElement('input');
            inp.type = 'text';
            inp.setAttribute('list', listId);
            inp.setAttribute('autocomplete', 'off');
            inp.placeholder = 'Начните вводить ФИО…';
            inp.style.cssText = 'width:100%;background:var(--bg-input);border:1px solid var(--border-card);color:var(--text-body);border-radius:10px;padding:9px 12px;font:inherit';
            var btn = el('button', 'vac-btn vac-btn-sm', '＋ Добавить');
            btn.addEventListener('click', function () {
                var q = inp.value.trim().toLowerCase();
                if (!q) { toast('Введите ФИО сотрудника', 'error'); return; }
                var exact = people.filter(function (e) { return e.full_name.toLowerCase() === q; });
                var part = people.filter(function (e) { return e.full_name.toLowerCase().indexOf(q) !== -1; });
                var target = exact.length === 1 ? exact[0] : (exact.length ? null : (part.length === 1 ? part[0] : null));
                if (!target) {
                    toast(part.length > 1 ? 'Уточните ФИО: ' + part.slice(0, 5).map(function (e) { return e.full_name; }).join(', ') : 'Сотрудник «' + inp.value.trim() + '» не найден', 'error');
                    return;
                }
                api('group_add_member', { group_id: g.id, employee_id: target.id }).then(function (r) {
                    if (r.ok) { toast('Добавлен: ' + target.full_name, 'ok'); loadManager(); }
                    else if (r.message) toast(r.message, 'error');
                });
            });
            add.appendChild(inp);
            add.appendChild(dl);
            add.appendChild(btn);
            card.appendChild(add);
            box.appendChild(card);
        });
    }

    $('#grpNew').addEventListener('click', function () {
        var name = $('#grpName').value.trim();
        if (!name) { toast('Введите название группы', 'error'); return; }
        api('group_create', { name: name }).then(function () {
            $('#grpName').value = '';
            loadManager();
        }).catch(function () {});
    });

    function openReturnModal(e, unpaid) {
        $('#retEmployee').value = e.id;
        $('#retName').textContent = e.full_name;
        $('#retComment').value = '';
        $('#vacReturnModal').classList.add('show');
        $('#vacReturnModal').dataset.unpaid = unpaid ? '1' : '';
        $('#retComment').focus();
    }
    $('#retCancel').addEventListener('click', function () { $('#vacReturnModal').classList.remove('show'); });
    $('#retSubmit').addEventListener('click', function () {
        var comment = $('#retComment').value.trim();
        if (!comment) { toast('Комментарий обязателен', 'error'); return; }
        var unpaidRet = $('#vacReturnModal').dataset.unpaid === '1';
        api('return', { employee_id: $('#retEmployee').value, comment: comment, unpaid: unpaidRet }).then(function (r) {
            $('#vacReturnModal').classList.remove('show');
            if (r.ok) { toast(unpaidRet ? 'Заявка без содержания возвращена сотруднику' : 'График возвращён сотруднику', 'ok'); loadManager(); }
            else if (r.message) toast(r.message, 'error');
        }).catch(function () {});
    });

    /* ---------- Отдел кадров ---------- */
    function loadHr() {
        api('hr_state').then(function (d) {
            HR = d;
            $('#hrYear').textContent = d.year;

            var tcard = $('#hrTransferCard');
            var transfers = d.transfers || [];
            if (transfers.length) {
                tcard.style.display = '';
                var ttb = $('#hrTransfers tbody');
                ttb.innerHTML = '';
                transfers.forEach(function (t, idx) {
                    var trr = document.createElement('tr');
                    var td;
                    td = document.createElement('td'); td.textContent = idx + 1; trr.appendChild(td);
                    td = document.createElement('td'); td.textContent = t.full_name; trr.appendChild(td);
                    td = document.createElement('td'); td.textContent = t.department || '—'; trr.appendChild(td);
                    td = document.createElement('td'); td.textContent = t.periods || '—'; trr.appendChild(td);
                    td = document.createElement('td'); td.textContent = t.total_days + (+t.unpaid_days ? ' (за свой счёт: ' + t.unpaid_days + ')' : ''); trr.appendChild(td);
                    td = document.createElement('td'); td.textContent = t.manager_approved_by || ''; trr.appendChild(td);
                    td = document.createElement('td');
                    var okb = el('button', 'vac-btn vac-btn-sm vac-btn-ok', 'Подтвердить');
                    okb.addEventListener('click', function () {
                        api('hr_transfer_approve', { request_id: t.request_id }).then(function (r) {
                            if (r.ok) { toast('Перенос подтверждён', 'ok'); loadHr(); }
                            else if (r.message) toast(r.message, 'error');
                        }).catch(function () {});
                    });
                    td.appendChild(okb);
                    td.appendChild(document.createTextNode(' '));
                    var rb = el('button', 'vac-btn vac-btn-sm vac-btn-danger', 'Вернуть');
                    rb.addEventListener('click', function () {
                        var c = prompt('Комментарий для сотрудника (необязательно):') || '';
                        api('hr_transfer_return', { request_id: t.request_id, comment: c }).then(function (r) {
                            if (r.ok) { toast('Перенос возвращён сотруднику', 'ok'); loadHr(); }
                            else if (r.message) toast(r.message, 'error');
                        }).catch(function () {});
                    });
                    td.appendChild(rb);
                    trr.appendChild(td);
                    ttb.appendChild(trr);
                });
            } else {
                tcard.style.display = 'none';
            }
            var tb = $('#hrTable tbody');
            tb.innerHTML = '';
            d.approved.forEach(function (a, idx) {
                var tr = document.createElement('tr');
                var td;
                td = document.createElement('td'); td.textContent = idx + 1; tr.appendChild(td);
                td = document.createElement('td'); td.textContent = a.full_name; tr.appendChild(td);
                td = document.createElement('td'); td.textContent = a.department || '—'; tr.appendChild(td);
                td = document.createElement('td'); td.textContent = a.periods || '—'; tr.appendChild(td);
                td = document.createElement('td'); td.textContent = a.total_days + (+a.unpaid_days ? ' (за свой счёт: ' + a.unpaid_days + ')' : ''); tr.appendChild(td);
                td = document.createElement('td'); td.textContent = a.reviewed_by || ''; tr.appendChild(td);
                td = document.createElement('td'); td.textContent = 'патч 2'; tr.appendChild(td);
                tb.appendChild(tr);
            });
            if (!d.approved.length) {
                tb.innerHTML = '<tr><td colspan="7" style="color:var(--text-muted)">Утверждённых графиков пока нет</td></tr>';
            }
            // редактор лимитов
            // панель выгрузки/загрузки индивидуальных лимитов (v35)
            var ltable = $('#hrLimits');
            var lbar = $('#hrLimitBar');
            if (!lbar) {
                lbar = document.createElement('div');
                lbar.id = 'hrLimitBar';
                lbar.style.cssText = 'display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:10px 0;';
                var lbExp = el('button', 'vac-btn', 'Выгрузить лимиты (CSV)');
                lbExp.addEventListener('click', exportLimitsCsv);
                var lbImp = el('button', 'vac-btn', 'Загрузить исправленную версию');
                lbImp.addEventListener('click', function () { document.getElementById('hrLimitFile').click(); });
                var lbHint = el('span', 'vac-history', 'пустая ячейка = вернуть базовый лимит');
                lbar.appendChild(lbExp); lbar.appendChild(lbImp); lbar.appendChild(lbHint);
                var lf = document.createElement('input');
                lf.type = 'file'; lf.id = 'hrLimitFile'; lf.accept = '.csv';
                lf.style.display = 'none';
                lf.addEventListener('change', function () {
                    if (this.files && this.files[0]) importLimitsCsv(this.files[0]);
                    this.value = '';
                });
                lbar.appendChild(lf);
                ltable.parentNode.insertBefore(lbar, ltable);
            }
            var lb = $('#hrLimits tbody');
            lb.innerHTML = '';
            d.employees.forEach(function (e) {
                var tr = document.createElement('tr');
                var td;
                td = document.createElement('td'); td.textContent = e.full_name; tr.appendChild(td);
                td = document.createElement('td'); td.textContent = e.department || '—'; tr.appendChild(td);
                td = document.createElement('td');
                var wrap = el('div', 'vac-limit-edit');
                var inp = el('input');
                inp.type = 'text'; inp.value = e.personal_limit === null ? '' : e.personal_limit;
                inp.placeholder = 'базовый';
                wrap.appendChild(inp);
                var btn = el('button', 'vac-btn vac-btn-sm', 'Задать');
                btn.addEventListener('click', function () {
                    var v = inp.value.trim();
                    if (v === '') { toast('Введите значение или очистите для базового', 'error'); return; }
                    var reason = prompt('Причина изменения лимита (необязательно):') || '';
                    api('set_limit', { employee_id: e.id, limit: v, reason: reason }).then(function (r) {
                        if (r.ok) { toast('Лимит обновлён', 'ok'); loadHr(); }
                        else if (r.message) toast(r.message, 'error');
                    }).catch(function () {});
                });
                wrap.appendChild(btn);
                td.appendChild(wrap);
                tr.appendChild(td);
                td = document.createElement('td');
                var hist = el('span', 'vac-history', 'история');
                hist.addEventListener('click', function () { showLimitHistory(e); });
                td.appendChild(hist);
                td.appendChild(document.createTextNode(' · '));
                var rm = el('span', 'vac-history', 'убрать');
                rm.title = 'Убрать сотрудника из списков (уволенный): пропадёт со всех вкладок и календарей';
                rm.addEventListener('click', function () {
                    if (!confirm('Убрать сотрудника «' + e.full_name + '» из списков? Вернуть сможет администратор в настройках.')) return;
                    api('employee_deactivate', { employee_id: e.id }).then(function (r) {
                        if (r.ok) { toast('Сотрудник убран из списков', 'ok'); loadHr(); }
                        else if (r.message) toast(r.message, 'error');
                    }).catch(function () {});
                });
                td.appendChild(rm);
                tr.appendChild(td);
                lb.appendChild(tr);
            });
        }).catch(function () {});
    }

    function showLimitHistory(e) {
        api('limit_history', { employee_id: e.id }).then(function (d) {
            var lines = d.history.map(function (h) {
                return (h.created_at || '').slice(0, 16).replace('T', ' ') + ' — ' +
                    (h.old_limit === null ? 'базовый' : h.old_limit) + ' → ' + h.new_limit +
                    ' (' + h.changed_by + (h.reason ? ', ' + h.reason : '') + ')';
            });
            openModalText('История лимитов — ' + e.full_name, lines.length ? lines.join('\n') : 'Изменений не было.');
        }).catch(function () {});
    }

    $('#hrExport').addEventListener('click', function () {
        if (!HR) return;
        // Одна строка — один период отпуска, в хронологическом порядке дат начала
        var rows = [['№', 'Фамилия', 'Имя', 'Отчество', 'Отдел', 'Дата начала', 'Дата окончания', 'Дней', 'Надбавка', 'Без содержания', 'Приказ (да/нет)', 'Дата приказа']];
        var fmtDate = function (iso) { return iso ? iso.slice(8, 10) + '.' + iso.slice(5, 7) + '.' + iso.slice(0, 4) : ''; };
        var fioParts = function (full) {
            var p = String(full || '').trim().split(/\s+/);
            return [p[0] || '', p[1] || '', p.slice(2).join(' ')];
        };
        var seq = (HR.periods || []).slice().sort(function (x, y) {
            return x.start_date < y.start_date ? -1 : x.start_date > y.start_date ? 1 : (x.full_name < y.full_name ? -1 : 1);
        });
        seq.forEach(function (pr, i) {
            var fio = fioParts(pr.full_name);
            rows.push([i + 1, fio[0], fio[1], fio[2], pr.department || '', fmtDate(pr.start_date), fmtDate(pr.end_date), pr.days, +pr.bonus ? 'да' : '', +pr.unpaid ? 'да' : '', '', '']);
        });
        var csv = '\ufeff' + rows.map(function (r) {
            return r.map(function (v) { return '"' + String(v === undefined ? '' : v).replace(/"/g, '""') + '"'; }).join(';');
        }).join('\r\n');
        var blob = new Blob([csv], { type: 'text/csv;charset=utf-8' });
        var a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = 'vacations_' + HR.year + '.csv';
        a.click();
        URL.revokeObjectURL(a.href);
    });

    /* ---------- Админ ---------- */
    function loadAdmin(year) {
        api('admin_state', { year: year || undefined }).then(function (d) {
            ADMIN = d;
            var yearsBar = $('#aYearsBar');
            if (!yearsBar) {
                yearsBar = document.createElement('div');
                yearsBar.id = 'aYearsBar';
                yearsBar.style.cssText = 'display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:6px 0 14px;';
                yearsBar.appendChild(el('span', 'vac-hint', 'Годы планирования:'));
                var asel = document.createElement('select');
                asel.id = 'aYearSel';
                asel.title = 'Год для действий ниже. Актуальный год — то, что по умолчанию видят все сотрудники.';
                asel.style.cssText = 'background:var(--bg-input);color:var(--text-light);border:1px solid var(--border-card);border-radius:8px;padding:4px 8px;';
                yearsBar.appendChild(asel);
                var btnNew = el('button', 'vac-btn vac-btn-sm', 'Создать год');
                btnNew.addEventListener('click', function () {
                    var y = parseInt(prompt('Год для планирования (например 2028):', ''), 10);
                    if (!y || y < 2026 || y > 2100) { toast('Некорректный год', 'error'); return; }
                    api('year_create', { year: y }).then(function (r) {
                        if (r.ok) {
                            toast('Год ' + y + ' создан: лимиты скопированы, дедлайны пустые, окно сбора закрыто', 'ok');
                            loadState(YEAR).then(function () {
                                renderMy();
                                showTab(currentTab);
                            });
                            loadAdmin();
                        }
                        else if (r.message) toast(r.message, 'error');
                    }).catch(function () {});
                });
                var btnAct = el('button', 'vac-btn vac-btn-sm', 'Сделать актуальным');
                btnAct.addEventListener('click', function () {
                    var y = parseInt($('#aYearSel').value, 10);
                    if (!confirm('Сделать ' + y + ' год актуальным? Сотрудники увидят его календарь по умолчанию. Прошлый год останется доступен через переключатель года.')) return;
                    api('year_activate', { year: y }).then(function (r) {
                        if (r.ok) {
                            toast('Актуальный год: ' + y, 'ok');
                            loadState(YEAR).then(function () {
                                renderMy();
                                showTab(currentTab);
                            });
                            loadAdmin();
                        }
                        else if (r.message) toast(r.message, 'error');
                    }).catch(function () {});
                });
                var btnReset = el('button', 'vac-btn vac-btn-sm vac-btn-danger', 'Сбросить распределение года');
                btnReset.addEventListener('click', function () {
                    var y = parseInt($('#aYearSel').value, 10);
                    var c = prompt('Сброс удалит ВСЕ заявки и интервалы за ' + y + ' год (лимиты и настройки останутся).\nДля подтверждения введите год:', '');
                    if (String(c).trim() !== String(y)) { toast('Год введён неверно — сброс отменён', 'error'); return; }
                    api('year_reset', { year: y, confirm: String(y) }).then(function (r) {
                        if (r.ok) {
                            toast('Распределение за ' + y + ' год сброшено, окно сбора открыто', 'ok');
                            loadState(YEAR).then(function () {
                                renderMy();
                                showTab(currentTab);
                            });
                            loadAdmin();
                        }
                        else if (r.message) toast(r.message, 'error');
                    }).catch(function () {});
                });
                yearsBar.appendChild(btnNew); yearsBar.appendChild(btnAct); yearsBar.appendChild(btnReset);
                var card = $('#aYear') ? $('#aYear').closest('.vac-card') : null;
                if (card) card.insertBefore(yearsBar, card.firstChild);
            }
            var asel2 = $('#aYearSel');
            if (!asel2.dataset.bound) {
                asel2.dataset.bound = '1';
                asel2.addEventListener('change', function () {
                    loadAdmin(parseInt(asel2.value, 10) || undefined);
                });
            }
            asel2.innerHTML = '';
            (d.years || []).forEach(function (yy) {
                var o = document.createElement('option');
                o.value = yy.year;
                o.textContent = yy.year + (+yy.is_current === 1 ? ' — актуальный' : '');
                if (+yy.year === +d.settings.year) o.selected = true;
                asel2.appendChild(o);
            });
            $('#aYear').value = d.settings.year;
            var yrLbl = $('#aYearLabel');
            if (!yrLbl) {
                yrLbl = el('span', 'vac-hint', '');
                yrLbl.id = 'aYearLabel';
                var ayEl = $('#aYear');
                ayEl.parentNode.appendChild(yrLbl);
            }
            yrLbl.textContent = (+d.settings.is_current === 1 ? 'актуальный год' : 'год ' + d.settings.year + ' (не актуальный)') +
                ' · лимиты «Отдела кадров» правятся в выбранном выше году (селектор года в шапке)';
            $('#aLimit').value = d.settings.default_limit;
            $('#aCollect').value = d.settings.collect_deadline || '';
            $('#aSign').value = d.settings.sign_deadline || '';
            $('#aRemind').value = d.settings.remind_days;
            $('#aOpen').checked = +d.settings.collect_open === 1;

            var hb = $('#aHolidays');
            hb.innerHTML = '';
            d.holidays.forEach(function (h) {
                var li = el('li', '', fmtRu(h.holiday_date) + ' — ' + h.title + ' ');
                var x = el('button', 'vac-btn vac-btn-sm vac-btn-danger', '✕');
                x.addEventListener('click', function () {
                    api('holiday_delete', { id: h.id }).then(loadAdmin);
                });
                li.appendChild(x);
                hb.appendChild(li);
            });

            var tb = $('#aEmployees tbody');
            tb.innerHTML = '';
            d.employees.forEach(function (e) {
                var tr = document.createElement('tr');
                var td;
                td = document.createElement('td'); td.textContent = e.full_name; tr.appendChild(td);
                td = document.createElement('td'); td.textContent = e.login; tr.appendChild(td);
                td = document.createElement('td'); td.textContent = e.department || '—'; tr.appendChild(td);
                td = document.createElement('td');
                var m = el('input'); m.type = 'checkbox'; m.checked = +e.is_manager === 1;
                m.addEventListener('change', function () { saveEmployeeFlags(e.id, m.checked, hrBox.checked); });
                td.appendChild(m); tr.appendChild(td);
                td = document.createElement('td');
                var hrBox = el('input'); hrBox.type = 'checkbox'; hrBox.checked = +e.is_hr === 1;
                hrBox.addEventListener('change', function () { saveEmployeeFlags(e.id, m.checked, hrBox.checked); });
                td.appendChild(hrBox); tr.appendChild(td);
                td = document.createElement('td');
                if (+e.active === 0) {
                    td.appendChild(el('span', 'vac-int-unpaid', 'убран'));
                    td.appendChild(document.createTextNode(' '));
                    var rb = el('button', 'vac-btn vac-btn-sm', 'Вернуть');
                    rb.addEventListener('click', function () {
                        api('employee_restore', { employee_id: e.id }).then(function (r) {
                            if (r.ok) { toast('Сотрудник вернулся в списки', 'ok'); loadAdmin(); }
                            else if (r.message) toast(r.message, 'error');
                        }).catch(function () {});
                    });
                    td.appendChild(rb);
                } else {
                    td.textContent = '—';
                }
                tr.appendChild(td);
                tb.appendChild(tr);
            });

            var tplBody = $('#aTemplates tbody');
            tplBody.innerHTML = '';
            (d.templates || []).forEach(function (t) {
                var tr = document.createElement('tr');
                var td;
                td = document.createElement('td');
                td.textContent = t.doc_type === 'transfer' ? 'О переносе' : (t.doc_type === 'unpaid' ? 'Без сохранения зарплаты' : 'О начале отпуска');
                tr.appendChild(td);
                td = document.createElement('td'); td.textContent = t.filename; tr.appendChild(td);
                td = document.createElement('td'); td.textContent = (t.created_at || '').slice(0, 16).replace('T', ' '); tr.appendChild(td);
                td = document.createElement('td');
                var dl = el('a', 'vac-btn vac-btn-sm', 'Скачать');
                dl.href = 'vacation_doc.php?action=download_template&doc_type=' + encodeURIComponent(t.doc_type);
                dl.setAttribute('download', '');
                var del = el('button', 'vac-btn vac-btn-sm vac-btn-danger', 'Удалить');
                del.addEventListener('click', function () {
                    api('template_delete', { template_id: t.id }).then(loadAdmin);
                });
                td.appendChild(dl);
                td.appendChild(del);
                tr.appendChild(td);
                tplBody.appendChild(tr);
            });
            if (!(d.templates || []).length) {
                tplBody.innerHTML = '<tr><td colspan="4" style="color:var(--text-muted)">Шаблоны не загружены — используется файл по умолчанию templates/notice_template.docx</td></tr>';
            }

            var nb = $('#aNotifications');
            nb.innerHTML = '';
            d.notifications.forEach(function (n) {
                var tr = document.createElement('tr');
                var td;
                td = document.createElement('td'); td.textContent = (n.created_at || '').slice(0, 16).replace('T', ' '); tr.appendChild(td);
                td = document.createElement('td'); td.textContent = (n.full_name || n.recipient_login); tr.appendChild(td);
                td = document.createElement('td'); td.textContent = n.type + ' · ' + n.channel; tr.appendChild(td);
                td = document.createElement('td'); td.textContent = n.subject; tr.appendChild(td);
                td = document.createElement('td'); td.textContent = n.status; tr.appendChild(td);
                nb.appendChild(tr);
            });
            if (!d.notifications.length) nb.innerHTML = '<tr><td colspan="5" style="color:var(--text-muted)">Пока пусто (отправка писем и уведомлений MAX — патч 2)</td></tr>';
        }).catch(function () {});
    }

    function saveEmployeeFlags(id, isManager, isHr) {
        api('employee_update', { employee_id: id, is_manager: isManager, is_hr: isHr })
            .then(function (r) { if (r.ok) toast('Права сотрудника обновлены', 'ok'); })
            .catch(function () {});
    }

    $('#aSave').addEventListener('click', function () {
        api('settings_save', {
            year: $('#aYear').value,
            default_limit: $('#aLimit').value,
            collect_deadline: $('#aCollect').value,
            sign_deadline: $('#aSign').value,
            remind_days: $('#aRemind').value,
            collect_open: $('#aOpen').checked,
        }).then(function (r) {
            if (r.ok) { toast('Настройки сохранены', 'ok'); loadAdmin(); }
        }).catch(function () {});
    });

    $('#aTplUpload').addEventListener('click', function () {
        var f = $('#aTplFile').files[0];
        if (!f) { toast('Выберите файл .docx', 'error'); return; }
        var fd = new FormData();
        fd.append('action', 'upload_template');
        fd.append('csrf', CSRF);
        fd.append('doc_type', $('#aTplType').value);
        fd.append('file', f);
        fetch('vacation_doc.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function (resp) { return resp.json().catch(function () { throw new Error('HTTP ' + resp.status); }); })
            .then(function (r) {
                if (r.ok) {
                    toast('Шаблон загружен', 'ok');
                    $('#aTplFile').value = '';
                    loadAdmin();
                } else {
                    toast(r.message || 'Ошибка загрузки шаблона', 'error');
                }
            })
            .catch(function (e) { toast('Ошибка загрузки шаблона: ' + e.message, 'error'); });
    });

    $('#aHolidayAdd').addEventListener('click', function () {
        api('holiday_add', { date: $('#aHolidayDate').value, title: $('#aHolidayTitle').value })
            .then(function (r) {
                if (r.ok) { $('#aHolidayDate').value = ''; $('#aHolidayTitle').value = ''; loadAdmin(); }
                else if (r.message) toast(r.message, 'error');
            }).catch(function () {});
    });

    $('#aUploadBtn').addEventListener('click', function () {
        var f = $('#aUploadFile').files[0];
        if (!f) { toast('Выберите файл Excel или CSV', 'error'); return; }
        var fd = new FormData();
        fd.append('csrf', CSRF);
        fd.append('file', f);
        fetch('vacation_upload.php', { method: 'POST', body: fd })
            .then(function (r) {
                return r.text().then(function (t) {
                    var d;
                    try { d = JSON.parse(t); }
                    catch (e) {
                        throw { message: 'Сервер вернул нестандартный ответ (HTTP ' + r.status + '). Подробности — в логах PHP (/var/log/apache2/error.log).' };
                    }
                    return d;
                });
            })
            .then(function (d) {
                if (d.ok) {
                    var parts = ['Загружено сотрудников: ' + d.loaded];
                    if (d.linked) parts.push('логинов подставлено из LDAP: ' + d.linked);
                    if (d.pending) parts.push('ожидают привязки по e-mail: ' + d.pending);
                    if (d.not_in_ldap) parts.push('не найдены в LDAP: ' + d.not_in_ldap);
                    toast(parts.join(', '), 'ok');
                    if (d.warnings && d.warnings.length) {
                        openModalText('Предупреждения при загрузке', d.warnings.join('\n'));
                    }
                    loadAdmin();
                } else {
                    toast(d.message || 'Ошибка загрузки', 'error');
                }
            }).catch(function (err) { toast(err && err.message ? err.message : 'Ошибка загрузки файла', 'error'); });
    });

    /* ---------- загрузка из справочника doc-ack (v40) ---------- */
    $('#aDirectoryBtn').addEventListener('click', function () {
        var btn = this;
        btn.disabled = true;
        fetch('vacation_directory.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ csrf: CSRF }),
        }).then(function (r) {
            return r.text().then(function (t) {
                var d;
                try { d = JSON.parse(t); }
                catch (e) {
                    throw { message: 'Сервер вернул нестандартный ответ (HTTP ' + r.status + '). Подробности — в логах PHP (/var/log/apache2/error.log).' };
                }
                return d;
            });
        }).then(function (d) {
            if (d.ok) {
                var parts = [];
                if (d.added) parts.push('добавлено новых: ' + d.added);
                if (d.updated) parts.push('обновлено: ' + d.updated);
                if (d.linked) parts.push('привязано по e-mail: ' + d.linked);
                if (d.outside) parts.push('есть в отпусках, но нет в справочнике: ' + d.outside);
                if (d.no_login) parts.push('в справочнике без логина: ' + d.no_login);
                if (!parts.length) parts.push('изменений нет — список уже актуален');
                toast('Справочник загружен: ' + parts.join(', '), 'ok');
                if (d.warnings && d.warnings.length) {
                    openModalText('Предупреждения', d.warnings.join('\n'));
                }
                loadAdmin();
            } else {
                toast(d.message || 'Ошибка загрузки справочника', 'error');
            }
        }).catch(function (err) {
            toast(err && err.message ? err.message : 'Ошибка загрузки справочника', 'error');
        }).then(function () {
            btn.disabled = false;
        });
    });

    /* ---------- выгрузка/загрузка индивидуальных лимитов (v35) ---------- */
    function escapeHtml(s) {
        return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function exportLimitsCsv() {
        if (!HR || !HR.employees) return;
        var rows = [['Год', 'Логин', 'ФИО', 'Отдел', 'Должность', 'Индивидуальный лимит', 'Базовый лимит']];
        HR.employees.forEach(function (e) {
            rows.push([
                HR.year,
                e.login || '',
                e.full_name || '',
                e.department || '',
                e.position || '',
                e.personal_limit === null ? '' : e.personal_limit,
                HR.default_limit
            ]);
        });
        var csv = '\ufeff' + rows.map(function (r) {
            return r.map(function (v) { return '"' + String(v === undefined ? '' : v).replace(/"/g, '""') + '"'; }).join(';');
        }).join('\r\n');
        var blob = new Blob([csv], { type: 'text/csv;charset=utf-8' });
        var a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = 'vacation_limits_' + HR.year + '.csv';
        a.click();
        URL.revokeObjectURL(a.href);
    }

    function parseDelimCsv(text, delim) {
        var rows = [], row = [], cur = '', inQ = false, i = 0;
        while (i < text.length) {
            var ch = text[i];
            if (inQ) {
                if (ch === '"') {
                    if (text[i + 1] === '"') { cur += '"'; i += 2; continue; }
                    inQ = false; i++; continue;
                }
                cur += ch; i++;
            } else if (ch === '"') {
                inQ = true; i++;
            } else if (ch === delim) {
                row.push(cur); cur = ''; i++;
            } else if (ch === '\n' || ch === '\r') {
                if (ch === '\r' && text[i + 1] === '\n') i++;
                row.push(cur); rows.push(row); row = []; cur = ''; i++;
            } else {
                cur += ch; i++;
            }
        }
        if (cur !== '' || row.length) { row.push(cur); rows.push(row); }
        return rows;
    }

    function openLimitsPreview(title, html, applyLabel, onApply) {
        var ov = document.createElement('div');
        ov.className = 'vac-modal-overlay show';
        ov.innerHTML =
            '<div class="vac-modal">' +
            '<h3>' + escapeHtml(title) + '</h3>' +
            '<p style="color:var(--text-light);white-space:pre-wrap;max-height:50vh;overflow:auto">' + html + '</p>' +
            '<div class="vac-modal-actions">' +
            '<button type="button" class="vac-btn" data-a="cancel">Отмена</button>' +
            '<button type="button" class="vac-btn vac-btn-ok" data-a="apply">' + escapeHtml(applyLabel) + '</button>' +
            '</div></div>';
        document.body.appendChild(ov);
        ov.querySelector('[data-a="cancel"]').addEventListener('click', function () { ov.remove(); });
        ov.querySelector('[data-a="apply"]').addEventListener('click', function () { ov.remove(); onApply(); });
    }

    function importLimitsCsv(file) {
        var fr = new FileReader();
        fr.onload = function () {
            var bytes = new Uint8Array(fr.result);
            var text;
            try {
                text = new TextDecoder('utf-8', { fatal: false }).decode(bytes);
                if (bytes[0] !== 0xEF && /[\uFFFD]/.test(text)) {
                    text = new TextDecoder('windows-1251').decode(bytes);
                }
            } catch (e) {
                text = new TextDecoder('windows-1251').decode(bytes);
            }
            if (text.charCodeAt(0) === 0xFEFF) text = text.slice(1);

            var firstLine = (text.split('\n')[0] || '');
            var delim = firstLine.split(';').length >= firstLine.split(',').length ? ';' : ',';
            var rows = parseDelimCsv(text, delim);
            if (rows.length < 2) {
                openModalText('Импорт лимитов', 'Файл пуст или не распознан.');
                return;
            }
            var head = rows[0].map(function (h) { return String(h || '').trim().toLowerCase(); });
            var iLogin = head.findIndex(function (h) { return h.indexOf('логин') >= 0; });
            var iLimit = head.findIndex(function (h) {
                return h.indexOf('индивидуальн') >= 0 || h.indexOf('персональн') >= 0 ||
                    (h.indexOf('личн') >= 0 && h.indexOf('лимит') >= 0);
            });
            if (iLimit < 0) iLimit = head.findIndex(function (h) { return h.indexOf('лимит') >= 0; });
            var iYear = head.findIndex(function (h) { return h.indexOf('год') >= 0 && h.indexOf('логин') < 0; });
            if (iYear >= 0) {
                var yearsInFile = [];
                for (var yi = 1; yi < rows.length; yi++) {
                    var yv = String((rows[yi] || [])[iYear] || '').trim();
                    if (yv) yearsInFile.push(yv);
                }
                var uniq = Array.from(new Set(yearsInFile));
                if (uniq.length && uniq.some(function (yv) { return yv !== String(HR.year); })) {
                    openModalText('Импорт лимитов — файл не применён',
                        'В файле указан год: ' + uniq.join(', ') + ', а в интерфейсе выбран ' + HR.year +
                        '. Переключите год селектором или используйте файл нужного года.');
                    return;
                }
            }
            if (iLogin < 0 || iLimit < 0) {
                openModalText('Импорт лимитов',
                    'Не найдены колонки «Логин» и «Индивидуальный лимит».\n' +
                    'Используйте файл, выгруженный кнопкой «Выгрузить лимиты (CSV)» — правьте значения и загружайте обратно.');
                return;
            }
            var byLogin = {};
            (HR.employees || []).forEach(function (e) {
                byLogin[String(e.login || '').trim().toLowerCase()] = e;
            });
            var changes = [], errors = [], unchanged = 0;
            for (var i = 1; i < rows.length; i++) {
                var r = rows[i];
                if (!r || r.length < 2) continue;
                var login = String(r[iLogin] || '').trim().toLowerCase();
                if (!login) continue;
                var raw = String(r[iLimit] || '').trim().replace(/\s+/g, '').replace(',', '.');
                var emp = byLogin[login];
                if (!emp) { errors.push('строка ' + (i + 1) + ': логин «' + r[iLogin] + '» не найден'); continue; }
                if (raw === '') {
                    if (emp.personal_limit === null) { unchanged++; continue; }
                    changes.push({ employee_id: emp.id, limit: null, label: emp.full_name + ' (' + emp.login + '): ' + emp.personal_limit + ' → базовый (' + HR.default_limit + ')' });
                } else if (/^\d+$/.test(raw) && +raw >= 1 && +raw <= 365) {
                    if (emp.personal_limit !== null && +raw === emp.personal_limit) { unchanged++; continue; }
                    changes.push({ employee_id: emp.id, limit: +raw, label: emp.full_name + ' (' + emp.login + '): ' + (emp.personal_limit === null ? 'базовый' : emp.personal_limit) + ' → ' + (+raw) });
                } else {
                    errors.push('строка ' + (i + 1) + ': некорректный лимит «' + r[iLimit] + '» (нужно число 1–365 или пусто)');
                }
            }
            if (errors.length) {
                openModalText('Импорт лимитов — файл не применён',
                    'Найдены ошибки, ничего не изменено:\n' + errors.join('\n') + '\n\nИсправьте файл и загрузите снова.');
                return;
            }
            if (!changes.length) {
                openModalText('Импорт лимитов', 'Изменений нет: все значения совпадают с текущими.');
                return;
            }
            var list = changes.slice(0, 150).map(function (c, n) { return (n + 1) + '. ' + escapeHtml(c.label); }).join('\n');
            if (changes.length > 150) list += '\n… и ещё ' + (changes.length - 150);
            openLimitsPreview(
                'Импорт лимитов — предпросмотр',
                'Будет изменено: ' + changes.length + ', без изменений: ' + unchanged + '.\n\n' + list,
                'Применить (' + changes.length + ')',
                function () {
                    var reason = prompt('Причина изменения (будет записана в историю), необязательно:', 'Импорт из CSV') || 'Импорт из CSV';
                    api('limits_import', {
                        reason: reason,
                        items: changes.map(function (c) { return { employee_id: c.employee_id, limit: c.limit }; })
                    }).then(function (r) {
                        if (r.ok) {
                            toast('Применено изменений: ' + r.applied + (r.skipped ? ', пропущено: ' + r.skipped : '') + (r.errors && r.errors.length ? ', ошибок: ' + r.errors.length : ''), 'ok');
                            loadHr();
                        } else if (r.message) toast(r.message, 'error');
                    }).catch(function () {});
                }
            );
        };
        fr.onerror = function () { toast('Не удалось прочитать файл', 'error'); };
        fr.readAsArrayBuffer(file);
    }

    /* ---------- модалка текста ---------- */
    function openModalText(title, text) {
        $('#modalInfoTitle').textContent = title;
        $('#modalInfoText').textContent = text;
        $('#vacInfoModal').classList.add('show');
    }
    $('#infoClose').addEventListener('click', function () { $('#vacInfoModal').classList.remove('show'); });

    /* ---------- привязки кнопок ---------- */
    if ($('#fUnpaid')) {
        $('#fUnpaid').addEventListener('change', function () {
            if (this.checked) { $('#fBonus').checked = false; $('#fBonus').disabled = true; }
            else { $('#fBonus').disabled = false; }
        });
    }
    $('#vacAddBtn').addEventListener('click', addOrSaveInterval);
    $('#vacCancelEdit').addEventListener('click', resetEdit);
    $('#vacSubmitBtn').addEventListener('click', function () { submitRequest(false); });

    /* ---------- состояние и запуск ---------- */
    function loadState(year) {
        return api('state', { year: year || undefined }).then(function (d) {
            STATE = d;
            CSRF = d.csrf;
            YEAR = d.settings.year;
            // заголовок страницы
            $('#vacYearTitle').textContent = 'График отпусков на ' + YEAR + ' год';
            var ysel = $('#vacYearSelect');
            if (!ysel) {
                ysel = document.createElement('select');
                ysel.id = 'vacYearSelect';
                ysel.title = 'Переключение года: обычные дни добавляются только в актуальном году, «без сохранения зарплаты» — в любой год';
                ysel.style.cssText = 'margin-left:12px;background:var(--bg-input);color:var(--text-light);border:1px solid var(--border-card);border-radius:8px;padding:4px 8px;';
                ysel.addEventListener('change', function () { switchYear(ysel.value); });
                var yt = $('#vacYearTitle');
                yt.parentNode.insertBefore(ysel, yt.nextSibling);
            }
            ysel.innerHTML = '';
            (d.years || []).forEach(function (yy) {
                var o = document.createElement('option');
                o.value = yy.year;
                o.textContent = yy.year + (+yy.is_current === 1 ? ' — актуальный' : '');
                if (+yy.year === YEAR) o.selected = true;
                ysel.appendChild(o);
            });
            var tabs = $('#vacTabs');
            tabs.innerHTML = '';
            var my = el('button', 'vac-tab', '👤 Мой график');
            my.dataset.tab = 'my';
            tabs.appendChild(my);
            var cp = el('button', 'vac-tab', '🏢 Все сотрудники');
            cp.dataset.tab = 'company';
            cp.title = 'Сводный график отпусков всей организации — доступен всем';
            tabs.appendChild(cp);
            if (d.roles.is_manager || d.roles.is_admin) {
                var mg = el('button', 'vac-tab', '✅ Согласование');
                mg.dataset.tab = 'manager';
                tabs.appendChild(mg);
            }
            if (d.roles.is_hr || d.roles.is_admin) {
                var hr = el('button', 'vac-tab', '🗂 Отдел кадров');
                hr.dataset.tab = 'hr';
                tabs.appendChild(hr);
            }
            if (d.roles.is_admin) {
                var ad = el('button', 'vac-tab', '⚙ Настройки');
                ad.dataset.tab = 'admin';
                tabs.appendChild(ad);
            }
            $all('.vac-tab').forEach(function (t) {
                t.addEventListener('click', function () { showTab(t.dataset.tab); });
            });
        });
    }

    /* ---------- динамическая разметка (не трогаем index.php) ---------- */
    (function () {
        var fb = $('#fBonus');
        if (fb) {
            var wrap = document.createElement('div');
            wrap.className = 'vac-check';
            wrap.style.marginTop = '6px';
            wrap.innerHTML = '<input type="checkbox" id="fUnpaid"><label for="fUnpaid">Отпуск без сохранения зарплаты</label>' +
                '<span>дни не вычитаются из лимита; согласуют руководитель и отдел кадров</span>';
            var bonusBlock = fb.closest('.vac-check') || fb.parentNode;
            bonusBlock.parentNode.insertBefore(wrap, bonusBlock.nextSibling);
        }
        var et = $('#aEmployees thead tr');
        if (et) {
            var th = document.createElement('th');
            th.textContent = 'Активен';
            et.appendChild(th);
        }
        var tt = $('#aTplType');
        if (tt) {
            var op = document.createElement('option');
            op.value = 'unpaid';
            op.textContent = 'Заявление на отпуск без сохранения зарплаты';
            tt.appendChild(op);
        }
        // v50: сводный график — легенда слева, календарь справа; карточка «Легенда» вливается в карточку графика
        var cal = $('#mgrCalendar');
        var legendBox = $('#mgrLegend');
        var info = $('#mgrDayInfo');
        if (cal && legendBox && info) {
            var calCard = cal.closest('.vac-card');
            var legendCard = legendBox.closest('.vac-card');
            if (calCard && legendCard) {
                var hint = calCard.querySelector('.vac-hint');
                if (hint) hint.textContent = 'легенда слева: выберите сотрудников — в календаре останутся только их дни';
                var layout = el('div', 'mgr-layout');
                var side = el('div', 'mgr-side');
                var main = el('div', 'mgr-main');
                var bar = el('div', 'mgr-filter-bar');
                var fi = el('span', 'mgr-filter-info');
                fi.id = 'mgrFilterInfo';
                var rst = el('button', 'vac-btn vac-btn-sm', 'Показать всех');
                rst.id = 'mgrFilterReset';
                rst.type = 'button';
                rst.style.display = 'none';
                rst.addEventListener('click', function () { MGR_FILTER = {}; mgrApplyFilter(); });
                bar.appendChild(fi);
                bar.appendChild(rst);
                side.appendChild(el('div', 'mgr-side-title', 'Легенда · фильтр сотрудников'));
                side.appendChild(bar);
                side.appendChild(legendBox);
                layout.appendChild(side);
                layout.appendChild(main);
                calCard.insertBefore(layout, cal);
                main.appendChild(cal);
                main.appendChild(info);
                legendCard.parentNode.removeChild(legendCard);
            }
        }
    })();

    loadState().then(function () {
        renderMy();
        showTab('my');
    }).catch(function () {
        document.body.insertAdjacentHTML('afterbegin', '<div class="vac-toast vac-toast-error">Не удалось загрузить модуль. Обратитесь к администратору.</div>');
    });
})();
