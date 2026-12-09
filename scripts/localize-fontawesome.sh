#!/bin/bash
# Локализация Font Awesome: head_end.php переключается на копию из репозитория.
set -e
cd "$(dirname "$0")/.."
if [ ! -f head_end.php ]; then
    echo "ОШИБКА: head_end.php не найден в корне репозитория — проверь путь."; exit 1
fi
if ! grep -q "cdnjs.cloudflare.com/ajax/libs/font-awesome" head_end.php; then
    if grep -q "fonts/fontawesome" head_end.php; then
        echo "Уже локализовано — ничего не делаю."
    else
        echo "Ссылка на cdnjs не найдена в head_end.php — проверь вручную:"
        grep -n "stylesheet" head_end.php | head -5
    fi
    exit 0
fi
sed -i 's#https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css#/fonts/fontawesome/css/all.min.css#g' head_end.php
echo "OK: head_end.php теперь подключает локальный Font Awesome:"
grep -n "fontawesome" head_end.php
