<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $pdo = db('test');
    $data = json_decode(file_get_contents('php://input'), true);

    if (!is_array($data)) {
        throw new InvalidArgumentException('Некорректные данные');
    }

    $stmt = $pdo->prepare("
        INSERT INTO announcements 
        (title, content, x_position, y_position) 
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE 
        title=?, content=?, x_position=?, y_position=?
    ");

    foreach ($data as $sticker) {
        $text = (string)($sticker['text'] ?? '');
        $x = (int)($sticker['x'] ?? 0);
        $y = (int)($sticker['y'] ?? 0);
        $stmt->execute([
            'Стикер', $text, $x, $y,
            'Стикер', $text, $x, $y,
        ]);
    }

    echo json_encode(['message' => 'Стикеры сохранены'], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('save_stickers: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['message' => 'Ошибка сохранения'], JSON_UNESCAPED_UNICODE);
}
