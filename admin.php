<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';

// Проверка прав администратора — единая функция из config.php.
if (!is_admin()) {
    http_response_code(403);
    exit('Доступ запрещён. Только для администратора.');
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ===== ПОДКЛЮЧЕНИЕ К БД =====
try {
    $pdo = db('admin_notification');
} catch (PDOException $e) {
    error_log('admin db: ' . $e->getMessage());
    die('Ошибка подключения к базе данных');
}

date_default_timezone_set('Asia/Krasnoyarsk');

// ===== ПОЛУЧАЕМ ТЕКУЩЕЕ УВЕДОМЛЕНИЕ =====
$message = '';
$expires_at = '';
$is_active = false;

try {
    $stmt = $pdo->prepare("SELECT message, expires_at, is_active FROM admin_notification WHERE id = 1");
    $stmt->execute();
    $notification = $stmt->fetch();

    if ($notification) {
        $message = $notification['message'] ?? '';
        $expires_at = $notification['expires_at'] ?? '';
        $is_active = (bool)($notification['is_active'] ?? false);
    }
} catch (PDOException $e) {    
    // Вставляем начальную запись
    $pdo->exec("
        INSERT INTO admin_notification (id, message, is_active, expires_at)
        VALUES (1, '', FALSE, NULL)
        ON DUPLICATE KEY UPDATE message = VALUES(message)
    ");
    
    $message = '';
    $expires_at = '';
    $is_active = false;
}

// ===== ОБРАБОТКА POST-ЗАПРОСА =====

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_notification'])) {
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        $_SESSION['error_message'] = 'Недействительный CSRF-токен. Обновите страницу и повторите.';
        header('Location: /admin.php');
        exit();
    }
    $new_message = trim($_POST['message'] ?? '');
    $new_expires_at = !empty($_POST['expires_at']) ? $_POST['expires_at'] : null;
    $new_is_active = isset($_POST['is_active']) ? 1 : 0;

    if (empty($new_message)) {
        $_SESSION['error_message'] = 'Текст уведомления не может быть пустым.';
        header('Location: /admin.php');
        exit();
    } else {
        try {
            $stmt = $pdo->prepare("
                UPDATE admin_notification 
                SET message = :message, 
                    expires_at = :expires_at, 
                    is_active = :is_active
                WHERE id = 1
            ");
            $stmt->execute([
                ':message' => $new_message,
                ':expires_at' => $new_expires_at,
                ':is_active' => $new_is_active
            ]);

            $_SESSION['success_message'] = 'Уведомление успешно сохранено!';
            $message = $new_message;
            $expires_at = $new_expires_at;
            $is_active = (bool)$new_is_active;
            header('Location: /admin.php');
            exit();

        } catch (PDOException $e) {
            error_log('admin save: ' . $e->getMessage());
           $_SESSION['error_message'] = 'Ошибка сохранения. Проверьте журнал ошибок PHP.';
           header('Location: /admin.php');
           exit();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Админ-панель | База знаний</title>
    <?php include 'head_end.php'; ?>
</head>
<body>
    <div class="noise"></div>
    <div class="glow-orb orb-1"></div>
    <div class="glow-orb orb-2"></div>
    
    <?php include 'header.php'; ?>

    <main>
        <div class="container">
            <div class="admin-section">
                <div class="notification-form-container">
                <h2>Управление уведомлением</h2>
                <?php if (isset($_SESSION['success_message'])): ?>
                      <div id="notification" class="notification">
                          <i class="fas fa-check-circle"></i>
                          <?= htmlspecialchars($_SESSION['success_message'], ENT_QUOTES, 'UTF-8') ?>
                      </div>
                    <?php unset($_SESSION['success_message']); ?>
                <?php endif; ?>
                
                <?php if (isset($_SESSION['error_message'])): ?>
                    <div id="notification" class="notification notification-error">
                        <i class="fas fa-exclamation-circle"></i>
                        <?= htmlspecialchars(
                            $_SESSION['error_message'],
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>
                    </div>
                
                    <?php unset($_SESSION['error_message']); ?>
                <?php endif; ?>
        
                    <form method="POST" class="notification-form">
                            <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                        <div class="form-group">
                            <label for="message">Текст уведомления:</label>
                            <textarea 
                                id="message" 
                                name="message" 
                                rows="3" 
                                placeholder="Введите текст уведомления..." 
                                required
                            ><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></textarea>
                        </div>
        
                        <div class="form-group">
                            <label for="expires_at">Дата окончания (необязательно):</label>
                            <input 
                                type="date" 
                                id="expires_at" 
                                name="expires_at" 
                                value="<?= $expires_at ? htmlspecialchars($expires_at, ENT_QUOTES, 'UTF-8') : '' ?>"
                            >
                            <small>Оставьте пустым для бессрочного уведомления</small>
                        </div>
        
                        <div class="form-group checkbox-group">
                            <label class="checkbox-label">
                                <input type="checkbox" name="is_active" <?= $is_active ? 'checked' : '' ?>>
                                <span>Активно</span>
                            </label>
                                          </div>
        
                        <button type="submit" name="save_notification" class="action-btn save-btn">
                            <i class="fas fa-save"></i> Сохранить уведомление
                        </button>
                    </form>
        
                    <?php if (!empty($message) && $is_active): ?>
                        <div class="preview-section">
                            <h4> Предпросмотр:</h4>
                            <div class="preview-banner">
                                <i class="fas fa-info-circle"></i>
                                <span><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></span>
                                <?php if ($expires_at): ?>
                                    <span class="preview-expiry">
                                        ⏳ до <?= date('d.m.Y', strtotime($expires_at)) ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
    
    <?php include 'footer.php'; ?>

</body>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const notification = document.getElementById('notification');
    if (notification) {
        setTimeout(function() {
            notification.style.opacity = '0';
            notification.style.transition = 'opacity 0.5s ease';
            setTimeout(function() {
                notification.style.display = 'none';
            }, 500);
        }, 5000);
    }
});
</script>
</html>
