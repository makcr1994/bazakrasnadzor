<?php
/* v62: учёт просмотров вопросов доски «Анонимные вопросы».
 * POST id — инкремент счётчика faq.views. Один вопрос — не более одного
 * просмотра за браузерную сессию (набор id в sessionStorage).
 * Не деструктивная операция, CSRF не требуется; при отсутствии колонки
 * (миграция v62 не выполнена) тихо возвращает ok:false. */
declare(strict_types=1);

require_once __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo '{"ok":false,"error":"POST required"}';
    exit;
}
$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    echo '{"ok":false,"error":"bad id"}';
    exit;
}
try {
    db('test')->prepare('UPDATE faq SET views = views + 1 WHERE id = ?')->execute([$id]);
    echo '{"ok":true}';
} catch (Throwable $e) {
    error_log('qa_view: ' . $e->getMessage());
    echo '{"ok":false,"error":"db"}';
}
