# Структура сайта «База знаний»

_Обновлено: 19.11.2026. Этот файл — шпаргалка по устройству сайта. Лежит в корне исходника (/opt/baza1-src) и на проде (/var/www/html). Наружу не отдаётся (.htaccess блокирует .md)._

## Логика навигации

- **Главная** — `index.php` (в корне). 6 карточек-разделов.
- **Журналы заявок** — `page/zhurnaly/zhurnaly.php` (бывший slide3.php): список из 4 направлений.
  - **Автотранспорт (заявки на транспорт)** — `page/zhurnaly/zhurnaly-zayavok-na-transport.php` (бывший baza.php). Реестр заявок: добавление/редактирование с паролем, рассылки через PHPMailer, клиент MAX (lib/max_transport_client.php). Напоминания по транспорту — cron-скрипт `prazdniki/transport-max/send_transport_reminders.php`.
  - **Журнал отсутствия** — `page/zhurnaly/zhurnal-otsutstviya.php` (бывший sotrudniki.php). Учёт отсутствия сотрудников, фильтры и пагинация.
  - **716 кабинет (бронирование совещаний)** — `page/zhurnaly/kabinet-716.php` (бывший kalendar.php). FullCalendar (CDN), события добавляются через API `add_event.php` (в корне, абсолютные пути, CSRF).
  - **Техническое обслуживание (ИТ)** — внешний сервис: http://helptest.krasnadzor.ru/
- **Кадровые вопросы** — `slide1.php` (в корне): инд. служебный спор, конфликт интересов, шаблоны кадровых заявлений (файлы в `files/`, схемы в `img/`).
- **Для новых сотрудников** — `slide2.php` (в корне): вводные документы в `files/`.
- **Тестирование (ИТ-аттестация)** — `page/testirovanie/` (бывший testirovanie.php): index.php (выбор теста), results.php (результаты, CSV-режим), quiz_api.php (API), quiz_access.php, quiz_config.php (конфиг), quiz_official_questions.php и quiz_practice_questions.php (банки вопросов). js/testing.js остаётся в корне (js/), подключается как /js/testing.js. Ссылка на результаты на странице — относительная (`results.php`), поэтому все quiz-файлы держим в одной папке.
- **Обязательные требования (ФГИС РОТ)** — `excel.php`.
- **Анонимные вопросы** — `announcements.php` (AI-поиск).
- **Админ** — `admin.php`.

## Служебные файлы (в корне)

- `config.php` — конфиги (только на проде /var/www/html, в исходнике НЕТ — исключён деплоем). **База называется `Test` — с большой буквы.**
- `auth.php` — LDAP-аутентификация (REMOTE_USER), роли is_manager/is_hr/is_admin ($ADMIN_LOGINS в config.php).
- `header.php`, `footer.php`, `head_end.php` — общий каркас страниц (подключаются include-ом; из подкаталогов — через `__DIR__ . '/../…'`).
- `add_event.php` — API календаря 716 (POST, CSRF).
- `ldap_employees.php`, `update_ldap_cache.php` — кэш сотрудников из LDAP.
- `load_data.php` / `save_data.php`, `load_stickers.php` / `save_stickers.php` — мелкие API.

## Ассеты

- `css/` (style_new.css, vacation.css), `js/`, `fonts/`, `images/`, `img/` (схемы слайд1), `files/` (документы для скачивания).
- `lib/` (max_transport_client), `PHPMailer-master/`, `dist/`.

## Праздники

- `prazdniki/hello/`, `prazdniki/ot/` — статические праздничные странички (html+css+js, без PHP).
- `prazdniki/transport-max/` — не праздник, а утилита напоминаний по транспорту (cron + client.ini/database.ini). Оказалась тут по общему решению «праздничные и побочные страницы» — при необходимости перенести.

## График отпусков (модуль, не трогаем при реструктуризации)

- `vacation.php` (страница), `vacation_api.php`, `vacation_doc.php` (DOCX-шаблоны), `vacation_upload.php`, `includes/vacation_repository.php`, `js/vacation.js`, `css/vacation.css`.
- Таблицы `vacation_*` в базе `Test`; миграции `migrations/vacations_0*.sql` — применять только `sudo mysql Test < migrations/…` (CLI pdo_mysql не работает).
- Шаблоны документов: `templates/notice_template.docx`, `templates/transfer_template.docx` (пользовательские загружаются через «Настройки» модуля).

## Инфраструктура

- Сервер: astra-std (Astra Linux), Apache 2.4 + mod_auth_gssapi, PHP 7.3, MySQL/MariaDB.
- Исходник: `/opt/baza1-src` (git, ветка main), удалённый bare: `/srv/git/baza1.git`.
- Деплой: `./scripts/deploy.sh` (rsync -rlptD --delete; excludes: .git/, config.php, cache/, doc-ack/, *.ini, *.example, scripts/, GIT.md, .gitignore). Итог — коммит в git push.
- `doc-ack/` — вне репо (LDAP-скрипты, чужие права), не трогать.
- `.htaccess` (корень): закрыт config.php, ini/cache/sql/log/json/md/bak, скрытые файлы; Options -Indexes.

## Мусор (очищен 19.11)

`baza.php.bak-20261023`, `index_new.php`, `INSTALL-TESTING.md`, `Снимок.PNG`, `vacation_patch1.zip` (архив патчей больше не хранится в репо).
