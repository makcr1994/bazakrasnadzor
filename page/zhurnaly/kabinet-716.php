<?php
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../config.php';
$csrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Календарь 716 кабинета | База знаний</title>
    <?php include __DIR__ . '/../../head_end.php'; ?>
    <!-- FullCalendar CSS -->
    <link href='https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.css' rel='stylesheet' />
    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <!-- FullCalendar JS -->
    <script src='https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.js'></script>
    <style>
        #calendar {
            max-width: 900px;
            margin: 0 auto;
            background: rgba(255,255,255,0.02);
            border-radius: 16px;
            padding: 16px;
        }

        .fc-event {
            padding: 5px !important;
            font-size: 12px;
        }
        .modal {
            display: none;
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: white;
            color: #333;
            padding: 20px;
            border-radius: 8px;
            z-index: 1000;
            box-shadow: 0 0 10px rgba(0,0,0,0.3);
        }
        .overlay {
            display: none;
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 999;
        }

        .calendar-page-header {
            text-align: center;
            margin: 24px 0 16px;
        }
        .calendar-page-header h2 { margin: 0; }
        .calendar-page-header p { margin: 6px 0 0; opacity: .75; font-size: .95rem; }
        .calendar-back { text-align: center; margin-top: 18px; }
    </style>
</head>
<body>
    <div class="noise"></div>
    <div class="glow-orb orb-1"></div>
    <div class="glow-orb orb-2"></div>

    <?php include __DIR__ . '/../../header.php'; ?>

    <main>
        <div class="container">
            <div class="calendar-page-header">
                <h2><i class="fas fa-calendar-alt"></i> Записи в 716 кабинет</h2>
                <p>Бронирует сотрудник: <strong><?= htmlspecialchars($currentUser['full_name'] ?? '', ENT_QUOTES, 'UTF-8') ?></strong>.
                   Имя автора подставляется автоматически, пересекающиеся брони блокируются.</p>
            </div>

            <div id="calendar"></div>

            <div class="calendar-back">
                <a href="/" class="action-btn secondary"><i class="fas fa-arrow-left"></i> На главную</a>
            </div>
        </div>
    </main>

    <?php include __DIR__ . '/../../footer.php'; ?>

    <!-- Modal -->
    <div class="overlay" id="eventModalOverlay"></div>
    <div class="modal" id="eventModal">
        <h3>Новая запись</h3>
        <form id="eventForm">
            <input type="hidden" id="eventDate" name="date" />
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
            <label>Дата:</label>
            <input type="date" id="eventDateInput" name="date" required><br><br>
            <label>Время начала:</label>
            <input type="time" name="start_time" required><br><br>
            <label>Время окончания:</label>
            <input type="time" name="end_time" required><br><br>
            <label>Тема:</label>
            <input type="text" name="title" placeholder="Тема записи" required><br><br>
            <button type="submit">Забронировать</button>
            <button type="button" onclick="closeModal()">Отмена</button>
        </form>
    </div>

    <script>
        function pad2(n) {
            return String(n).padStart(2, '0');
        }

        // Формируем ISO-строку с явным смещением красноярского времени (+07:00).
        // Никакого Date.UTC: введённое локальное время уходит на сервер как есть,
        // с честным указанием зоны.
        function toISO(y, m, d, h, mi) {
            return `${y}-${pad2(m)}-${pad2(d)}T${pad2(h)}:${pad2(mi)}:00+07:00`;
        }

        document.addEventListener('DOMContentLoaded', function () {
            var calendarEl = document.getElementById('calendar');
            if (!calendarEl) {
                console.error("Элемент #calendar не найден!");
                return;
            }

            var calendar = new FullCalendar.Calendar(calendarEl, {
                initialView: 'dayGridMonth',
                locale: 'ru',
                selectable: true,
                selectMirror: true,
                dayMaxEvents: true,
                timeZone: 'Asia/Krasnoyarsk',
                events: '/add_event.php?get_events=1',

                eventDidMount: function (info) {
                    const event = info.event;
                    // ВАЖНО: при именованном timeZone FullCalendar кладёт «настенное» время
                    // календаря в UTC-поля объекта Date. Читать нужно getUTC*(), иначе
                    // браузер добавит свою зону поверх и время уедет на +7 часов.
                    const fmt = (dt) => dt
                        ? `${pad2(dt.getUTCDate())}.${pad2(dt.getUTCMonth() + 1)}.${dt.getUTCFullYear()} ${pad2(dt.getUTCHours())}:${pad2(dt.getUTCMinutes())}`
                        : 'Не указано';

                    let htmlContent = `<strong>${event.title}</strong><br>`;
                    htmlContent += `<small>Начало: ${fmt(event.start)}</small><br>`;
                    htmlContent += `<small>Окончание: ${fmt(event.end)}</small><br>`;
                    htmlContent += `<small>Автор: ${event.extendedProps?.author || 'Не указан'}</small>`;

                    $(info.el).html(`
                        <div style="white-space: normal;">
                            ${htmlContent}
                        </div>
                    `);
                },
                select: function (info) {
                    $('#eventDate').val(info.startStr.split('T')[0]);
                    $('#eventDateInput').val(info.startStr.split('T')[0]);
                    $('#eventModal').show();
                    $('#eventModalOverlay').show();
                }
            });
            calendar.render();

            $('#eventForm').on('submit', function (e) {
                e.preventDefault();

                const formData = new FormData(this);
                const date = formData.get('date');
                const startTime = formData.get('start_time');
                const endTime = formData.get('end_time');

                const [year, month, day] = date.split('-').map(Number);
                const [startHour, startMinute] = startTime.split(':').map(Number);
                const [endHour, endMinute] = endTime.split(':').map(Number);

                const startFullDate = toISO(year, month, day, startHour, startMinute);
                const endFullDate = toISO(year, month, day, endHour, endMinute);

                formData.append('start', startFullDate);
                formData.append('end', endFullDate);

                $.ajax({
                    url: '/add_event.php',
                    method: 'POST',
                    data: Object.fromEntries(formData),
                    success: function (response) {
                        if (response && response.error) {
                            alert(response.error);
                            return;
                        }
                        calendar.refetchEvents();
                        closeModal();
                    },
                    error: function (xhr) {
                        let message = 'Произошла ошибка при добавлении события';
                        try {
                            const data = JSON.parse(xhr.responseText);
                            if (data && data.error) message = data.error;
                        } catch (err) {}
                        alert(message);
                    }
                });
            });

            window.closeModal = function () {
                $('#eventModal').hide();
                $('#eventModalOverlay').hide();
                $('#eventForm')[0].reset();
            };
        });
    </script>

</body>
</html>
