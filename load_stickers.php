<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $pdo = db('test');
    $stmt = $pdo->query("SELECT * FROM announcements WHERE content != ''");
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('load_stickers: ' . $e->getMessage());
    echo json_encode([]);
}
