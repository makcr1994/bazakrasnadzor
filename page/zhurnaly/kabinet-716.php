<?php
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../config.php';
$csrf = csrf_token();
$meName = (string)($currentUser['full_name'] ?? '');
$meLogin = (string)($currentUser['login'] ?? '');
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Календарь 716 кабинета | База знаний</title>
    <?php include __DIR__ . '/../../head_end.php'; ?>
    <script src="/files/vendor/fullcalendar/index.global.min.js" defer></script>
    <script src="/files/vendor/fullcalendar/locales-all.global.min.js" defer></script>
    <style>
        .cal-hero { text-align: center; margin: 24px 0 16px; }
        .cal-hero h2 { margin: 0; }
        .cal-hero p { margin: 6px auto 0; opacity: .75; font-size: .95rem; max-width: 640px; }

        .cal-panel {
            max-width: 960px;
            margin: 0 auto 18px;
            background: rgba(255,255,255,.04);
            border: 1px solid rgba(255,255,255,.10);
            border-radius: 16px;
            padding: 16px 18px;
        }
        .cal-panel h3 { margin: 0 0 10px; font-size: 1.05rem; }

        .cal-booking {
            display: flex; align-items: center; gap: 12px; flex-wrap: wrap;
            padding: 10px 12px; border-radius: 12px;
            background: rgba(255,255,255,.05);
            margin-bottom: 8px;
        }
        .cal-booking .cal-booking-when { font-weight: 700; white-space: nowrap; }
        .cal-booking .cal-booking-title { flex: 1 1 auto; opacity: .9; }
        .cal-booking .cal-cancel {
            border: none; border-radius: 10px; cursor: pointer;
            padding: 6px 12px; font-size: .85rem; font-weight: 600;
            background: rgba(220,60,60,.18); color: #ff8f8f;
        }
        .cal-booking .cal-cancel:hover { background: rgba(220,60,60,.32); }
        .cal-booking .cal-cancel:disabled { opacity: .45; cursor: wait; }
        .cal-empty-note { opacity: .6; font-size: .9rem; }

        .cal-card { padding: 18px; background: rgba(255,255,255,.94); color: #1f2937; }
        .cal-card .fc { font-family: inherit; }

        #calendar .fc .fc-button {
            background: #2563eb; border: none; border-radius: 10px;
            padding: 6px 14px; font-weight: 600; box-shadow: none;
        }
        #calendar .fc .fc-button:hover, #calendar .fc .fc-button:focus { background: #1d4ed8; }
        #calendar .fc .fc-button:disabled { background: #93c5fd; }
        #calendar .fc .fc-toolbar-title { font-size: 1.15rem; font-weight: 700; color: #111827; }
        #calendar .fc .fc-day-today { background: rgba(37,99,235,.09) !important; }
        #calendar .fc .fc-daygrid-day-number, #calendar .fc .fc-col-header-cell-cushion { color: #374151; }
        #calendar .fc .fc-scrollgrid { border-radius: 12px; overflow: hidden; }
        #calendar .fc .fc-event {
            border: none; border-radius: 8px; padding: 3px 8px;
            background: #eef2ff; color: #1e3a8a; font-size: 12px; cursor: pointer;
        }
        #calendar .fc .fc-event.mine {
            background: #dbeafe; color: #1e40af;
            box-shadow: inset 0 0 0 2px #2563eb;
        }
        .cal-ev { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .cal-ev-time { font-weight: 700; margin-right: 6px; }

        .cal-footer { text-align: center; margin: 8px 0 28px; }

        .cal-overlay {
            display: none; position: fixed; inset: 0;
            background: rgba(8,14,30,.55); backdrop-filter: blur(2px);
            z-index: 999;
        }
        .cal-modal {
            display: none; position: fixed; top: 50%; left: 50%;
            transform: translate(-50%, -50%);
            width: min(440px, calc(100vw - 32px));
            background: #fff; color: #1f2937;
            border-radius: 16px; padding: 22px;
            box-shadow: 0 24px 60px rgba(0,0,0,.35);
            z-index: 1000;
        }
        .cal-modal h3 { margin: 0 0 14px; }
        .cal-field { margin-bottom: 12px; }
        .cal-field label { display: block; font-size: .85rem; font-weight: 600; margin-bottom: 4px; color: #374151; }
        .cal-field input {
            width: 100%; box-sizing: border-box; padding: 8px 10px;
            border: 1px solid #cbd5e1; border-radius: 10px; font: inherit;
        }
        .cal-field input:focus { outline: 2px solid #2563eb; border-color: #2563eb; }
        .cal-field.half-pair { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        .cal-error {
            background: rgba(220,60,60,.12); color: #b91c1c;
            border-radius: 10px; padding: 8px 12px; font-size: .9rem; margin-bottom: 10px;
        }
        .cal-actions { display: flex; gap: 10px; margin-top: 6px; }
        .cal-actions .action-btn { flex: 1; }
    </style>
</head>
<body>
    <div class="noise"></div>
    <div class="glow-orb orb-1"></div>
    <div class="glow-orb orb-2"></div>

    <?php include __DIR__ . '/../../header.php'; ?>

    <main>
        <div class="container">
            <div class="cal-hero">
                <h2><i class="fas fa-calendar-alt"></i> Записи в 716 кабинет</h2>
                <p>Выберите день в календаре и задайте интервал. Бронирует
                   <strong><?= htmlspecialchars($meName, ENT_QUOTES, 'UTF-8') ?></strong> — имя подставляется автоматически.
                   Пересекающиеся брони блокируются, свои записи можно отменить.</p>
            </div>

            <section class="cal-panel" id="myBookingsPanel" hidden>
                <h3><i class="fas fa-user-clock"></i> Мои записи</h3>
                <div id="myBookings"></div>
            </section>

            <section class="cal-panel cal-card">
                <div id="calendar"></div>
            </section>

            <div class="cal-footer">
                <a href="/" class="action-btn secondary"><i class="fas fa-arrow-left"></i> На главную</a>
            </div>
        </div>
    </main>

    <?php include __DIR__ . '/../../footer.php'; ?>

    <div class="cal-overlay" id="calOverlay"></div>
    <div class="cal-modal" id="calModal" role="dialog" aria-modal="true" aria-labelledby="calModalTitle">
        <h3 id="calModalTitle">Новая запись в 716 кабинет</h3>
        <form id="bookingForm">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="date" id="fDate">
            <div class="cal-field"><label>Дата</label><input type="date" id="fDateView" readonly></div>
            <div class="cal-field half-pair">
                <div><label>Время начала</label><input type="time" name="start_time" id="fStart" step="300" required></div>
                <div><label>Время окончания</label><input type="time" name="end_time" id="fEnd" step="300" required></div>
            </div>
            <div class="cal-field"><label>Тема</label>
                <input type="text" name="title" maxlength="200" placeholder="Например: приём, совещание, работа с документами" required>
            </div>
            <div class="cal-error" id="calError" hidden></div>
            <div class="cal-actions">
                <button type="submit" class="action-btn primary"><i class="fas fa-check"></i> Забронировать</button>
                <button type="button" class="action-btn secondary" id="calCancel">Отмена</button>
            </div>
        </form>
    </div>

    <script>
        const MY_LOGIN = <?= json_encode($meLogin, JSON_UNESCAPED_UNICODE) ?>;
        const MY_NAME  = <?= json_encode($meName, JSON_UNESCAPED_UNICODE) ?>;

        function pad2(n) { return String(n).padStart(2, '0'); }

        // ISO-строка с явным смещением красноярского времени (+07:00).
        // Введённое локальное время уходит на сервер как есть, с честной зоной.
        function toISO(y, m, d, h, mi) {
            return `${y}-${pad2(m)}-${pad2(d)}T${pad2(h)}:${pad2(mi)}:00+07:00`;
        }

        // «Настенное» время в Красноярске: при именованном timeZone FullCalendar
        // кладёт его в UTC-поля объекта Date — читать нужно getUTC*().
        function wallTime(dt) {
            if (!dt) return '--:--';
            return `${pad2(dt.getUTCHours())}:${pad2(dt.getUTCMinutes())}`;
        }
        function wallDate(dt) {
            if (!dt) return '';
            return `${pad2(dt.getUTCDate())}.${pad2(dt.getUTCMonth() + 1)}.${dt.getUTCFullYear()}`;
        }

        function isMine(obj) {
            // FullCalendar оборачивает данные события в extendedProps,
            // сырые записи с API — нет: читаем оба варианта.
            const p = obj.extendedProps || obj;
            return p.mine === true
                || (p.login && p.login === MY_LOGIN)
                || (!p.login && p.author === MY_NAME);
        }

        function showError(msg) {
            const box = document.getElementById('calError');
            box.textContent = msg;
            box.hidden = false;
        }

        async function cancelBooking(id, title) {
            if (!confirm('Отменить запись «' + (title || '') + '»?')) return;
            const token = document.querySelector('#bookingForm input[name="csrf_token"]').value;
            const res = await fetch('/add_event.php?id=' + encodeURIComponent(id), {
                method: 'DELETE',
                headers: { 'X-CSRF-Token': token }
            });
            const data = await res.json().catch(() => null);
            if (!res.ok || (data && data.error)) {
                alert((data && data.error) || 'Не удалось отменить запись');
                return;
            }
            calendar.refetchEvents();
        }

        // ISO-строки из API («…T09:00:00+07:00») парсим напрямую, из подстрок:
        // так «настенное» время не зависит ни от зоны браузера, ни от Date-объектов.
        function parseIso(s) {
            const m = /^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})/.exec(s || '');
            return m ? { y: +m[1], mo: +m[2], d: +m[3], h: +m[4], mi: +m[5] } : null;
        }
        function wallTimeIso(s) {
            const p = parseIso(s);
            return p ? pad2(p.h) + ':' + pad2(p.mi) : '--:--';
        }
        function wallDateIso(s) {
            const p = parseIso(s);
            return p ? pad2(p.d) + '.' + pad2(p.mo) + '.' + p.y : '';
        }

        function renderMyBookings(events) {
            const panel = document.getElementById('myBookingsPanel');
            const box = document.getElementById('myBookings');
            const now = Date.now();
            const mine = events
                .filter(e => isMine(e) && e.end && new Date(e.end).getTime() > now)
                .sort((a, b) => new Date(a.start) - new Date(b.start));
            if (!mine.length) { panel.hidden = true; box.innerHTML = ''; return; }
            panel.hidden = false;
            box.innerHTML = '';
            mine.forEach(e => {
                const row = document.createElement('div');
                row.className = 'cal-booking';
                const when = wallDateIso(e.start) + ' ' + wallTimeIso(e.start) + '–' + wallTimeIso(e.end);
                row.innerHTML = '<span class="cal-booking-when">' + when + '</span>' +
                                '<span class="cal-booking-title"></span>' +
                                '<button type="button" class="cal-cancel">Отменить</button>';
                row.querySelector('.cal-booking-title').textContent = e.title || 'Без темы';
                row.querySelector('.cal-cancel').addEventListener('click', function () {
                    this.disabled = true;
                    cancelBooking(e.id, e.title).finally(() => { this.disabled = false; });
                });
                box.appendChild(row);
            });
        }

        document.addEventListener('DOMContentLoaded', function () {
            const calEl = document.getElementById('calendar');
            if (!calEl) { console.error('Элемент #calendar не найден!'); return; }

            window.calendar = new FullCalendar.Calendar(calEl, {
                initialView: 'dayGridMonth',
                locale: 'ru',
                timeZone: 'Asia/Krasnoyarsk',
                firstDay: 1,
                dayMaxEvents: true,
                selectable: true,
                selectMirror: true,
                headerToolbar: { left: 'prev,next today', center: 'title', right: '' },
                events: function (info, cb) {
                    fetch('/add_event.php?get_events=1', { credentials: 'same-origin' })
                        .then(r => r.json())
                        .then(data => {
                            cb(Array.isArray(data) ? data : []);
                            renderMyBookings(Array.isArray(data) ? data : []);
                        })
                        .catch(() => cb([]));
                },
                eventContent: function (arg) {
                    const t = wallTime(arg.event.start) + (arg.event.end ? '–' + wallTime(arg.event.end) : '');
                    const wrap = document.createElement('div');
                    wrap.className = 'cal-ev';
                    if (isMine(arg.event)) wrap.classList.add('mine');
                    wrap.title = (arg.event.title || '') + ' — ' + (arg.event.extendedProps?.author || '');
                    wrap.textContent = t + ' ' + (arg.event.title || '');
                    return { domNodes: [wrap] };
                },
                eventClick: function (info) {
                    if (isMine(info.event)) {
                        cancelBooking(info.event.id, info.event.title);
                    } else {
                        const p = info.event.extendedProps || {};
                        alert('Запись: ' + (info.event.title || '') + '\nАвтор: ' + (p.author || 'не указан'));
                    }
                },
                select: function (info) {
                    const startStr = info.startStr.split('T')[0];
                    const today = new Date();
                    const todayStr = `${today.getFullYear()}-${pad2(today.getMonth() + 1)}-${pad2(today.getDate())}`;
                    if (startStr < todayStr) {
                        alert('Прошедшие даты недоступны для записи.');
                        return;
                    }
                    openModal(startStr);
                }
            });
            window.calendar.render();

            const modal = document.getElementById('calModal');
            const overlay = document.getElementById('calOverlay');
            window.openModal = function (dateStr) {
                document.getElementById('fDate').value = dateStr;
                document.getElementById('fDateView').value = dateStr;
                document.getElementById('fStart').value = '09:00';
                document.getElementById('fEnd').value = '10:00';
                document.getElementById('calError').hidden = true;
                document.getElementById('bookingForm').reset();
                document.getElementById('fDate').value = dateStr;
                document.getElementById('fDateView').value = dateStr;
                document.getElementById('fStart').value = '09:00';
                document.getElementById('fEnd').value = '10:00';
                modal.style.display = 'block';
                overlay.style.display = 'block';
                document.getElementById('fStart').focus();
            };
            window.closeModal = function () {
                modal.style.display = 'none';
                overlay.style.display = 'none';
            };
            document.getElementById('calCancel').addEventListener('click', closeModal);
            overlay.addEventListener('click', closeModal);

            document.getElementById('bookingForm').addEventListener('submit', function (e) {
                e.preventDefault();
                const fd = new FormData(this);
                const date = String(fd.get('date') || '');
                const startTime = String(fd.get('start_time') || '');
                const endTime = String(fd.get('end_time') || '');
                const title = String(fd.get('title') || '').trim();

                const [year, month, day] = date.split('-').map(Number);
                const [sh, sm] = startTime.split(':').map(Number);
                const [eh, em] = endTime.split(':').map(Number);
                if (!year || isNaN(sh) || isNaN(eh)) { showError('Заполните дату и время'); return; }

                const startMin = sh * 60 + sm;
                const endMin = eh * 60 + em;
                const dur = endMin - startMin;
                if (dur < 15) { showError('Минимальная длительность — 15 минут'); return; }
                if (dur > 240) { showError('Максимальная длительность — 4 часа'); return; }

                const startISO = toISO(year, month, day, sh, sm);
                const endISO = toISO(year, month, day, eh, em);
                const startTs = new Date(startISO).getTime();
                if (startTs < Date.now() - 2 * 60 * 1000) {
                    showError('Нельзя записать в прошлое');
                    return;
                }

                const btn = this.querySelector('button[type=submit]');
                btn.disabled = true;
                fetch('/add_event.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        csrf_token: fd.get('csrf_token'),
                        title: title,
                        start: startISO,
                        end: endISO
                    })
                }).then(r => r.json().catch(() => null)).then(data => {
                    btn.disabled = false;
                    if (!data) { showError('Ошибка сети. Попробуйте ещё раз.'); return; }
                    if (data.error) { showError(data.error); return; }
                    closeModal();
                    calendar.refetchEvents();
                }).catch(() => {
                    btn.disabled = false;
                    showError('Ошибка сети. Попробуйте ещё раз.');
                });
            });
        });
    </script>
</body>
</html>
