<?php
/** v79.1 diag: диагностика 500 на /polls.php. Включается только по прямой ссылке. */
error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('html_errors', '0');
header('Content-Type: text/plain; charset=utf-8');
echo "=== diag_polls v79.1 ===\n";
echo "PHP " . PHP_VERSION . "\n";

echo "\n== user functions BEFORE require (автопрепенд config.php) ==\n";
foreach (get_defined_functions()['user'] as $f) { echo "  " . $f . "\n"; }

echo "\n== require src/bootstrap.php ==\n";
try {
    require __DIR__ . '/src/bootstrap.php';
    echo "bootstrap OK\n";
} catch (Throwable $e) {
    echo "bootstrap FAIL: " . get_class($e) . ": " . $e->getMessage() . " @ " . $e->getFile() . ":" . $e->getLine() . "\n";
}

$db = null;
echo "\n== poll_db ==\n";
try {
    $db = poll_db();
    echo "db OK, driver=" . $db->getAttribute(PDO::ATTR_DRIVER_NAME) . "\n";
} catch (Throwable $e) {
    echo "db FAIL: " . get_class($e) . ": " . $e->getMessage() . "\n";
}

echo "\n== poll_migrate (v78 enum + v79 questions) ==\n";
try {
    poll_migrate();
    echo "migrate OK (см. /var/log/apache2/error.log на строки [polls])\n";
} catch (Throwable $e) {
    echo "migrate FAIL: " . get_class($e) . ": " . $e->getMessage() . "\n";
}

if ($db) {
    echo "\n== tables poll_% ==\n";
    try {
        foreach ($db->query("SHOW TABLES LIKE 'poll_%'") as $r) {
            echo "  " . array_values($r)[0] . "\n";
        }
    } catch (Throwable $e) { echo "SHOW TABLES FAIL: " . $e->getMessage() . "\n"; }

    foreach (['polls', 'poll_questions', 'poll_options', 'poll_votes', 'poll_voters', 'poll_settings'] as $t) {
        echo "\n== SHOW COLUMNS $t ==\n";
        try {
            foreach ($db->query("SHOW COLUMNS FROM `$t`") as $r) {
                echo "  " . $r['Field'] . " " . $r['Type'] . " null=" . $r['Null'] . " def=" . var_export($r['Default'], true) . "\n";
            }
        } catch (Throwable $e) { echo "  FAIL: " . $e->getMessage() . "\n"; }
    }

    echo "\n== poll_settings rows ==\n";
    try {
        foreach ($db->query("SELECT k, LEFT(value, 60) v FROM poll_settings") as $r) {
            echo "  " . $r['k'] . " = " . $r['v'] . "\n";
        }
    } catch (Throwable $e) { echo "FAIL: " . $e->getMessage() . "\n"; }

    echo "\n== test: SELECT COUNT(*) FROM poll_questions ==\n";
    try {
        $r = poll_q("SELECT COUNT(*) AS c FROM poll_questions")->fetch();
        echo "  poll_questions rows = " . $r['c'] . "\n";
    } catch (Throwable $e) { echo "  FAIL: " . get_class($e) . ": " . $e->getMessage() . "\n"; }

    echo "\n== test: polls rows ==\n";
    try {
        foreach (poll_q("SELECT id, title, poll_type, closed, hidden, show_results FROM polls ORDER BY id")->fetchAll() as $r) {
            echo "  #" . $r['id'] . " [" . $r['poll_type'] . "] closed=" . $r['closed'] . " hidden=" . $r['hidden'] . " sr=" . $r['show_results'] . " — " . mb_substr((string)$r['title'], 0, 60) . "\n";
        }
    } catch (Throwable $e) { echo "  FAIL: " . get_class($e) . ": " . $e->getMessage() . "\n"; }

    echo "\n== test: get_card_options(1) (логика карточки списка) ==\n";
    try {
        if (function_exists('get_card_options')) {
            $co = get_card_options(1);
            echo "  OK: " . json_encode($co, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) . "\n";
        } else {
            echo "  SKIP: get_card_options не определена (polls.php не включён в diag — это норма)\n";
        }
    } catch (Throwable $e) { echo "  FAIL: " . get_class($e) . ": " . $e->getMessage() . " @ " . $e->getFile() . ":" . $e->getLine() . "\n"; }

    echo "\n== test: poll_pending_surveys (колокольчик) ==\n";
    try {
        require_once __DIR__ . '/src/poll-bell.php';
        $u = function_exists('current_user') ? current_user() : (string)($GLOBALS['currentLogin'] ?? 'test');
        $items = poll_pending_surveys($u);
        echo "  OK для '" . $u . "': " . count($items) . " опрос(ов)\n";
        foreach ($items as $it) { echo "    - #" . $it['id'] . " " . $it['title'] . "\n"; }
    } catch (Throwable $e) { echo "  FAIL: " . get_class($e) . ": " . $e->getMessage() . "\n"; }
}

echo "\n=== end ===\n";
