# ПАТЧ-v54: канал v1.3 (PATCH/DEPLOY) + карта сайта

**Файлы:**
- `scripts/agent_channel.sh` v1.2.1 → v1.3: новые команды `PATCH` и `DEPLOY`.
- `docs/STRUCTURE.md` — новая карта сайта (для людей и ИИ).

**PATCH <имя>.zip [auto] [сообщение]:**
- скачивает `Алиса-канал/патчи/<имя>.zip` с Диска (OAuth-токен уже в канале);
- распаковывает (unzip или python3);
- раскладывает файлы по `MANIFEST` (tab-разделитель: путь-на-сервере<tab>путь-в-архиве),
  белый список путей: `/opt/baza1-src/`, `/var/www/html/scripts/`, `/srv/git/baza1.git/`;
- при `auto`: git add (только скопированных файлов), commit, push, `deploy.sh`.

**DEPLOY:** прогон `scripts/deploy.sh`.

**Установка (последний ручной шаг):**
```bash
cd /opt/baza1-src && \
H=$(curl -s -G "https://cloud-api.yandex.net/v1/disk/public/resources/download" --data-urlencode "public_key=<PUBLIC_LINK>" | sed -n 's/.*"href" *: *"\([^"]*\)".*/\1/p') && \
curl -sL "$H" -o /tmp/v54.zip && unzip -o /tmp/v54.zip -d /tmp/v54 && \
cp /tmp/v54/scripts/agent_channel.sh scripts/ && \
mkdir -p docs && cp /tmp/v54/docs/STRUCTURE.md docs/ && \
cp /tmp/v54/PATCH-v54-channel-patch-deploy.md . && \
git add scripts/agent_channel.sh docs/STRUCTURE.md PATCH-v54-channel-patch-deploy.md && \
git commit -m "v54: channel PATCH/DEPLOY commands + STRUCTURE.md site map" && \
git push && bash scripts/deploy.sh && \
cp scripts/agent_channel.sh /var/www/html/scripts/agent_channel.sh
```
После установки канал поддерживает PATCH/DEPLOY — все следующие изменения применяются
сервером автоматически по заданию Алисы.
