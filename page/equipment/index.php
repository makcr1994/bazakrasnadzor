<?php
/**
 * Раздел «Выдача оборудования» — патч v46.
 * Три вкладки: «Мой кабинет» (все), «Выдача» и «Склад и справочник» (только админы).
 * Данные загружает js/equipment.js через api.php. Оформление — палитра сайта.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../lib/equipment.php';

secure_session_start();

$isAdmin = equipment_admin();
$tab = isset($_GET['tab']) ? (string)$_GET['tab'] : '';
if (!in_array($tab, ['kabinet', 'issue', 'stock'], true)) {
    $tab = $isAdmin ? 'issue' : 'kabinet';
}

$csrf = csrf_token();

/* Страница отдаёт HTML с пустыми контейнерами; данные тянет JS через api.php. */
?>
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Выдача оборудования — База знаний</title>
<?php require __DIR__ . '/../../head_end.php'; ?>
<link rel="stylesheet" href="/css/equipment.css?v=48">
</head>
<body class="page-equipment">

<?php require __DIR__ . '/../../header.php'; ?>

<main class="container">
  <h1><i class="fas fa-box-open"></i> Выдача оборудования</h1>

  <?php if (!$isAdmin && $tab !== 'kabinet'): ?>
    <p class="eq-note">Раздел доступен только администраторам. <a href="?tab=kabinet">Мой кабинет</a></p>
  <?php endif; ?>

  <div class="eq-tabs">
    <button type="button" class="eq-tab is-active" data-tab="kabinet">
      Мой кабинет <span class="eq-tab-badge" id="eq-badge-kabinet" hidden>0</span>
    </button>
    <?php if ($isAdmin): ?>
    <button type="button" class="eq-tab" data-tab="issue">
      Выдача <span class="eq-tab-badge" id="eq-badge-issue" hidden>0</span>
    </button>
    <button type="button" class="eq-tab" data-tab="stock">Склад и справочник</button>
    <?php endif; ?>
  </div>

  <!-- ---------- Мой кабинет ---------- -->
  <section class="eq-view is-active" id="eq-view-kabinet">
    <div id="eq-banner"></div>
    <div class="eq-card" id="eq-card-pending">
      <h3>Ожидает моего подтверждения</h3>
      <div id="eq-pending-list"></div>
    </div>
    <div class="eq-card">
      <h3>Моё оборудование</h3>
      <div id="eq-confirmed-list"></div>
    </div>
    <div class="eq-card">
      <h3>История (возвраты и отклонённые)</h3>
      <div id="eq-history-list"></div>
    </div>
  </section>

  <?php if ($isAdmin): ?>
  <!-- ---------- Выдача ---------- -->
  <section class="eq-view" id="eq-view-issue">
    <div class="eq-card">
      <h3>Выдать оборудование</h3>
      <p class="eq-hint">
        Инвентарный № можно не выбирать — тогда оборудование будет учтено в складе без номера.
        Если № выбран, выдаётся конкретная свободная единица справочника.
      </p>
      <form id="eq-issue-form" autocomplete="off">
        <div class="eq-form-grid">
          <label>Тип оборудования *
            <select id="eq-i-category" required></select>
          </label>
          <label>Модель
            <input type="text" id="eq-i-model" list="eq-i-model-list" placeholder="не обязательно" maxlength="255">
            <datalist id="eq-i-model-list"></datalist>
          </label>
          <label>Инвентарный №
            <select id="eq-i-unit">
              <option value="">— без номера —</option>
            </select>
          </label>
          <label>Сотрудник *
            <select id="eq-i-employee" required></select>
          </label>
          <label>Дата выдачи
            <input type="date" id="eq-i-date">
          </label>
        </div>
        <div class="eq-form-actions">
          <button type="submit" class="eq-btn eq-btn-primary"><i class="fas fa-hand-holding"></i> Выдать</button>
          <span class="eq-hint" id="eq-issue-hint"></span>
        </div>
      </form>
    </div>

    <div class="eq-card">
      <h3>Журнал выдач
        <span class="eq-hint">последние 10, далее «показать ещё»</span>
      </h3>
      <div class="eq-toolbar">
        <select id="eq-j-status">
          <option value="">Все статусы</option>
          <option value="pending">Ожидает подтверждения</option>
          <option value="confirmed">Подтверждено</option>
          <option value="rejected">Отклонено</option>
          <option value="returned">Возвращено</option>
        </select>
        <a class="eq-btn" id="eq-j-export" href="/page/equipment/export.php?type=journal">Экспорт CSV</a>
      </div>
      <div class="eq-table-wrap">
        <table class="eq-table" id="eq-journal-table">
          <thead>
            <tr><th>№</th><th>Тип</th><th>Модель</th><th>Инв. №</th><th>Сотрудник</th>
                <th>Дата выдачи</th><th>Кем выдано</th><th>Статус</th><th>Действия</th></tr>
          </thead>
          <tbody></tbody>
        </table>
        <div class="eq-empty" id="eq-journal-empty" hidden>Выдач пока нет.</div>
      </div>
      <div class="eq-more"><button type="button" class="eq-btn" id="eq-j-more" hidden>Показать ещё 10</button></div>
    </div>
  </section>

  <!-- ---------- Склад и справочник ---------- -->
  <section class="eq-view" id="eq-view-stock">
    <div class="eq-card">
      <h3>Склад по категориям</h3>
      <div id="eq-categories" class="eq-cat-grid"></div>
    </div>

    <div class="eq-card">
      <h3>Справочник оборудования</h3>
      <div class="eq-toolbar">
        <span class="eq-cat-filter-hint" id="eq-cat-filter-hint" hidden></span>
        <input type="search" id="eq-s-q" placeholder="Поиск: тип, модель, №…" class="eq-search">
        <select id="eq-s-status">
          <option value="">Все</option>
          <option value="in_stock">На складе</option>
          <option value="issued">Выдано</option>
          <option value="pending">Выдано (ожидает)</option>
        </select>
        <a class="eq-btn" id="eq-s-export" href="/page/equipment/export.php?type=catalog">Экспорт CSV</a>
        <button type="button" class="eq-btn eq-btn-primary" id="eq-s-add"><i class="fas fa-plus"></i> Добавить оборудование</button>
      </div>
      <div class="eq-table-wrap">
        <table class="eq-table" id="eq-catalog-table">
          <thead>
            <tr><th>Тип</th><th>Модель</th><th>Инв. №</th><th>Статус</th><th>У кого</th>
                <th>Добавлена</th><th>Действия</th></tr>
          </thead>
          <tbody></tbody>
        </table>
        <div class="eq-empty" id="eq-catalog-empty" hidden>Единиц нет.</div>
      </div>
      <div class="eq-more"><button type="button" class="eq-btn" id="eq-s-more" hidden>Показать ещё 10</button></div>
    </div>
  </section>
  <?php endif; ?>
</main>

<?php require __DIR__ . '/../../footer.php'; ?>

<script>window.EQUIP_CSRF = <?= json_encode($csrf) ?>;</script>
<script src="/js/equipment.js?v=48"></script>
</body>
</html>
