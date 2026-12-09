# База `equipment` — пошаговая установка

Выполняется на сервере (astra-std) в консоли, до установки патча v46.
Всё, что ниже, — один раз. Копируй блоки целиком.

---

## Шаг 1. Создать базу и пользователя

```bash
mysql -u root -p
```

В открывшейся консоли MySQL — по очереди:

```sql
-- 1) База (создаётся, если её ещё нет; повторный запуск безопасен)
CREATE DATABASE IF NOT EXISTS `equipment`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- 2) Пользователь для сайта и крона. Замени ПАРОЛЬ_ПРИДУМАЙ на настоящий —
--    запиши его: он понадобится на шаге 3 (config.php) и в smoke-тесте.
CREATE USER IF NOT EXISTS 'portal_equipment'@'localhost'
  IDENTIFIED BY 'ПАРОЛЬ_ПРИДУМАЙ';

-- 3) Права: полные на свою базу (только то, что нужно сайту).
GRANT SELECT, INSERT, UPDATE, DELETE ON `equipment`.* TO 'portal_equipment'@'localhost';

FLUSH PRIVILEGES;
EXIT;
```

Пояснения:
- Справочник сотрудников раздел берёт не из базы equipment, а через основное
  подключение сайта (db('test') → единый справочник doc-akt, патч v40) —
  поэтому пользователю `portal_equipment` дополнительные права не нужны.
- Ни Test, ни sotrudniki трогать не нужно.

## Шаг 2. Миграция (таблицы)

```bash
sudo mysql < /opt/baza1-src/migrations/equipment_01.sql
```

Миграция сама делает `CREATE DATABASE IF NOT EXISTS equipment` и `USE equipment`,
поэтому запускается без указания базы. Она также перестраховочно создаёт таблицы
(`CREATE TABLE IF NOT EXISTS`) — повторный запуск безопасен.

Проверка:

```bash
mysql -u root -p -e "SHOW TABLES FROM equipment;"
```

Ожидается четыре таблицы:
equipment_edit_log, equipment_issues, equipment_items, equipment_notify_log.

## Шаг 3. Фрагмент для config.php (вносится вручную!)

В `/var/www/html/config.php` внутри функции `db()` найди массив `$configs` и добавь
новый элемент **до строки** `if (!isset($configs[$name]))`. Пример — как в соседних
блоках (это фрагмент из config.example.php; в проде значения уже заполнены —
аналогично заполни эти):

```php
        // Оборудование: выдача оборудования, склад, журнал
        'equipment' => [
            'host' => 'DB_EQUIPMENT_HOST',      'name' => 'DB_EQUIPMENT_NAME',
            'user' => 'DB_EQUIPMENT_USER',      'pass' => 'DB_EQUIPMENT_PASSWORD',
            'def_host' => 'localhost',          'def_name' => 'equipment',
            'def_user' => 'portal_equipment',   'def_pass' => 'ПАРОЛЬ_ПРИДУМАЙ',
        ],
```

- `def_host` / `def_name` / `def_user` — заполненные значения по умолчанию (так сайт
  работает без переменных окружения); `def_pass` — тот же пароль, что на шаге 1.
- Пары `DB_EQUIPMENT_*` — опциональные ключи окружения (SetEnv), как у остальных баз.
- В **исходнике** (`/opt/baza1-src/config.php` — его нет, он исключён деплоем) ничего
  делать не нужно; коммитить config.php нельзя.

Проверка из консоли (должна вывести 1):

```bash
php -c /etc/php/7.3/apache2/php.ini -r '
  require "/var/www/html/config.php";
  $pdo = db("equipment");
  echo (int)$pdo->query("SELECT 1")->fetchColumn(), PHP_EOL;
'
```

## Шаг 4. Права на файлы

config.php после правки должен остаться читаемым Apache:

```bash
ls -l /var/www/html/config.php   # владелец как был, обычно root:www-data или makc:makc — не менять
```

Если хочешь, чтобы пароль БД не лежал в config.php — вместо этого задай его через
SetEnv в vhost (как SMTP_PASSWORD) и оставь `def_pass` заглушкой; код поддерживает
оба варианта (env_or()).

## Шаг 5. После установки патча v46

1. `unzip` патча в /opt/baza1-src → git add/commit/push → `bash scripts/deploy.sh`
2. Скопировать обновлённый smoke_test.sh вручную (scripts/ исключён из rsync):

```bash
cp /opt/baza1-src/scripts/smoke_test.sh /var/www/html/scripts/smoke_test.sh
bash /var/www/html/scripts/smoke_test.sh
```

3. В smoke-выводе новая строка «PASS: база equipment подключается» и блок
   «Выдача оборудования (v46)» — таблицы и страница.

## Откат (если понадобится)

```bash
mysql -u root -p -e "DROP DATABASE IF EXISTS equipment;"
mysql -u root -p -e "DROP USER IF EXISTS 'portal_equipment'@'localhost';"
# плюс git revert патча v46 и deploy.sh
```

Данные (справочник и журнал) при этом потеряются — база пустая, ничего боевого
в ней не будет до первых выдач.
