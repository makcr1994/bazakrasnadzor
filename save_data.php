<?php
require_once __DIR__ . '/auth.php';

// Сохраняем данные в файл
$data = json_decode(file_get_contents('php://input'), true);

if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Некорректные данные']);
    exit;
}

file_put_contents(__DIR__ . '/scene.json', json_encode($data));
echo json_encode(['status' => 'success']);
