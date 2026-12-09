# Патч v46.3 — cache-bust для css/js раздела «Выдача оборудования»

Дата: 09.12.2026. Меняет только `page/equipment/index.php` (две строки).
Миграций нет, deploy.sh обязателен.

## Зачем

Статика `css/equipment.css` и `js/equipment.js` отдаётся Apache без заголовков
`Cache-Control`, поэтому браузер кэширует её по эвристике (по Last-Modified) и
при обычных перезагрузках показывает старые версии — из-за этого патч v46.2
«не применялся» на клиенте (сервер при этом был уже обновлён).

Ссылки получают версионный суффикс, как уже сделано для style_new.css:

    /css/equipment.css?v=46.2
    /js/equipment.js?v=46.2

## Правило на будущее

Если очередной патч меняет css или js раздела — поднять суффикс
(`?v=46.3` и т.д.), иначе браузеры сотрудников продолжат показывать старое.

## Установка

    cd /opt/baza1-src
    wget -O baza-patch-v46-3-cache-bust.zip '<ссылка на Диск>'
    md5sum baza-patch-v46-3-cache-bust.zip
    unzip -o baza-patch-v46-3-cache-bust.zip -d .
    git add -A
    git commit -m "v46.3: cache-bust для css/js оборудования"
    git push
    sudo bash scripts/deploy.sh

Проверка: в HTML страницы раздела ссылки на equipment.css/equipment.js должны
содержать ?v=46.2; при следующем деплое с изменением статики достаточно поднять
суффикс — Ctrl+Shift+R больше не потребуется.
