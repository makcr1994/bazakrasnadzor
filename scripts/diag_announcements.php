<?php
// v65: диагностический скрипт для доски вопросов.
// Открывается в браузере под доменной учёткой:
//   http://portal.krasnadzor.local/scripts/diag_announcements.php
// Рендерит announcements.php в буфер и показывает любую PHP-ошибку,
// которая обрывает страницу (включая fatal).
ini_set('display_errors', '0');
error_reporting(E_ALL);

register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_COMPILE_ERROR], true)) {
        echo '<div style="padding:16px;border:2px solid #c0392b;background:#fdf3f1;font-family:monospace;">';
        echo '<strong>PHP FATAL при рендере announcements.php</strong><br>';
        echo htmlspecialchars($e['message'], ENT_QUOTES, 'UTF-8') . '<br>';
        echo htmlspecialchars($e['file'], ENT_QUOTES, 'UTF-8') . ':' . (int)$e['line'];
        echo '</div>';
    }
});

require_once __DIR__ . '/../config.php';

ob_start();
try {
    require __DIR__ . '/../announcements.php';
} catch (Throwable $ex) {
    ob_end_clean();
    echo '<div style="padding:16px;border:2px solid #c0392b;background:#fdf3f1;font-family:monospace;">';
    echo '<strong>Исключение при рендере announcements.php:</strong><br>';
    echo htmlspecialchars($ex->getMessage(), ENT_QUOTES, 'UTF-8') . '<br>';
    echo htmlspecialchars($ex->getFile(), ENT_QUOTES, 'UTF-8') . ':' . (int)$ex->getLine();
    echo '</div>';
    exit;
}
$html = ob_get_clean();

// Грубый маркер: дошли ли мы до рендера списка и тулбара
$marks = [
    'hero' => strpos($html, 'hero-title') !== false,
    'toolbar' => strpos($html, 'qa-toolbar') !== false,
    'cards' => substr_count($html, 'question-card'),
    'tail' => strpos($html, '</html>') !== false,
];
echo '<div style="padding:10px;border:1px solid #2e6fd0;background:#f2f7ff;font-family:monospace;">';
echo 'маркеры рендера: ' . htmlspecialchars(json_encode($marks), ENT_QUOTES, 'UTF-8');
echo '</div>';
echo $html;
