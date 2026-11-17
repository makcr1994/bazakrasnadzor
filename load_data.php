<?php
require_once __DIR__ . '/auth.php';

// Читаем данные из файла
if (file_exists(__DIR__ . '/scene.json')) {
    header('Content-Type: application/json');
    echo file_get_contents(__DIR__ . '/scene.json');
} else {
    echo json_encode([]);
}
