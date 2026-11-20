<?php
session_start();
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../config.php';

function getCachedEmployees() {
    // Основной источник — общий кеш в корне (обновляется кроном ежедневно в 00:00).
    $cacheFile = __DIR__ . '/../../cache/employees.cache';
    // Резерв — старый локальный кеш, если общий недоступен.
    $localCache = __DIR__ . '/cache/employees.cache';
    foreach ([$cacheFile, $localCache] as $cachePath) {
        if (file_exists($cachePath)) {
            $employees = @unserialize((string)file_get_contents($cachePath));
            if (is_array($employees) && count($employees) > 0) {
                return $employees;
            }
        }
    }
    
    // Если кеш отсутствует или повреждён – возвращаем пустой массив
    // (можно также выбросить исключение или залогировать)
    error_log("LDAP cache file not found or invalid: $cacheFile");
    return [];
}
// Константы подключения к базе данных
try {
        $pdo = db('transport_requests');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    } catch (PDOException $e) {
        error_log('baza db: ' . $e->getMessage());
        exit('Ошибка подключения к базе данных');
    }

    // Значения SMTP_HOST/PORT/USER/MAIL_* теперь в config.php.
    // Пароль SMTP берётся из переменной окружения SMTP_PASSWORD:
    define('SMTP_PASS', smtp_password());

// Используем пространство имён
    use PHPMailer\PHPMailer\PHPMailer;
    use PHPMailer\PHPMailer\SMTP;
    use PHPMailer\PHPMailer\Exception;
	require_once __DIR__ . '/../../lib/max_transport_client.php';
	
define('EDIT_PASSWORD', edit_password());

// LDAP-параметры


// Включаем отображение ошибок PHP
ini_set('display_errors', 0);
    error_reporting(E_ALL);

function sendEditNotification($toEmail, $employeeName, $requestData) {
    if (empty($toEmail)) {
        error_log("Не указан email получателя для заявки #{$requestData['id']}");
        return false;
    }

    require_once __DIR__ . '/../../PHPMailer-master/src/Exception.php';
    require_once __DIR__ . '/../../PHPMailer-master/src/PHPMailer.php';
    require_once __DIR__ . '/../../PHPMailer-master/src/SMTP.php';

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USER;
        $mail->Password   = SMTP_PASS;
        $mail->SMTPSecure = SMTP_SECURE;
        $mail->Port       = SMTP_PORT;

        $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);
        $mail->addAddress($toEmail, $employeeName);

        $mail->Subject = "Заявка на автотранспорт №{$requestData['id']} отредактирована";
        $mail->isHTML(true);
        $mail->CharSet = 'UTF-8';

        $body = "<h2>Уважаемый(ая) {$employeeName}!</h2>";
        $body .= "<p>Ваша заявка на автотранспорт была <strong>отредактирована</strong>.</p>";
        $body .= "<table border='0' cellpadding='5'>";
        $body .= "<tr><td><strong>№ заявки:</strong></td><td>{$requestData['id']}</td></tr>";
        $body .= "<tr><td><strong>Дата отправления:</strong></td><td>" . date('d.m.Y', strtotime($requestData['departure_date'])) . "</td></tr>";
        $body .= "<tr><td><strong>Время:</strong></td><td>{$requestData['time']}</td></tr>";
        $body .= "<tr><td><strong>Продолжительность:</strong></td><td>{$requestData['duration']} ч.</td></tr>";
        $body .= "<tr><td><strong>Назначенный автомобиль:</strong></td><td>" . ($requestData['vehicle'] ?: 'не назначен') . "</td></tr>";
        $body .= "<tr><td><strong>Организация:</strong></td><td>{$requestData['organization']}</td></tr>";
        $body .= "<tr><td><strong>Адрес:</strong></td><td>{$requestData['address']}</td></tr>";
        $body .= "</table>";
        $body .= "<p>Если у вас есть что то изменилось, свяжитесь с ответсвенным лицом (Артищев Ю.В.).</p>";
        $body .= "<p><small>Это автоматическое уведомление, не отвечайте на него.</small></p>";

        $mail->Body = $body;
        $mail->AltBody = strip_tags($body);

        return $mail->send();
    } catch (Exception $e) {
        error_log("Ошибка отправки письма для заявки #{$requestData['id']}: " . $mail->ErrorInfo);
        return false;
    }
}
function sendMaxActivationMail(
    string $toEmail,
    string $employeeName,
    string $activationUrl
): bool {
    if (
        !filter_var($toEmail, FILTER_VALIDATE_EMAIL) ||
        $activationUrl === ''
    ) {
        return false;
    }

    require_once __DIR__ . '/../../PHPMailer-master/src/Exception.php';
    require_once __DIR__ . '/../../PHPMailer-master/src/PHPMailer.php';
    require_once __DIR__ . '/../../PHPMailer-master/src/SMTP.php';

    $safeName = htmlspecialchars(
        $employeeName,
        ENT_QUOTES,
        'UTF-8'
    );

    $safeUrl = htmlspecialchars(
        $activationUrl,
        ENT_QUOTES,
        'UTF-8'
    );

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->SMTPAuth = true;
        $mail->Username = SMTP_USER;
        $mail->Password = SMTP_PASS;
        $mail->SMTPSecure = SMTP_SECURE;
        $mail->Port = SMTP_PORT;

        $mail->CharSet = 'UTF-8';
        $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);
        $mail->addAddress($toEmail, $employeeName);

        $mail->Subject =
            'Подключение уведомлений о транспорте в MAX';

        $mail->isHTML(true);

        $mail->Body = <<<HTML
<h2>Уважаемый(ая) {$safeName}!</h2>

<p>
    Для подключения дополнительных уведомлений о назначении
    служебного транспорта нажмите кнопку:
</p>

<p style="margin: 24px 0;">
    <a href="{$safeUrl}"
       style="
           display:inline-block;
           padding:12px 20px;
           background:#9B6BC3;
           color:#ffffff;
           text-decoration:none;
           border-radius:8px;
       ">
        Подключить уведомления в MAX
    </a>
</p>

<p>
    Ссылка является одноразовой и действует ограниченное время.
</p>

<p>
    Уведомления в MAX являются дополнительными.
    Основная информация продолжит поступать на корпоративную
    почту и отображаться на сайте.
</p>

<p>
    Если вы не запрашивали подключение, просто проигнорируйте
    это письмо.
</p>

<p>
    <small>Это автоматическое сообщение.</small>
</p>
HTML;

        $mail->AltBody =
            "Для подключения уведомлений в MAX откройте ссылку:\n\n" .
            $activationUrl .
            "\n\nСсылка одноразовая и действует ограниченное время.";

        return $mail->send();
    } catch (\Throwable $error) {
        error_log(
            'Ошибка отправки ссылки MAX на ' .
            $toEmail .
            ': ' .
            $error->getMessage()
        );

        return false;
    }
}


// Соединяемся с базой данных
try {
        // Получаем список сотрудников из LDAP (с кешированием в сессии)
		if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(
        random_bytes(32)
    );
}




    // Получаем сотрудников из файлового кеша (или LDAP, если кеш устарел)
$employees = getCachedEmployees();

// Опционально: сохраняем в сессию для ещё более быстрого доступа в текущей сессии
$_SESSION['employees'] = $employees;
$_SESSION['employees_time'] = time();
	

/*
 * Создание ссылки подключения MAX.
 *
 * Ссылка не возвращается пользователю напрямую.
 * Она отправляется на email, полученный из LDAP.
 */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['connect_max'])
) {
    header('Content-Type: application/json; charset=UTF-8');

    try {
        $csrfToken = (string)(
            $_POST['csrf_token'] ?? ''
        );

        $sessionToken = (string)(
            $_SESSION['csrf_token'] ?? ''
        );

        if (
            $csrfToken === '' ||
            $sessionToken === '' ||
            !hash_equals($sessionToken, $csrfToken)
        ) {
            http_response_code(403);

            echo json_encode(
                [
                    'ok' => false,
                    'message' => 'Недействительный запрос.'
                ],
                JSON_UNESCAPED_UNICODE
            );

            exit;
        }

        $employeeName = trim(
            (string)($_POST['employee_name'] ?? '')
        );

        if ($employeeName === '') {
            throw new RuntimeException(
                'Сначала выберите сотрудника.'
            );
        }

        /*
         * Email из браузера не принимаем.
         * Ищем его только в серверном списке LDAP.
         */
        $selectedEmployee = null;

        foreach ($employees as $employee) {
            if (
                isset(
                    $employee['full_name'],
                    $employee['email']
                ) &&
                hash_equals(
                    (string)$employee['full_name'],
                    $employeeName
                )
            ) {
                $selectedEmployee = $employee;
                break;
            }
        }

        if ($selectedEmployee === null) {
            throw new RuntimeException(
                'Сотрудник не найден в LDAP.'
            );
        }

        $employeeEmail = strtolower(
            trim((string)$selectedEmployee['email'])
        );

        if (
            !filter_var(
                $employeeEmail,
                FILTER_VALIDATE_EMAIL
            )
        ) {
            throw new RuntimeException(
                'У сотрудника отсутствует корпоративный email.'
            );
        }

        /*
         * Ограничение: не чаще одного письма в минуту
         * для одного сотрудника в текущей сессии.
         */
        $rateLimitKey = hash(
            'sha256',
            $employeeEmail
        );

        $lastRequestTime = (int)(
            $_SESSION['max_link_requests'][$rateLimitKey]
            ?? 0
        );

        if (time() - $lastRequestTime < 60) {
            http_response_code(429);

            echo json_encode(
                [
                    'ok' => false,
                    'message' =>
                        'Ссылка уже запрашивалась. ' .
                        'Повторите попытку через минуту.'
                ],
                JSON_UNESCAPED_UNICODE
            );

            exit;
        }

        $maxResult = maxTransportCreateLink(
            $employeeEmail
        );

        if (!$maxResult['ok']) {
            throw new RuntimeException(
                'Внешний сервис MAX временно недоступен.'
            );
        }

        $activationUrl = trim(
            (string)(
                $maxResult['data']['url']
                ?? ''
            )
        );

        if (
              $activationUrl === '' ||
              strpos(
                  strtolower($activationUrl),
                  'https://'
              ) !== 0
          ) {
              throw new RuntimeException(
                  'Сервис MAX не вернул корректную ссылку.'
              );
          }
          
        $mailSent = sendMaxActivationMail(
            $employeeEmail,
            (string)$selectedEmployee['full_name'],
            $activationUrl
        );

        if (!$mailSent) {
            throw new RuntimeException(
                'Не удалось отправить письмо.'
            );
        }

        $_SESSION['max_link_requests'][$rateLimitKey] =
            time();

        echo json_encode(
            [
                'ok' => true,
                'message' =>
                    'Ссылка подключения отправлена ' .
                    'на корпоративную почту сотрудника.'
            ],
            JSON_UNESCAPED_UNICODE
        );
    } catch (\Throwable $error) {
        error_log(
            'Ошибка подключения MAX: ' .
            $error->getMessage()
        );

        http_response_code(500);

        echo json_encode(
            [
                'ok' => false,
                'message' =>
                    'Не удалось создать ссылку. ' .
                    'Основная работа заявок не нарушена.'
            ],
            JSON_UNESCAPED_UNICODE
        );
    }

    exit;
}

    // Обработка добавления новой заявки
    if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    !isset($_GET['edit']) &&
    !isset($_GET['delete']) &&
    !isset($_POST['connect_max'])
) {

        $date_entered = date('Y-m-d H:i:s');
        $departure_date = $_POST['departure_date'];
        $time = $_POST['time'];
        $duration = $_POST['duration'];
        $employee_name = $_POST['employee_name'];
        $organization = $_POST['organization'];
        $address = $_POST['address'];

        // Находим email выбранного сотрудника
        $email = '';
        foreach ($employees as $emp) {
            if ($emp['full_name'] === $employee_name) {
                $email = $emp['email'];
                break;
            }
        }

        $stmt = $pdo->prepare("INSERT INTO transport_requests
            (date_entered, departure_date, time, duration, employee_name, organization, address, email)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$date_entered, $departure_date, $time, $duration, $employee_name, $organization, $address, $email]);
        
        $_SESSION['success_message'] = "Заявка успешно добавлена!";
        header("Location: /page/zhurnaly/zhurnaly-zayavok-na-transport.php");
        exit();
    }

    // Обработка редактирования заявки
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['edit'])
) {
    $edit_id = (int)$_POST['edit'];
    $input_password = (string)($_POST['edit_password'] ?? '');

    /*
     * Неверный пароль:
     * ничего не сохраняем и возвращаемся
     * на страницу редактирования этой же заявки.
     */
    if ($input_password !== EDIT_PASSWORD) {
        $_SESSION['error_message'] =
            'Неверный пароль. Изменения не сохранены.';

        header(
            'Location: /page/zhurnaly/zhurnaly-zayavok-na-transport.php?edit=' .
            urlencode((string)$edit_id)
        );
        exit;
    }

    if (
        !isset($_POST['vehicle']) ||
        trim((string)$_POST['vehicle']) === ''
    ) {
        $_SESSION['error_message'] =
            'Автомобиль не выбран. Изменения не сохранены.';

        header(
            'Location: /page/zhurnaly/zhurnaly-zayavok-na-transport.php?edit=' .
            urlencode((string)$edit_id)
        );
        exit;
    }

    $employee_name = trim(
        (string)($_POST['employee_name'] ?? '')
    );

    $email = '';

    foreach ($employees as $emp) {
        if (
            isset($emp['full_name']) &&
            $emp['full_name'] === $employee_name
        ) {
            $email = strtolower(
                trim((string)($emp['email'] ?? ''))
            );
            break;
        }
    }

    if ($employee_name === '' || $email === '') {
        $_SESSION['error_message'] =
            'Не удалось определить сотрудника. ' .
            'Изменения не сохранены.';

        header(
            'Location: /page/zhurnaly/zhurnaly-zayavok-na-transport.php?edit=' .
            urlencode((string)$edit_id)
        );
        exit;
    }

    $vehicle = trim((string)$_POST['vehicle']);

    // Сохраняем прежнее назначение для проверки изменений
    $previousStmt = $pdo->prepare(
        "SELECT vehicle, email
         FROM transport_requests
         WHERE id = ?"
    );
    $previousStmt->execute([$edit_id]);
    $previousRequest = $previousStmt->fetch(PDO::FETCH_ASSOC);

    $assignmentChanged =
        $previousRequest !== false &&
        (
            trim((string)($previousRequest['vehicle'] ?? '')) !== $vehicle ||
            strtolower(trim((string)($previousRequest['email'] ?? ''))) !== $email
        );

    $stmt = $pdo->prepare(
        "UPDATE transport_requests
         SET vehicle = ?,
             employee_name = ?,
             email = ?
         WHERE id = ?"
    );

    $stmt->execute([
        $vehicle,
        $employee_name,
        $email,
        $edit_id
    ]);

    // Получаем обновлённую заявку
    $stmt = $pdo->prepare(
        "SELECT *
         FROM transport_requests
         WHERE id = ?"
    );

    $stmt->execute([$edit_id]);

    $updatedRequest = $stmt->fetch(
        PDO::FETCH_ASSOC
    );

    // Отправляем письмо
    if (
        $updatedRequest &&
        !empty($updatedRequest['email'])
    ) {
        sendEditNotification(
            $updatedRequest['email'],
            $updatedRequest['employee_name'],
            $updatedRequest
        );
    }

    // Уведомление MAX при изменении назначения
    if (
        $assignmentChanged &&
        $updatedRequest &&
        !empty($updatedRequest['email'])
    ) {
        try {
            $maxResult = maxTransportNotify(
                (string)$updatedRequest['email'],
                [
                    'request_id' => (string)$edit_id,
                    'vehicle' => (string)$updatedRequest['vehicle'],
                    'date' => date(
                        'd.m.Y',
                        strtotime((string)$updatedRequest['departure_date'])
                    ),
                    'time' => substr((string)$updatedRequest['time'], 0, 5),
                    'address' => (string)$updatedRequest['address'],
                ]
            );

            if (empty($maxResult['ok'])) {
                error_log(
                    'MAX: уведомление по заявке №' . $edit_id .
                    ' не отправлено; HTTP=' .
                    (string)($maxResult['http'] ?? 0) .
                    '; ошибка=' .
                    (string)($maxResult['error'] ?? 'unknown')
                );
            }
        } catch (\Throwable $error) {
            error_log(
                'MAX: исключение при уведомлении по заявке №' .
                $edit_id . ': ' . $error->getMessage()
            );
        }
    }

    /*
     * Успешное сохранение.
     */
    $_SESSION['success_message'] =
        'Изменения успешно сохранены!';

    header('Location: /page/zhurnaly/zhurnaly-zayavok-na-transport.php');
    exit;
}
// ---------------------------------
     // Обработка удаления заявки
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_GET['delete'])
) {
    $delete_id = (int)($_GET['delete'] ?? 0);
    $input_password = (string)($_POST['delete_password'] ?? '');

    // Неверный пароль
    if ($input_password !== EDIT_PASSWORD) {
        $_SESSION['error_message'] =
            'Неверный пароль. Заявка не удалена.';

        header('Location: /page/zhurnaly/zhurnaly-zayavok-na-transport.php');
        exit;
    }

    // Проверяем, существует ли заявка
    $stmt = $pdo->prepare(
        "SELECT id
         FROM transport_requests
         WHERE id = ?"
    );
    $stmt->execute([$delete_id]);

    if (!$stmt->fetchColumn()) {
        $_SESSION['error_message'] =
            'Заявка не найдена. Удаление не выполнено.';

        header('Location: /page/zhurnaly/zhurnaly-zayavok-na-transport.php');
        exit;
    }

    // Удаляем заявку
    $stmt = $pdo->prepare(
        "DELETE FROM transport_requests
         WHERE id = ?"
    );
    $stmt->execute([$delete_id]);

    $_SESSION['success_message'] =
        'Заявка успешно удалена!';

    header('Location: /page/zhurnaly/zhurnaly-zayavok-na-transport.php');
    exit;
}


    // ------------------------------------------------------------------
// ФИЛЬТРАЦИЯ И ПАГИНАЦИЯ
// ------------------------------------------------------------------

$whereClause = '';
$params = [];

// Фильтр по диапазону дат
if (isset($_GET['date_from']) && !empty($_GET['date_from']) && isset($_GET['date_to']) && !empty($_GET['date_to'])) {
    $whereClause .= " AND departure_date BETWEEN :date_from AND :date_to";
    $params[':date_from'] = $_GET['date_from'];
    $params[':date_to'] = $_GET['date_to'];
}

// Фильтр по дням
$date_filter = $_GET['date_filter'] ?? null;
if ($date_filter === 'yesterday') {
    $yesterday = (new DateTime())->modify('-1 day')->format('Y-m-d');
    $whereClause .= " AND departure_date = :yesterday";
    $params[':yesterday'] = $yesterday;
} elseif ($date_filter === 'today') {
    $today = (new DateTime())->format('Y-m-d');
    $whereClause .= " AND departure_date = :today";
    $params[':today'] = $today;
} elseif ($date_filter === 'tomorrow') {
    $tomorrow = (new DateTime())->modify('+1 day')->format('Y-m-d');
    $whereClause .= " AND departure_date = :tomorrow";
    $params[':tomorrow'] = $tomorrow;
}

// Фильтр по рабочим неделям
$work_week_filter = $_GET['work_week_filter'] ?? null;
if ($work_week_filter === 'last_work_week') {
    $monday = (new DateTime())->modify('last monday')->modify('-7 days');
    $friday = clone $monday;
    $friday->modify('+4 days');
    $whereClause .= " AND departure_date BETWEEN :monday_last AND :friday_last";
    $params[':monday_last'] = $monday->format('Y-m-d');
    $params[':friday_last'] = $friday->format('Y-m-d');
} elseif ($work_week_filter === 'current_work_week') {
    $monday = (new DateTime())->modify('this week monday');
    $friday = clone $monday;
    $friday->modify('+4 days');
    $whereClause .= " AND departure_date BETWEEN :monday_cur AND :friday_cur";
    $params[':monday_cur'] = $monday->format('Y-m-d');
    $params[':friday_cur'] = $friday->format('Y-m-d');
} elseif ($work_week_filter === 'next_work_week') {
    $monday = (new DateTime())->modify('next week monday');
    $friday = clone $monday;
    $friday->modify('+4 days');
    $whereClause .= " AND departure_date BETWEEN :monday_next AND :friday_next";
    $params[':monday_next'] = $monday->format('Y-m-d');
    $params[':friday_next'] = $friday->format('Y-m-d');
}

// Подсчёт общего количества записей (для пагинации)
$countSql = "SELECT COUNT(*) FROM transport_requests WHERE 1=1 $whereClause";
$countStmt = $pdo->prepare($countSql);


foreach ($params as $key => $value) {
    $countStmt->bindValue($key, $value);
}
$countStmt->execute();
$total = (int)$countStmt->fetchColumn();

// Пагинация
$perPage = 100;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $perPage;
$totalPages = ceil($total / $perPage);

// Функция для пагинации
function getPaginationPages($currentPage, $totalPages, $neighbors = 2) {
    $pages = [];
    
    if ($totalPages <= ($neighbors * 2) + 5) {
        for ($i = 1; $i <= $totalPages; $i++) {
            $pages[] = $i;
        }
        return $pages;
    }
    
    // Слева от текущей страницы
    $pages[] = 1; 
    $leftStart = max(2, $currentPage - $neighbors);
    $leftEnd = min($currentPage - 1, $totalPages - 1);   
    if ($leftStart > 2) {
        $pages[] = '...';
    }
    for ($i = $leftStart; $i <= $leftEnd; $i++) {
        $pages[] = $i;
    }
    
    if ($currentPage > 1 && $currentPage < $totalPages) {
        $pages[] = $currentPage;
    }
    
    // Справа от текущей страницы
    $rightStart = max($currentPage + 1, 2);
    $rightEnd = min($currentPage + $neighbors, $totalPages - 1); 
    for ($i = $rightStart; $i <= $rightEnd; $i++) {
        $pages[] = $i;
    }
    if ($rightEnd < $totalPages - 1) {
        $pages[] = '...';}
    
    if ($totalPages > 1) {
        $pages[] = $totalPages;
    }
    
    return array_unique($pages);
}
$paginationPages = getPaginationPages($page, $totalPages, 2);


// Формируем ORDER BY
$order_parts = [];
if (in_array($date_filter, ['yesterday', 'today', 'tomorrow'])) {
    $order_parts[] = "time ASC";
} elseif (in_array($work_week_filter, ['last_work_week', 'current_work_week', 'next_work_week'])) {
    $order_parts[] = "departure_date ASC";
    $order_parts[] = "time ASC";
} else {
    $sort_by = $_GET['sort_by'] ?? 'date_entered';
    $sort_dir = $_GET['sort_dir'] ?? 'desc';
    $allowed_columns = ['date_entered', 'departure_date', 'time', 'duration', 'employee_name', 'email', 'organization', 'address', 'vehicle'];
    if (!in_array($sort_by, $allowed_columns)) {
        $sort_by = 'date_entered';
    }
    if ($sort_dir !== 'asc' && $sort_dir !== 'desc') {
        $sort_dir = 'asc';
    }
    $order_parts[] = "$sort_by $sort_dir";
}
$orderBy = !empty($order_parts) ? " ORDER BY " . implode(", ", $order_parts) : "";

// Основной запрос с LIMIT и OFFSET
$sql = "SELECT * FROM transport_requests WHERE 1=1 $whereClause $orderBy LIMIT :limit OFFSET :offset";
$stmt = $pdo->prepare($sql);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();


$requests = $stmt->fetchAll(PDO::FETCH_ASSOC);


$edit_mode = false;
$edit_request = null;
if (isset($_GET['edit'])) {
    $edit_id = (int) $_GET['edit'];
    $stmt = $pdo->prepare("SELECT * FROM transport_requests WHERE id = ?");
    $stmt->execute([$edit_id]);
    $edit_request = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$edit_request) {
        die("<div class='error'>Заявка с таким ID не существует</div>");
    }
    $edit_mode = true;
}
} catch (PDOException $e) {
    exit('Ошибка подключения к базе данных: ' . $e->getMessage());
} catch (Exception $e) {
    $employees = [];
    echo '<div class="error">LDAP Error: ' . htmlspecialchars($e->getMessage()) . '</div>';
    error_log('LDAP Error: ' . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Заявки на автотранспорт | База знаний</title>
    <?php include __DIR__ . '/../../head_end.php'; ?>
    
    <style>
      #edit-card {
      display: <?= $edit_mode ? 'block' : 'none' ?>;
      }
    </style>
</head>
<body>

<div class="noise"></div>
<div class="glow-orb orb-1"></div>
<div class="glow-orb orb-2"></div>

<?php include __DIR__ . '/../../header.php'; ?>

<div class="transport-container">
    <div class="page-header">
    <h1>
        <i class="fas fa-truck icon-accent"></i> Заявки на автотранспорт </h1>
        <p>Создание, просмотр и управление заявками на использование служебного транспорта</p>
    </div>

    <!-- Кнопки управления -->
    <div class="btn-center">
        <a href="zhurnaly-zayavok-na-transport.php" class="action-btn reset"><i class="fas fa-undo"></i> Сбросить фильтры</a>
        <button class="action-btn" onclick="toggleForm()"><i class="fas fa-plus"></i> Создать заявку</button>
    </div>

    <!-- Фильтры -->
    <div class="filter-buttons">
        <a href="?date_filter=yesterday&page=1" class="filter-btn">Вчера</a>
<a href="?date_filter=today&page=1" class="filter-btn">Сегодня</a>
<a href="?date_filter=tomorrow&page=1" class="filter-btn">Завтра</a>
<a href="?work_week_filter=last_work_week&page=1" class="filter-btn">Прошлая неделя</a>
<a href="?work_week_filter=current_work_week&page=1" class="filter-btn">Текущая неделя</a>
<a href="?work_week_filter=next_work_week&page=1" class="filter-btn">Следующая неделя</a>
        <!-- Фильтр по диапазону дат -->
        <div class="filter-range">
            <label for="date_from">с:</label>
            <input type="date" id="date_from" value="<?= htmlspecialchars($_GET['date_from'] ?? '') ?>">
            <label for="date_to">по:</label>
            <input type="date" id="date_to" value="<?= htmlspecialchars($_GET['date_to'] ?? '') ?>">
            <button onclick="applyDateRange()" class="filter-btn" style="cursor:pointer;">Применить</button>
            <?php if (isset($_GET['date_from']) || isset($_GET['date_to'])): ?>
                <a href="zhurnaly-zayavok-na-transport.php" class="filter-btn" style="background:rgba(239,68,68,0.2); border-color:rgba(239,68,68,0.3); color:#ef4444;">Сбросить</a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Карточка создания заявки -->
    <div class="transport-card" id="request-card" style="display: none;">
    <h3 class="card-title"> <i class="fas fa-pen icon-accent"></i> Новая заявка</h3>
        <form id="request-form" method="POST">
            <div class="form-row">
                <div class="form-group">
                    <label>Дата отправления:</label>
                    <input type="date" name="departure_date" required>
                </div>
                <div class="form-group">
                    <label>Время:</label>
                    <input type="time" name="time" required>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Продолжительность (часы):</label>
                    <input type="number" name="duration" min="1" required>
                </div>
                <div class="form-group">
                    <label>ФИО сотрудника:</label>
                   <select name="employee_name" required>
                    <option value="">Выберите сотрудника</option>
                
                    <?php foreach ($employees as $emp): ?>
                
                        <?php
                        $isCurrentUser = false;
                
                        if (
                            !empty($emp['login']) &&
                            !empty($currentUser['login'])
                        ) {
                            $isCurrentUser =
                                mb_strtolower(trim($emp['login']), 'UTF-8') ===
                                mb_strtolower(trim($currentUser['login']), 'UTF-8');
                        }
                        ?>
                
                        <option
                            value="<?= htmlspecialchars(
                                $emp['full_name'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>"
                            <?= $isCurrentUser ? 'selected' : '' ?>
                        >
                            <?= htmlspecialchars(
                                $emp['full_name'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </option>
                
                    <?php endforeach; ?>
                </select>
					<button
    type="button"
    id="max-connect-button"
    class="action-btn max-connect-button"
    onclick="connectMaxNotifications()"
>		
    <i class="fa-solid fa-paper-plane"></i>
    Подключить уведомления в MAX
</button>

<div
    id="max-connect-result"
    class="max-connect-result"
    aria-live="polite"
></div>

<p class="max-connect-description">
    Подключение необязательно. Одноразовая ссылка будет
    отправлена на корпоративную почту выбранного сотрудника.
</p>

                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Организация:</label>
                    <input type="text" name="organization" required>
                </div>
                <div class="form-group">
                    <label>Адрес:</label>
                    <textarea name="address" rows="3" required></textarea>
                </div>
            </div>
            <button type="submit" class="action-btn"><i class="fas fa-save"></i> Добавить заявку</button>
        </form>
    </div>

    <!-- Карточка редактирования -->
    <div class="transport-card" id="edit-card">
        <h3 style="color:#fff; margin-bottom:16px;"><i class="fas fa-edit" style="color:#B088D9;"></i>
            Редактирование заявки #<?= htmlspecialchars($edit_request['id'] ?? '') ?>
        </h3>
        <?php if ($edit_mode && $edit_request): ?>
            <form method="POST" action="zhurnaly-zayavok-na-transport.php?edit=<?= htmlspecialchars($edit_request['id']) ?>&<?= htmlspecialchars($_SERVER['QUERY_STRING']) ?>">
                <input type="hidden" name="edit" value="<?= htmlspecialchars($edit_request['id']) ?>">
                <div class="form-group">
                    <label>Пароль для редактирования:</label>
                    <input type="password" name="edit_password" required autocomplete="current-password">
                </div>
                <div class="form-group">
                    <label>Автомобиль:</label>
                    <select name="vehicle" required>
                        <option value="">Выберите автомобиль</option>
                        <?php
                        $stmt = $pdo->query("SELECT * FROM vehicles ORDER BY name");
                        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                            $selected = ($edit_request['vehicle'] === $row['name']) ? 'selected' : '';
                            echo "<option value='" . htmlspecialchars($row['name']) . "' $selected>" . htmlspecialchars($row['name']) . "</option>";
                        }
                        ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>ФИО сотрудника:</label>
                    <select name="employee_name" required>
                        <option value="">Выберите сотрудника</option>
                        <?php foreach ($employees as $emp): ?>
                            <option value="<?= htmlspecialchars($emp['full_name']) ?>" <?= ($edit_request['employee_name'] === $emp['full_name']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($emp['full_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="action-btn"><i class="fas fa-save"></i> Сохранить изменения</button>
            </form>
        <?php endif; ?>
    </div>

    <!-- Таблица заявок -->
    <div class="transport-card">
        <div style="overflow-x: auto;">
            <table class="transport-table">
                <thead>
                    <tr>
                        <th onclick="sortTable('date_entered')">Дата внесения <?= (isset($sort_by) && $sort_by === 'date_entered') ? ($sort_dir === 'asc' ? '↑' : '↓') : '' ?></th>
                        <th onclick="sortTable('departure_date')">Дата отправления <?= (isset($sort_by) && $sort_by === 'departure_date') ? ($sort_dir === 'asc' ? '↑' : '↓') : '' ?></th>
                        <th onclick="sortTable('time')">Время <?= (isset($sort_by) && $sort_by === 'time') ? ($sort_dir === 'asc' ? '↑' : '↓') : '' ?></th>
                        <th onclick="sortTable('duration')">Продолжительность <?= (isset($sort_by) && $sort_by === 'duration') ? ($sort_dir === 'asc' ? '↑' : '↓') : '' ?></th>
                        <th onclick="sortTable('employee_name')">ФИО <?= (isset($sort_by) && $sort_by === 'employee_name') ? ($sort_dir === 'asc' ? '↑' : '↓') : '' ?></th>
                        
                        <th onclick="sortTable('organization')">Организация <?= (isset($sort_by) && $sort_by === 'organization') ? ($sort_dir === 'asc' ? '↑' : '↓') : '' ?></th>
                        <th onclick="sortTable('address')">Адрес <?= (isset($sort_by) && $sort_by === 'address') ? ($sort_dir === 'asc' ? '↑' : '↓') : '' ?></th>
                        <th onclick="sortTable('vehicle')">Автомобиль <?= (isset($sort_by) && $sort_by === 'vehicle') ? ($sort_dir === 'asc' ? '↑' : '↓') : '' ?></th>
                        <th>Действия</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($requests) === 0): ?>
                        <tr class="empty-row"><td colspan="10">Нет данных для отображения</td></tr>
                    <?php else: ?>
                        <?php foreach ($requests as $request): ?>
                            <tr>
                                <td><?= !empty($request['date_entered']) ? htmlspecialchars((new DateTime($request['date_entered']))->format('d.m.Y')) : '' ?></td>
                                <td><?= !empty($request['departure_date']) ? htmlspecialchars((new DateTime($request['departure_date']))->format('d.m.Y')) : '' ?></td>
                                <td><?= htmlspecialchars($request['time']) ?></td>
                                <td><?= htmlspecialchars($request['duration']) ?> ч.</td>
                                <td><?= htmlspecialchars($request['employee_name']) ?></td>
                                
                                <td><?= htmlspecialchars($request['organization']) ?></td>
                                <td><?= htmlspecialchars($request['address']) ?></td>
                                <td><?= htmlspecialchars($request['vehicle']) ?></td>
                                <td>
                                    <a href="javascript:void(0);" onclick="loadEditForm(<?= $request['id'] ?>)" class="btn-edit"><i class="fas fa-edit"></i></a>
                                    <button onclick="confirmDelete(<?= $request['id'] ?>)" class="btn-delete"><i class="fas fa-trash"></i></button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
      <?php if ($totalPages > 1): ?>
                    <div class="pagination">
                    <!-- назад -->
                    <?php if ($page > 1): ?>
                        <?php
                            $query = array_merge($_GET, ['page' => $page - 1]);
                            $query = array_filter($query, function($v) { return $v !== '' && $v !== null; });
                            $url = '?' . http_build_query($query);
                        ?>
                        <a href="<?= $url ?>" class="pagination-link nav">&laquo;</a>
                    <?php endif; ?>
                
                    <?php foreach ($paginationPages as $p): ?>
                        <?php if ($p === '...'): ?>
                            <span class="pagination-dots">…</span>
                        <?php else: ?>
                            <?php
                                $active = ($p == $page) ? 'active' : '';
                                $query = array_merge($_GET, ['page' => $p]);
                                $query = array_filter($query, function($v) { return $v !== '' && $v !== null; });
                                $url = '?' . http_build_query($query);
                            ?>
                            <a href="<?= $url ?>" class="pagination-link <?= $active ?>">
                                <?= $p ?>
                            </a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                        
                    <!-- вперед -->
                    <?php if ($page < $totalPages): ?>
                        <?php
                            $query = array_merge($_GET, ['page' => $page + 1]);
                            $query = array_filter($query, function($v) { return $v !== '' && $v !== null; });
                            $url = '?' . http_build_query($query);
                        ?>
                        <a href="<?= $url ?>" class="pagination-link nav">&raquo;</a>
                    <?php endif; ?>
                    
                        
            </div>
            <?php endif; ?>
            
        </div>
    </div>

    <!-- Модальное окно для удаления -->
    <div class="modal-overlay" id="deleteModal">
        <div class="modal-box">
            <h3><i class="fas fa-trash" style="color:#ef4444; margin-right:10px;"></i>Удаление заявки</h3>
            <p>Введите пароль для удаления заявки:</p>
            <form method="POST" id="deleteForm">
                <input type="password" name="delete_password" placeholder="Введите пароль" required autocomplete="current-password">
                <div class="modal-buttons">
                    <button type="button" class="cancel" onclick="closeDeleteModal()">Отмена</button>
                    <button type="submit" class="submit" style="background:#ef4444;">Удалить</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../footer.php'; ?>

<?php if (isset($_SESSION['success_message'])): ?>
      <div id="notification" class="notification">
          <i class="fas fa-check-circle"></i>
          <?= htmlspecialchars($_SESSION['success_message']) ?>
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

<script>
    function toggleForm() {
    const card = document.getElementById('request-card');
    card.style.display = card.style.display === 'none' ? 'block' : 'none';
} 
    function loadEditForm(id) {
    const currentParams = window.location.search;
    // убираем первый символ '?', если он есть, и добавляем через '&'
    const params = currentParams.startsWith('?') ? currentParams.substring(1) : currentParams;
    window.location.href = `/page/zhurnaly/zhurnaly-zayavok-na-transport.php?edit=${id}${params ? '&' + params : ''}`;
}
    function sortTable(column) {
    const url = new URL(window.location.href);
    // Если текущая сортировка по этому столбцу — меняем направление, иначе asc
    let dir = url.searchParams.get('sort_by') === column && url.searchParams.get('sort_dir') === 'asc' ? 'desc' : 'asc';
    url.searchParams.set('sort_by', column);
    url.searchParams.set('sort_dir', dir);
    url.searchParams.set('page', '1'); // сбрасываем на первую страницу при сортировке
    window.location.href = url.toString();
}
    function applyDateRange() {
    const from = document.getElementById('date_from').value;
    const to = document.getElementById('date_to').value;
    if (from && to) {
        window.location.href = `?date_from=${from}&date_to=${to}&page=1`;
    }
}
    let deleteId = null;
    function confirmDelete(id) {
        deleteId = id;
        const modal = document.getElementById('deleteModal');
        modal.classList.add('active');
        document.getElementById('deleteForm').action = `/page/zhurnaly/zhurnaly-zayavok-na-transport.php?delete=${id}`;
    }
    function closeDeleteModal() {
        document.getElementById('deleteModal').classList.remove('active');
        deleteId = null;
    }
    document.getElementById('deleteModal')?.addEventListener('click', function(e) {
        if (e.target === this) closeDeleteModal();
    });
	async function connectMaxNotifications() {
    const form = document.getElementById('request-form');
    const employeeSelect = form.querySelector(
        'select[name="employee_name"]'
    );

    const button = document.getElementById(
        'max-connect-button'
    );

    const resultBox = document.getElementById(
        'max-connect-result'
    );

    const employeeName = employeeSelect.value;

    resultBox.className = 'max-connect-result';
    resultBox.textContent = '';

    if (!employeeName) {
        resultBox.classList.add('error');
        resultBox.textContent =
            'Сначала выберите сотрудника.';

        return;
    }

    button.disabled = true;

    const originalText = button.innerHTML;

    button.innerHTML =
        '<i class="fa-solid fa-spinner fa-spin"></i> ' +
        'Отправка...';

    try {
        const requestBody = new URLSearchParams();

        requestBody.set('connect_max', '1');
        requestBody.set(
            'employee_name',
            employeeName
        );

        requestBody.set(
            'csrf_token',
            <?= json_encode(
                $_SESSION['csrf_token'],
                JSON_UNESCAPED_UNICODE |
                JSON_UNESCAPED_SLASHES
            ) ?>
        );

        const response = await fetch('zhurnaly-zayavok-na-transport.php', {
            method: 'POST',

            headers: {
                'Content-Type':
                    'application/x-www-form-urlencoded; charset=UTF-8'
            },

            credentials: 'same-origin',
            body: requestBody.toString()
        });

        let data;

        try {
            data = await response.json();
        } catch {
            throw new Error(
                'Сервер вернул некорректный ответ.'
            );
        }

        resultBox.classList.add(
            data.ok ? 'success' : 'error'
        );

        resultBox.textContent =
            data.message ||
            'Не удалось выполнить операцию.';
    } catch (error) {
        resultBox.classList.add('error');

        resultBox.textContent =
            'Не удалось связаться с сервером.';
    } finally {
        button.disabled = false;
        button.innerHTML = originalText;
    }
    }
    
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

</body>
</html>