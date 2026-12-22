# ПАТЧ-v52.1: фикс канала (api_download)

**Файл:** `scripts/agent_channel.sh` (v1.2 → v1.2.1).

**Проблема:** при сборке v52 в `api_download` потерялись два односимвольных
фикса из отладки 08.12:
- `-G` у curl при получении ссылки скачивания (без него GET уходит как POST,
  Диск отвечает 405 `MethodNotAllowedError`, канал тихо выходит, задание остаётся);
- `-L` при скачивании самого файла по выданной ссылке (Диск отдаёт 302).

**Следствие:** задания не выполняются, отчёты не пишутся.

## Установка

```bash
cd /opt/baza1-src
cp <путь из патча>/agent_channel.sh scripts/agent_channel.sh
bash -n scripts/agent_channel.sh
git add scripts/agent_channel.sh PATCH-v52.1-gitlab-channel-fix.md
git commit -m "v52.1: restore -G/-L fixes in api_download"
git push
# прод — вручную (scripts/ исключён из деплоя намеренно):
cp scripts/agent_channel.sh /var/www/html/scripts/agent_channel.sh
# проверка ручным запуском:
sudo rm -f /tmp/agent_channel.last
sudo -u makc bash /var/www/html/scripts/agent_channel.sh; echo rc=$?
```

После успешного запуска в `Алиса-канал/отчёты/` появится отчёт, а задание удалится.
