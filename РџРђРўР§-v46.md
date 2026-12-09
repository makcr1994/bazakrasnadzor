# ПАТЧ v46 — раздел «Выдача оборудования» (ядро)

Дата: 08.12.2026. Зависимости: v40 (справочник doc-akt), v42 (настройки/SMTP-механизм писем), v43 (админ-меню), v45.3 (smoke). База: отдельная база MySQL `equipment` (шаг 0, до деплоя). config.php правится руками — в патч не входит.

## Состав архива baza-patch-v46-equipment.zip

- migrations/equipment_01.sql — CREATE DATABASE equipment + таблицы equipment_items, equipment_issues, equipment_edit_log, equipment_notify_log
- lib/equipment.php — права, статусы, справочник (doc-akt), письма (PHPMailer), даты (Asia/Krasnoyarsk)
- page/equipment/index.php — раздел: вкладки «Мой кабинет» / «Выдача» (админ) / «Склад и справочник» (админ)
- page/equipment/api.php — действия: state, journal, catalog, units, issue, confirm, reject, return, remind, item_create/item_edit/item_delete
- page/equipment/export.php — экспорт CSV журнала и справочника (BOM + «;»)
- css/equipment.css, js/equipment.js — оформление и логика (ES5)
- header.php — изменён: +1 строка в меню «Админ-панель»
- index.php — изменён: +1 карточка на главной (видна всем)
- scripts/smoke_test.sh — v3, копировать в /var/www/html/scripts/ ВРУЧНУЮ (scripts/ исключён из деплоя)
- docs/equipment_db_setup.md, docs/equipment_issue_tz.md, ПАТЧ-v46.md

## Шаг 0. База equipment (до деплоя)

Подробно — docs/equipment_db_setup.md. Кратко:

    sudo mysql

    CREATE DATABASE IF NOT EXISTS equipment CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
    CREATE USER IF NOT EXISTS 'portal_equipment'@'localhost' IDENTIFIED BY 'СВОЙ_ПАРОЛЬ';
    GRANT SELECT, INSERT, UPDATE, DELETE ON equipment.* TO 'portal_equipment'@'localhost';
    FLUSH PRIVILEGES;
    EXIT;

Затем в config.php добавить ключ 'equipment' в массив $configs по образцу config.example.php (def_host/def_name/def_user/def_pass).

## Шаг 1. Распаковка патча

    cd /opt/baza1-src
    unzip -o /путь/к/baza-patch-v46-equipment.zip -d .

## Шаг 2. Проверка git diff — только ожидаемые изменения!

    git diff --stat
    git diff header.php | grep '^[+-]'
    git diff index.php   | grep '^[+-]'

Ожидается: header.php — только строка меню; index.php — только одна карточка «Выдача оборудования» (9 строк) перед концом сетки карточек. Если что-то ещё — СТОП.

## Шаг 3. Коммит и деплой

    git add -A
    git commit -m "v46: раздел «Выдача оборудования» (ядро)"
    git push
    sudo bash scripts/deploy.sh

## Шаг 4. Миграция

    sudo mysql < /opt/baza1-src/migrations/equipment_01.sql

## Шаг 5. smoke_test (копия вручную)

    cp /opt/baza1-src/scripts/smoke_test.sh /var/www/html/scripts/smoke_test.sh
    sudo bash /var/www/html/scripts/smoke_test.sh

Ожидаем PASS: страницы (вкл. /page/equipment/), базы (вкл. equipment), 4 таблицы, файлы v46, карточка на главной, пункт меню.

## Шаг 6. Проверка в браузере

1. Главная — карточка «Выдача оборудования» видна всем.
2. «Мой кабинет» — пустой список своих заявок + «Запросить».
3. Под админом: вкладки «Выдача» и «Склад и справочник».
4. Выдать тестовую единицу → письмо со ссылкой → Подтвердить/Отклонить.
5. Возврат, напоминание, экспорт CSV.

## Откат

    cd /opt/baza1-src
    git revert --no-edit HEAD
    sudo bash scripts/deploy.sh

База (при полной зачистке): DROP DATABASE equipment; DROP USER portal_equipment@localhost;

## Примечания

- Справочник сотрудников — doc-akt (lib/employees.php, db('test')); sotrudniki не используется.
- Доступ: карточка на главной и «Мой кабинет» — всем; «Выдача» и «Склад» — только админам.
- equip_remind_days и cron-напоминания — в патче v47.
