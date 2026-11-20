# Структура сайта «База знаний»

_Обновлено: 20.11.2026 (v32: раздел «Кадровые вопросы» переехал в page/kadry/). Этот файл — шпаргалка по устройству сайта. Лежит в корне исходника (/opt/baza1-src) и на проде (/var/www/html). Наружу не отдаётся (.htaccess блокирует .md)._

## Логика навигации

- **Главная** — `index.php` (в корне). 6 карточек-разделов.
- **Журналы заявок** — `page/zhurnaly/zhurnaly.php` (бывший slide3.php): список из 4 направлений.
  - **Автотранспорт (заявки на транспорт)** — `page/zhurnaly/zhurnaly-zayavok-na-transport.php` (бывший baza.php). Реестр заявок: добавление/редактирование с паролем, рассылки через PHPMailer, клиент MAX (lib/max_transport_client.php). Напоминания по транспорту — cron-скрипт `prazdniki/transport-max/send_transport_reminders.php`.
  - **Журнал отсутствия** — `page/zhurnaly/zhurnal-otsutstviya.php` (бывший sotrudniki.php). Учёт отсутствия сотрудников, фильтры и пагинация.
  - **716 кабинет (бронирование совещаний)** — `page/zhurnaly/kabinet-716.php` (бывший kalendar.php). FullCalendar (CDN), события добавляются через API `add_event.php` (в корне, абсолютные пути, CSRF).
  - **Техническое обслуживание (ИТ)** — внешний сервис: http://helptest.krasnadzor.ru/
- **Кадровые вопросы** — `page/kadry/` (бывший slide1.php, разбит на страницы):
  - `index.php` — обзор раздела (карточки подразделов);
  - `spor/` — инд. служебный спор (схема в `img/scheme_spor.webp`, документы в `files/`);
  - `konflikt/` — конфликт интересов (схема `img/scheme_ki.webp`);
  - `zayavleniya/` — шаблоны кадровых заявлений (15 документов в `files/`);
  - `otpuska/` — график отпусков (бывший vacation.php: index.php, vacation_api.php, vacation_doc.php, vacation_upload.php);
- **Для новых сотрудников** — `page/novym-sotrudnikam/` (бывший slide2.php).
- Старые адреса работают через заглушки в корне: `slide1.php` (JS-редирект с учётом `#spor`/`#konflikt`/`#kadry`), `slide2.php`, `vacation*.php` (301 с сохранением query). Заглушки — временные, удалить через месяц-два.
- **Тестирование (ИТ-аттестация)** — `testirovanie.php` → `tests.php` → `quiz_*.php`, результаты `results.php`. Конфиг — `quiz_config.php`.
- **Обязательные требования (ФГИС РОТ)** — `excel.php`.
- **Анонимные вопросы** — `announcements.php` (AI-поиск).
- **Админ** — `admin.php`.

## Служебные файлы (в корне)

- `config.php` — конфиги (только на проде /var/www/html, в исходнике НЕТ — исключён деплоем). **База называется `Test` — с большой буквы.**
- `auth.php` — LDAP-аутентификация (REMOTE_USER), роли is_manager/is_hr/is_admin ($ADMIN_LOGINS в config.php).
- `header.php`, `footer.php`, `head_end.php` — общий каркас страниц. Правило уровней: страница глубиной N каталогов от корня подключает каркас и служебные файлы (auth/config/lib) через `__DIR__` + N×`'/..'`. Примеры: `page/kadry/index.php` (N=2) → `include __DIR__ . '/../../head_end.php'`; `page/kadry/spor/index.php` (N=3) → `'/../../../head_end.php'`.
- `add_event.php` — API календаря 716 (POST, CSRF).
- `ldap_employees.php`, `update_ldap_cache.php` — кэш сотрудников из LDAP.
- `load_data.php` / `save_data.php`, `load_stickers.php` / `save_stickers.php` — мелкие API (легаси: вызванные места в коде не найдены — кандидаты на удаление).

## Ассеты

- `css/` (style_new.css, vacation.css), `js/`, `fonts/`, `images/`, `img/` (схемы слайд1), `files/` (документы для скачивания).
- `lib/` (max_transport_client), `PHPMailer-master/`, `dist/`.

## Праздники

- `prazdniki/hello/`, `prazdniki/ot/` — статические праздничные странички (html+css+js, без PHP).
- `prazdniki/transport-max/` — не праздник, а утилита напоминаний по транспорту (cron + client.ini/database.ini). Оказалась тут по общему решению «праздничные и побочные страницы» — при необходимости перенести.

## График отпусков (модуль)

- Страницы модуля: `page/kadry/otpuska/index.php` (бывший vacation.php), `vacation_api.php`, `vacation_doc.php`, `vacation_upload.php` (переехали 20.11 v32). Общие части остались в корне: `includes/vacation_repository.php`, `js/vacation.js` (подключается как `/js/vacation.js`), `css/vacation.css` (`/css/vacation.css`), шаблоны в `templates/`, LDAP-кэш в `cache/employees.cache` (пути с `/../../../`).
- Ссылки из `js/vacation.js` на vacation_api/vacation_doc/vacation_upload — относительные, работают, потому что файлы модуля в одной папке `page/kadry/otpuska/`.
- Таблицы `vacation_*` в базе `Test`; миграции `migrations/vacations_0*.sql` — применять только `sudo mysql Test < migrations/…` (CLI pdo_mysql не работает).
- Шаблоны документов: `templates/notice_template.docx`, `templates/transfer_template.docx` (пользовательские загружаются через «Настройки» модуля).

## Инфраструктура

- Сервер: astra-std (Astra Linux), Apache 2.4 + mod_auth_gssapi, PHP 7.3, MySQL/MariaDB.
- Исходник: `/opt/baza1-src` (git, ветка main), удалённый bare: `/srv/git/baza1.git`.
- Деплой: `./scripts/deploy.sh` (rsync -rlptD --delete; excludes: .git/, config.php, cache/, doc-ack/, *.ini, *.example, scripts/, GIT.md, .gitignore). Итог — коммит в git push.
- `doc-ack/` — вне репо (LDAP-скрипты, чужие права), не трогать.
- `.htaccess` (корень): закрыт config.php, ini/cache/sql/log/json/md/bak, скрытые файлы; Options -Indexes.
- Логи ошибок PHP страниц портала: `/var/log/apache2/mysite-error.log` (у vhost свой ErrorLog) — не общий error.log.

## Мусор (очищен 19.11)

`baza.php.bak-20261023`, `index_new.php`, `INSTALL-TESTING.md`, `Снимок.PNG`, `vacation_patch1.zip` (архив патчей больше не хранится в репо).
