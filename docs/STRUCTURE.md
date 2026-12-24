# STRUCTURE.md — карта сайта «База знаний» (baza1)

> Назначение: единый каркас-описание проекта для людей и ИИ-ассистентов.
> Держите актуальным: при структурных изменениях обновляйте этот файл в том же коммите.
> Здесь НЕТ секретов: пароли/токены — только на сервере в `/etc/baza/` (не коммитить).

## 1. Что это

Портал «База знаний | Служба строительного надзора» (внутренний адрес
`portal.krasnadzor.local`). Стек: PHP 7.3 + Apache2 + MySQL на Astra Linux 1.7
(ВМ `astra-std`). Тёмная тема, шрифт/иконки FontAwesome — локализованы.

## 2. Где что живёт (пути на сервере)

| Путь | Что это |
|---|---|
| `/opt/baza1-src/` | рабочая копия репозитория (git, ветка main, mirror в GitLab) |
| `/var/www/html/` | DocumentRoot (прод). Изменения на сайт — ТОЛЬКО через `scripts/deploy.sh` (rsync) |
| `/srv/git/baza1.git/` | bare-репозиторий-хаб; хук `hooks/post-receive` |
| `/etc/baza/` | секреты: `yd_token` (Диск), `gitlab_token` (GitLab PAT) — вне репо |
| `/var/log/apache2/` | логи Apache |
| GitLab | `http://192.168.70.247/root/baza1` (docker на ВМ `gitlab-std`), CI: php -l + SAST |
| Яндекс Диск | папка `Алиса-канал/` (задания/отчёты/патчи) и `baza1-slices/` (срезы кода после каждого push) |

## 3. Каркас приложения

- `index.php` — главная страница (баннер-уведомление из таблицы `admin_notification`).
- `config.php` — подключение БД (функция `db()`), секреты; в репо только `config.example.php`.
- `login.php` / `logout.php` — вход/выход; режимы авторизации переключаются настройкой
  (`v41`: kerberos / ldap / local — файл/настройка переключения).
- `admin.php`, `admin_auth.php`, `admin_panel.php`, `admin_journals.php`,
  `admin_settings.php` — административная часть (журналы админа, настройки, настр. сайта).
- `admin_quiz_questions.php` (v70) — редактор вопросов тестирования: БД вместо
  PHP-банков, экспорт/импорт JSON, порядок и активация вопросов.
- `header.php`, `footer.php`, `head_end.php` — общие блоки разметки.
- `announcements.php`, `add_event.php`, `excel.php`, `results.php`, `quiz_api.php`,
  `tests.php`, `testirovanie.php`, `vacation.php`, `vacation_api.php`,
  `vacation_doc.php`, `vacation_upload.php`, `ldap_employees.php`,
  `update_ldap_cache.php`, `slide1.php`, `slide2.php` — корневые страницы/обработчики.
  `tests.php` с v71 — редирект 301 на `/page/novym-sotrudnikam/`.

## 4. Разделы сайта (`page/`)

| Раздел | Содержимое |
|---|---|
| `page/kadry/` | кадры: отпуска (`otpuska/` — график отпусков v36+, справочник, выгрузка уведомлений), конфликты (`konflikt/`), споры (`spor/`), заявления (`zayavleniya/`) |
| `page/zhurnaly/` | журналы: список (`zhurnaly.php`), кабинет 716 (запись в кабинет, v57: локальный FullCalendar в files/vendor/fullcalendar/, свои брони с отменой), журнал отсутствия (форма добавления записи), заявки на транспорт |
| `page/testirovanie/` | тестирование сотрудников: тесты, официальные/практические вопросы, результаты, доступ (`quiz_*`) |
| `page/equipment/` | выдача оборудования (v45–46): список, API, экспорт |
| `page/novym-sotrudnikam/` | информация новым сотрудникам |

## 5. Библиотеки и инфраструктура кода

- `lib/` — сервисные классы: `auth_ldap`, `employees`, `equipment`,
  `mail_profiles` (почтовые профили), `max_transport_client` (интеграция с MAX),
  `site_settings`, `vacation_mail`.
- `PHPMailer-master/` — отправка почты (SMTP на сервере; в тестовых средах не слать
  письма реальным людям).
- `includes/`, `js/`, `css/` (основной: `css/style_new.css`), `templates/`, `fonts/`,
  `images/`, `img/`, `files/` (в `files/vendor/` — локальные библиотеки: FullCalendar 6.1.8) — статика и подключаемые блоки.
- `doc-ack/` — «единый справочник документов» (v40; база `doc-akt`) + миграция SQL.
- `prazdniki/` — праздничные дни; `prazdniki/transport-max` — транспорт в MAX.
- `migrations/` — SQL-миграции (vacations_01–07, equipment_01–02, quiz_*, v41_auth_modes,
  fix_events_tz, events_03). Применяются скриптами `scripts/apply_migration_*.php`.
- `cache/` — кэш LDAP (обновляется кроном), в деплой не входит.

## 6. Скрипты и автоматизация

| Скрипт | Роль |
|---|---|
| `scripts/deploy.sh` | rsync из репо в DocumentRoot (excludes: `.git/`, `config.php`, `cache/`, `doc-ack/`, `*.ini`, `*.example`, `scripts/`, `GIT.md`, `.gitignore`) |
| `scripts/smoke_test.sh` | быстрые проверки (после деплоя запускаем CHECK smoke через канал) |
| `scripts/agent_channel.sh` | канал «Алиса ↔ сервер» (см. ниже) |
| `scripts/apply_migration_vacations_0*.php` | применение миграций графика отпусков |
| `scripts/localize-fontawesome.sh` | локализация иконок |
| `cron/` | крон-скрипты сайта (напр., напоминания об отпусках 15:08, обновление LDAP-кэша) |

## 7. Канал «Алиса ↔ сервер» (`scripts/agent_channel.sh`, v1.3.1)

Я (Алиса) выкладываю на Диск `Алиса-канал/задания/текущий-план.txt`, крон запускает
канал каждые 2 минуты (пользователь makc; частота поднята с */5 23.12.2026), канал выполняет белый список команд
и выкладывает отчёт в `Алиса-канал/отчёты/`:

- `CHECK smoke|system|logs|git|cron|gitlab` — проверки сервера/среды/репо/крона/GitLab.
- `PAGE <путь>` — запрос страницы (для доступных без Kerberos).
- `GITLAB pipelines|pipeline|commits|sast` — пайплайны, jobs, коммиты, SAST-отчёты.
- `PATCH <имя>.zip [auto] [сообщение]` — скачать патч с Диска
  (`Алиса-канал/патчи/<имя>`), разложить файлы по `MANIFEST` (белый список путей:
  `/opt/baza1-src/`, `/var/www/html/scripts/`, `/srv/git/baza1.git/`); при `auto` —
  git add/commit/push и deploy.
- `DEPLOY` — прогон `scripts/deploy.sh`.

md5-защита повторов (задание с тем же текстом пропускается), lock в `/tmp`.

## 8. Поток изменения кода (с v54)

1. Алиса готовит патч-архив (zip c MANIFEST) и кладёт его в `Алиса-канал/патчи/` на Диск.
2. Алиса выкладывает задание `PATCH <имя>.zip auto <сообщение>`.
3. Канал: скачивает патч → раскладывает файлы → git commit/push → deploy → отчёт на Диск.
4. Алиса читает отчёт, проверяет пайплайн (CI) и smoke, докладывает результат.
От пользователя требуется только формулировка задачи.

## 9. Правила безопасности (действующие)

- Секреты — только файлами на сервере (`/etc/baza/`), никогда в чате и в репозитории.
- `scripts/` исключён из деплоя намеренно (не раздавать .sh через веб).
- CI: `php -l` по всем *.php + SAST (semgrep, phpcs-security-audit) на каждый push.
- Данные сотрудников — ПДн; в сторонние сервисы не отправлять.
