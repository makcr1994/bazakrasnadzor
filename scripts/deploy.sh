#!/bin/bash
# Деплой сайта «База знаний» из рабочей копии в веб-корень.
# Стиль как у practicant: изменения в сайт попадают ТОЛЬКО через этот скрипт.
set -euo pipefail

SRC="/opt/baza1-src"        # рабочая копия репозитория
DOCROOT="/var/www/html"     # реальный DocumentRoot сайта (проверен 17.11.2026)

rsync -rlptD --delete \
  --chmod=Du=rwx,Dgo=rx,Fu=rw,Fgo=r \
  --exclude='.git/' \
  --exclude='config.php' \
  --exclude='cache/' --exclude='doc-ack/' \
  --exclude='*.ini' \
  --exclude='*.example' \
  --exclude='scripts/' \
  --exclude='GIT.md' \
  --exclude='.gitignore' \
  "$SRC"/ "$DOCROOT"/

# Права: каталоги 755, файлы 644, владелец как у веб-сервера
chown -R www-data:www-data "$DOCROOT" 2>/dev/null || echo "ВНИМАНИЕ: chown не выполнен (нет прав) — проверьте владельца файлов"

echo "Deploy OK: $(date)"
