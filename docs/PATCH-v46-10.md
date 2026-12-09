ПАТЧ v46.10 — корневая причина пустого кабинета + Font Awesome локально

ГЛАВНОЕ ОТКРЫТИЕ (по HAR-локу Максима)
--------------------------------------
Найдена настоящая причина пустого «Моего кабинета» — она не в сопоставлении
логинов (v46.7-46.9), а в JavaScript:

  document.addEventListener('DOMContentLoaded', function () {
      bindIssueForm();   // <-- падает: $('#eq-i-category') равен null
      bindStock();       //     (у рядового пользователя нет админ-вкладок)
      reloadState();     // <-- до этой строки выполнение не доходит
  });

У обычного сотрудника в index.php нет админ-разметки (форма «Выдача», склад,
журнал), поэтому bindIssueForm падает с ошибкой «Cannot read properties of
null», и запрос к api.php вообще не отправляется. Это видно и в HAR: запроса
к api.php в локе нет вообще. Максим видит кабинет, потому что у него админ-
разметка есть. Отсюда же была видна «пустота» у Савкова при любом исправлении
сопоставления — сервер просто не получал запроса.

Исправление (js/equipment.js):
- добавлен хелпер on(), который не падает, если элемента нет;
- все биндинги админ-элементов переведены на него;
- reloadState() теперь вызывается ПЕРВЫМ — кабинет грузится всегда;
- обёртка try/catch на биндинги.

Шрифты и стили — ВАЖНО про «3 секунды»
--------------------------------------
HAR показывает: локальные файлы (inter.css, style_new.css, equipment.css,
equipment.js, шрифты Inter) ждали ответа 1-3 секунды, а файл из интернета
(cdnjs Font Awesome) пришёл за 320 мс — быстрее всех. То есть тормозят не
«загрузки из интернета», а первые запросы к Apache на каждом новом
подключении. Следующие запросы по уже открытому подключению идут мгновенно
(120 мс).

Что проверить на сервере (по одному, после каждого — перезагрузить страницу):
1) OPcache для PHP (страница PHP у тебя открывалась ~2 сек):
   grep -rn "opcache.enable" /etc/php/7.3/ 2>/dev/null
   Если opcache.enable=0 (или строки нет) — включи: opcache.enable=1,
   opcache.validate_timestamps=1, opcache.revalidate_freq=2 в php.ini модуля
   apache2, затем: sudo systemctl reload apache2. Это может ускорить и
   саму страницу, и api.
2) Очередь Apache (статика ждала ~3.1 с за свободный процесс):
   grep -rn "MaxRequestWorkers\|StartServers\|MinSpareServers" /etc/apache2/ 2>/dev/null
   Если MaxRequestWorkers маленький (меньше ~20) — подними до 50-100 и
   sudo systemctl restart apache2.
3) Kerberos-аутентификация Apache на каждый запрос — если в конфиге Apache
   вся выдача под Require valid-user, каждая статика тоже платит за проверку.
   Можно исключить статику (css/js/png/woff2) из аутентификации отдельным
   блоком <FilesMatch> — но это правка конфига Apache, делаем отдельно.

Локализация Font Awesome (сделано в этом патче)
-----------------------------------------------
- В репозиторий добавлены fonts/fontawesome/css/all.min.css и
  fonts/fontawesome/webfonts/fa-*.woff2 (solid, regular, brands,
  v4compatibility) — те же файлы 6.5.1, что раздаёт cdnjs.
- Скрипт scripts/localize-fontawesome.sh меняет ссылку в head_end.php
  (общий <head> всех страниц сайта) с cdnjs на локальный путь.
  Это правка общесайтового файла — после неё НЕ должно быть запросов к
  cdnjs ни на одной странице портала.

УСТАНОВКА
---------
cd /opt/baza1-src
unzip -o baza-patch-v46-10-js-bindings-local-fa.zip -d .
bash scripts/localize-fontawesome.sh
git add -A && git commit -m "v46.10: кабинет для рядовых (JS-ошибка биндингов) + локальный Font Awesome" && git push
sudo bash scripts/deploy.sh
Если после deploy в /var/www/html/fonts/fontawesome нет — скопировать вручную:
sudo cp -r fonts /var/www/html/

ПРОВЕРКА ПОСЛЕ УСТАНОВКИ (инкогнито, под Савковым)
--------------------------------------------------
1) Кабинет: если есть выдача — появится баннер «Вам выдано оборудование».
2) F12 -> Console: строка [equipment] вход: ... — пришли её, она покажет,
   как сервер видит сессию Савкова.
3) Network: запросы к cdnjs должны исчезнуть.
4) Также напомни себе про миграцию v46.6 (equipment_02.sql), если не делал:
   sudo mysql equipment -e "SHOW COLUMNS FROM equipment_issues;"
   (колонка inventory_by_employee должна существовать).
