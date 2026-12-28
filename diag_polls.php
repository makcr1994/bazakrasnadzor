<?php
/**
 * Инструмент диагностики опросов (v76.8–v79.1) снят с эксплуатации в v80.
 * Общий слой уведомлений шапки — src/notify.php (docs/polls_tz.md, §12).
 * Файл оставлен пустой заглушкой, потому что канал патчей не умеет удалять файлы;
 * при следующем удобном заходе удалить вручную: rm diag_polls.php в /opt/baza1-src
 * и /var/www/html + git rm diag_polls.php, commit, push.
 */
header('Content-Type: text/html; charset=utf-8');
echo '<!DOCTYPE html><html lang="ru"><head><meta charset="utf-8"><title>Диагностика</title></head>'
    . '<body><p>Инструмент диагностики удалён (v80). Модуль опросов работает штатно.</p></body></html>';
