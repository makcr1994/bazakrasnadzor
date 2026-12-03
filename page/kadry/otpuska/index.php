<?php
/**
 * «График отпусков» — страница модуля.
 * Роли: сотрудник / начальник отдела (is_manager) / отдел кадров (is_hr) / администратор.
 */
require_once __DIR__ . '/../../../auth.php';
require_once __DIR__ . '/../../../config.php';
require_once __DIR__ . '/../../../includes/vacation_repository.php';

secure_session_start();
try {
    $vacRepo = new VacationRepository(db('test'));
    $vacEmployee = $vacRepo->ensureEmployee($currentUser);
} catch (Throwable $e) {
    http_response_code(500);
    exit('Модуль «График отпусков»: не настроена база данных. Выполните миграцию scripts/apply_migration_vacations_01.php.');
}
$vacCsrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>График отпусков | База знаний</title>
  <?php include __DIR__ . '/../../../head_end.php'; ?>
  <link rel="stylesheet" href="/css/vacation.css">
</head>
<body>
  <div class="noise"></div>
  <div class="glow-orb orb-1"></div>
  <div class="glow-orb orb-2"></div>

  <?php include __DIR__ . '/../../../header.php'; ?>

  <main>
    <div class="container">
      <div class="hero">
        <div class="hero-tag">🏖 график отпусков</div>
        <h1 class="hero-title" id="vacYearTitle">График отпусков</h1>
        <p class="hero-desc">
          Распределите дни отпуска и отправьте график на согласование руководителю.<br>
          Дни считаются календарными, праздничные в лимит не входят. Пересечения с коллегами система подсвечивает, но не блокирует.
        </p>
      </div>

      <div class="vac-wrap">

        <nav class="vac-tabs" id="vacTabs">
          <button type="button" class="vac-tab is-active" data-tab="my">👤 Мой график</button>
        </nav>

        <!-- ================= МОЙ ГРАФИК ================= -->
        <section id="view-my" class="vac-view is-active">
          <div class="vac-stats">
            <div class="vac-stat"><div class="vac-stat-value" id="stLimit">—</div><div class="vac-stat-label">Дней отпуска на год</div></div>
            <div class="vac-stat"><div class="vac-stat-value" id="stUsed">—</div><div class="vac-stat-label">Уже выбрано</div></div>
            <div class="vac-stat"><div class="vac-stat-value vac-accent" id="stLeft">—</div><div class="vac-stat-label">Осталось выбрать</div></div>
            <div class="vac-stat"><div class="vac-stat-value"><span class="vac-badge vac-b-draft" id="stStatus">—</span></div><div class="vac-stat-label">Статус заявки</div></div>
          </div>

          <div class="vac-return-note" id="vacReturnNote" style="display:none">
            <b>График возвращён на доработку.</b> <span id="vacReturnText"></span>
          </div>

          <div class="vac-my-grid">
          <div class="vac-card">
            <h3>Календарь <span class="vac-hint" id="vacWindowInfo"></span></h3>
            <div class="vac-split">
              <aside id="vacLegend"></aside>
              <div>
                <p class="vac-info" style="margin-top:0">Клик по дате — начало интервала, клик по второй дате — окончание. Ваши дни — акцентной рамкой, дни коллег — своим цветом, пересечения — жёлтый маркер.</p>
                <div id="vacCalendar"></div>
              </div>
            </div>
          </div>

          <div class="vac-side">
          <div class="vac-card">
            <h3 id="vacFormTitle">Выбор интервала</h3>
            <div class="vac-warning" id="vacWarning"></div>
            <div class="vac-form">
              <div class="vac-field"><label for="fStart">Начало</label><input type="text" id="fStart" readonly placeholder="—"></div>
              <div class="vac-field"><label for="fEnd">Окончание</label><input type="text" id="fEnd" readonly placeholder="—"></div>
              <div class="vac-field"><label>Дней в интервале</label><div id="fDays" style="font-weight:700;color:var(--text-body)">—</div></div>
              <div class="vac-field"><label>После добавления останется</label><div id="fLeft" style="font-weight:700;color:var(--accent-light)">—</div></div>
            </div>
            <div class="vac-field" style="margin-top:12px"><label for="fComment">Комментарий (необязательно)</label><textarea id="fComment" placeholder="Например: приёмка завершена до этой даты"></textarea></div>
            <div class="vac-check" style="margin-top:12px">
              <input type="checkbox" id="fBonus">
              <label for="fBonus">Прошу надбавку за этот период</label>
              <span id="fBonusHint">надбавка за период (только одна на год)</span>
            </div>
            <input type="hidden" id="fEditId" value="">
            <div class="vac-btn-row">
              <button type="button" class="vac-btn vac-btn-primary" id="vacAddBtn">Добавить интервал</button>
              <button type="button" class="vac-btn" id="vacCancelEdit" style="display:none">Отменить правку</button>
            </div>
            <p class="vac-info">Все расчёты дней выполняет сервер — здесь показан предварительный пересчёт.</p>
          </div>

          <div class="vac-card">
            <h3>Мои интервалы</h3>
            <div id="vacIntervals"></div>
          </div>

          <div class="vac-card">
            <h3>Отправка на согласование</h3>
            <p class="vac-info" style="margin-top:0">График получит руководитель отдела. При возврате вы получите комментарий на этой странице.</p>
            <div class="vac-btn-row">
              <button type="button" class="vac-btn vac-btn-primary" id="vacSubmitBtn">Отправить на согласование →</button>
            </div>
          </div>
          </div>
        </section>

        <!-- ================= СОГЛАСОВАНИЕ ================= -->
        <section id="view-manager" class="vac-view">
          <div class="vac-stats" id="mgrStats"></div>
          <div class="vac-card">
            <h3>Заявки сотрудников · <span id="mgrDep"></span></h3>
            <p class="vac-info" style="margin-top:0">Утвердите или верните график с обязательным комментарием. Отметка ✓ в столбце «Надбавка» — сотрудник просит надбавку за один из периодов.</p>
            <div class="vac-table-wrap">
              <table class="vac-table" id="mgrTable">
                <thead><tr><th>Сотрудник</th><th>Цвет</th><th class="vac-num">Лимит</th><th class="vac-num">Выбрано</th><th class="vac-num">Надбавка</th><th>Статус</th><th>Действия</th></tr></thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
          <div class="vac-card">
            <h3>Сводный график отдела <span class="vac-hint">все пересечения видны сразу</span></h3>
            <div id="mgrCalendar"></div>
            <div id="mgrDayInfo" class="vac-info" style="margin-top:10px"></div>
          </div>
          <div class="vac-card">
            <h3>Легенда <span class="vac-hint">цвет в календаре — сотрудник</span></h3>
            <div id="mgrLegend"></div>
          </div>
          <div class="vac-card">
            <h3>Группы пересечений <span class="vac-hint">коллеги одной группы видят даты друг друга</span></h3>
            <div style="display:flex;gap:10px;max-width:420px;margin-bottom:14px">
              <input type="text" id="grpName" class="" style="width:100%;background:var(--bg-input);border:1px solid var(--border-card);color:var(--text-body);border-radius:10px;padding:9px 12px;font:inherit" placeholder="Название новой группы">
              <button type="button" class="vac-btn" id="grpNew">＋ Новая группа</button>
            </div>
            <div id="mgrGroups"></div>
          </div>
        </section>

        <!-- ================= ОТДЕЛ КАДРОВ ================= -->
        <section id="view-hr" class="vac-view">
          <div class="vac-card">
            <div class="vac-card" id="hrTransferCard" style="display:none; margin-bottom:16px">
              <h3>Переносы на подтверждении <span class="vac-hint">согласованы руководителем; сотрудник должен принести подписанный документ о переносе</span></h3>
              <table class="vac-table" id="hrTransfers">
                <thead><tr><th class="vac-num">№</th><th>ФИО</th><th>Отдел</th><th>Периоды отпуска</th><th class="vac-num">Всего дней</th><th>Согласовал руководитель</th><th>Действия</th></tr></thead>
                <tbody></tbody>
              </table>
              <div class="vac-btn-row" style="margin-top:10px">
                <button type="button" class="vac-btn" id="hrTransferRefresh">Обновить</button>
              </div>
            </div>
                        <h3>Витрина утверждённых отпусков · <span id="hrYear"></span> <span class="vac-hint">обновляется после утверждения руководителями</span></h3>
            <div class="vac-table-wrap">
              <table class="vac-table" id="hrTable">
                <thead><tr><th class="vac-num">№</th><th>ФИО</th><th>Отдел</th><th>Периоды отпуска</th><th class="vac-num">Всего дней</th><th>Утвердил</th><th>Документ</th></tr></thead>
                <tbody></tbody>
              </table>
            </div>
            <div class="vac-btn-row">
              <button type="button" class="vac-btn" id="hrExport">Выгрузить в Excel (CSV)</button>
            </div>
            <p class="vac-info">Файл открывается в Excel; столбцы разделены точкой с запятой.</p>
          </div>
          <div class="vac-card">
            <h3>Индивидуальные лимиты <span class="vac-hint">изменения фиксируются в истории</span></h3>
            <div class="vac-table-wrap">
              <table class="vac-table" id="hrLimits">
                <thead><tr><th>Сотрудник</th><th>Отдел</th><th>Лимит</th><th>История</th></tr></thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
        </section>

        <!-- ================= НАСТРОЙКИ ================= -->
        <section id="view-admin" class="vac-view">
          <div class="vac-card">
            <h3>Планирование на год</h3>
            <div class="vac-form-grid">
              <div class="vac-field"><label>Год</label><input type="number" id="aYear"></div>
              <div class="vac-field"><label>Лимит дней по умолчанию</label><input type="number" id="aLimit"></div>
              <div class="vac-field"><label>Окно выбора открыто до</label><input type="date" id="aCollect"></div>
              <div class="vac-field"><label>Подпись и ознакомление до</label><input type="date" id="aSign"></div>
              <div class="vac-field"><label>Напоминание за N дней до отпуска</label><input type="number" id="aRemind"></div>
              <div class="vac-field"><label>Окно планирования</label>
                <div class="vac-check"><input type="checkbox" id="aOpen"><label for="aOpen">Открыто (новые графики подаются)</label></div>
              </div>
            </div>
            <div class="vac-btn-row">
              <button type="button" class="vac-btn vac-btn-primary" id="aSave">Сохранить настройки</button>
            </div>
          </div>
          <div class="vac-card">
            <h3>Справочник праздников <span class="vac-hint">переносы выходных добавляются вручную</span></h3>
            <ul id="aHolidays" style="list-style:none;padding:0;color:var(--text-light)"></ul>
            <div class="vac-form" style="max-width:520px">
              <div class="vac-field"><label>Дата</label><input type="date" id="aHolidayDate"></div>
              <div class="vac-field"><label>Название</label><input type="text" id="aHolidayTitle" placeholder="Перенесённый выходной"></div>
            </div>
            <div class="vac-btn-row">
              <button type="button" class="vac-btn" id="aHolidayAdd">Добавить праздничный день</button>
            </div>
          </div>
          <div class="vac-card">
            <h3>Список сотрудников</h3>
            <p class="vac-info" style="margin-top:0">Загрузка из Excel (.xlsx) или CSV: столбцы — ФИО, отдел, должность, логин, e-mail, лимит, руководитель (да/нет). Логин и e-mail сверяются с LDAP-кэшем; записи обновляются по логину.</p>
            <div class="vac-form" style="max-width:520px;align-items:center">
              <div class="vac-field"><label>Файл</label><input type="file" id="aUploadFile" accept=".xlsx,.csv"></div>
              <div class="vac-field" style="align-self:end"><button type="button" class="vac-btn" id="aUploadBtn">Загрузить</button></div>
              <div class="vac-field" style="align-self:end"><button type="button" class="vac-btn" id="aDirectoryBtn">Загрузить из справочника</button></div>
            </div>
            <p class="vac-hint">«Загрузить из справочника» берёт единый список из doc-ack (страница /admin_panel.php, база doc-akt): обновляет ФИО, e-mail и отдел существующих, добавляет новых. Должность, личный лимит и роли при этом не затрагиваются. Загрузка файлом остаётся как запасной вариант.</p>
            <div class="vac-table-wrap" style="margin-top:10px">
              <table class="vac-table" id="aEmployees">
                <thead><tr><th>ФИО</th><th>Логин</th><th>Отдел</th><th>Начальник</th><th>Кадровик (ОК)</th></tr></thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
          <div class="vac-card">
            <h3>Шаблоны документов <span class="vac-hint">уведомление для печати сотрудник скачивает у интервала в «Моём графике»</span></h3>
            <div class="vac-form" style="max-width:560px;align-items:end">
              <div class="vac-field">
                <label>Тип документа</label>
                <select id="aTplType">
                  <option value="notice">Уведомление о времени начала отпуска</option>
                  <option value="transfer">Уведомление о переносе отпуска</option>
                </select>
              </div>
              <div class="vac-field"><label>Файл (.docx)</label><input type="file" id="aTplFile" accept=".docx"></div>
              <div class="vac-field"><button type="button" class="vac-btn" id="aTplUpload">Загрузить шаблон</button></div>
            </div>
            <div class="vac-table-wrap" style="margin-top:10px">
              <table class="vac-table" id="aTemplates">
                <thead><tr><th>Тип</th><th>Файл</th><th>Загружен</th><th>Действия</th></tr></thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
          <div class="vac-card">
            <h3>Журнал уведомлений</h3>
            <div class="vac-table-wrap">
              <table class="vac-table">
                <thead><tr><th>Дата</th><th>Кому</th><th>Тип</th><th>Тема</th><th>Статус</th></tr></thead>
                <tbody id="aNotifications"></tbody>
              </table>
            </div>
          </div>
        </section>
      </div>
    </div>
  </main>

  <div class="vac-modal-overlay" id="vacReturnModal">
    <div class="vac-modal">
      <h3>Вернуть график на доработку</h3>
      <p class="vac-info" style="margin-top:0">Сотрудник: <b id="retName"></b></p>
      <textarea id="retComment" placeholder="Комментарий сотруднику (обязательно)"></textarea>
      <input type="hidden" id="retEmployee">
      <div class="vac-modal-actions">
        <button type="button" class="vac-btn" id="retCancel">Отмена</button>
        <button type="button" class="vac-btn vac-btn-danger" id="retSubmit">Вернуть</button>
      </div>
    </div>
  </div>

  <div class="vac-modal-overlay" id="vacInfoModal">
    <div class="vac-modal">
      <h3 id="modalInfoTitle"></h3>
      <p id="modalInfoText" style="color:var(--text-light);white-space:pre-wrap"></p>
      <div class="vac-modal-actions">
        <button type="button" class="vac-btn" id="infoClose">Закрыть</button>
      </div>
    </div>
  </div>

  <script>window.VAC_CSRF = <?php echo json_encode($vacCsrf); ?>;</script>
  <script src="/js/vacation.js?v=<?= @filemtime($_SERVER["DOCUMENT_ROOT"]."/js/vacation.js") ?: date("YmdHis") ?>"></script>
</body>
</html>
