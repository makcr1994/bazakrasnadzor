# ПАТЧ-v55: секреты из кода + серверная проверка админа + GitHub-зеркало

**excel.php:**
- подключение к БД через `db('excel_app')` (пароль БД больше не в коде);
- новый эндпоинт `?api=admin_check` — серверная проверка пароля через
  `edit_password()` (переменная окружения EDIT_PASSWORD в config.php);
- POST/DELETE к `?api=data` теперь требуют заголовок `X-Admin-Password` и
  проверяют его на сервере (hash_equals) — раньше были доступны всем;
- JS: кнопка «Админ» спрашивает пароль и проверяет его на сервере;
  пароль `admin123` из исходника удалён.

**ВНИМАНИЕ: задайте EDIT_PASSWORD через окружение Apache** (SetEnv) — иначе
админ-функции таблицы вернут «пароль не настроен». Посмотрите, где уже заданы
SetEnv: `grep -rn "SetEnv" /etc/apache2/`, добавьте рядом
`SetEnv EDIT_PASSWORD "новый_пароль"` и `sudo systemctl reload apache2`.

**scripts/agent_channel.sh v1.3 → v1.3.1:**
- в PATCH auto после git push — зеркальный push в GitHub (если есть
  /etc/baza/github_token: строка 1 = PAT, строка 2 = URL репо);
- токены в отчёте маскируются;
- новая команда: GITHUB push|status.
