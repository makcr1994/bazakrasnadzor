<?php

if (isset($_POST['action']) && $_POST['action'] === 'check_status') {
    header('Content-Type: application/json; charset=utf-8');
    
    // Указываем АБСОЛЮТНЫЙ путь к файлу статуса (там, где его создает sync_worker)
    $statusFile = '/var/www/doc-ack/admin_panel/sync_status.json'; 
    
    if (file_exists($statusFile)) {
        echo file_get_contents($statusFile);
    } else {
        echo json_encode(['status' => 'unknown']);
    }
    exit;
}

// Если пришел запрос на синхронизацию
if (isset($_POST['action']) && $_POST['action'] === 'sync') {
    // Подключаем скрипт синхронизации по абсолютному пути на диске
    require_once '/var/www/doc-ack/admin_panel/sync.php';
    exit; // Обязательно останавливаем скрипт, чтобы не выводить HTML дальше
}

// Если это обычный заход на страницу — показываем админку
require_once '/var/www/doc-ack/admin_panel/check_users.php';

