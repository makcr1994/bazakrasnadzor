# ПАТЧ-v52: канал «Алиса ↔ сервер» + команда GITLAB

**Файл:** `scripts/agent_channel.sh` (v1.1 → v1.2).

**Что добавлено:** команда `GITLAB` для чтения self-hosted GitLab (192.168.70.247) через REST API:

```
GITLAB pipelines [N]      # последние N пайплайнов: id | ref | sha | статус | дата
GITLAB pipeline <id>      # статус одного пайплайна + его jobs
GITLAB commits [N]        # последние N коммитов в GitLab
GITLAB sast <id>          # скачать gl-sast-report.json из job-а semgrep-sast
                          # и дать сводку по уровням critical/high/medium/low/info
```

Всё вне этих подкоманд — «отклонено» (как и раньше). Команды `CHECK`/`PAGE` не менялись.

## Установка

1. Положить токен GitLab на сервер (один раз):

```bash
sudo sh -c 'echo ТОКЕН_PAT > /etc/baza/gitlab_token'
sudo chmod 640 /etc/baza/gitlab_token
sudo chown root:makc /etc/baza/gitlab_token
```

2. Обновить скрипт (репозиторий → прод):

```bash
cd /opt/baza1-src
# заменить scripts/agent_channel.sh файлом из патча
cp <путь из патча>/agent_channel.sh scripts/agent_channel.sh
bash -n scripts/agent_channel.sh            # SYNTAX без ошибок
git add scripts/agent_channel.sh PATCH-v52-gitlab-channel.md
git commit -m "v52: agent_channel GITLAB (pipelines/pipeline/commits/sast)"
git push                                    # хук сам зеркалит в GitLab
bash scripts/deploy.sh                      # выложить на прод
```

## Проверка

Через веб-интерфейс Диска создайте файл `Алиса-канал/задания/текущий-план.txt` с содержимым:

```
CHECK git
GITLAB pipelines 5
```

Через 5–7 минут в `Алиса-канал/отчёты/` появится `otchet-<TS>-summary.txt` со списком пайплайнов. Вторым заданием можно отправить `GITLAB sast <id>` с id из первого отчёта.

## Откат

Вернуть прежний `scripts/agent_channel.sh` из git-истории и повторить deploy.

## Примечания

- Токен PAT — тот же, что используется для push (scope `api` обязателен для чтения отчётов SAST).
- GitLab: `http://192.168.70.247/root/baza1` (переменные `GL_URL`, `GL_PROJECT` в начале скрипта).
- Папка `Алиса-канал` на Диске должна существовать вместе с подпапками «задания» и «отчёты».
