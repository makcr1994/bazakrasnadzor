<?php
/* Заглушка (v34): API переехал в /page/testirovanie/quiz_api.php.
   Редирект на POST запрещён — отдаём 410 с подсказкой. */
http_response_code(410);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['status' => 'error', 'message' => 'API тестирования переехал: /page/testirovanie/quiz_api.php']);
exit;
