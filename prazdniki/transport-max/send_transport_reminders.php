<?php

declare(strict_types=1);

date_default_timezone_set('Asia/Krasnoyarsk');

require_once '/var/www/html/lib/max_transport_client.php';

const DATABASE_CONFIG ='/var/www/html/prazdniki/transport-max/database.ini';

const LOCK_FILE =
    '/run/lock/transport-max-reminders.lock';

/*
 * Режим проверки:
 * php send_transport_reminders.php --dry-run
 *
 * В этом режиме сообщения не отправляются,
 * база данных не изменяется.
 */
$dryRun = in_array('--dry-run', $argv, true);

/*
 * Не допускаем одновременный запуск двух копий.
 */
$lockHandle = fopen(LOCK_FILE, 'c');

if ($lockHandle === false) {
    fwrite(
        STDERR,
        "Не удалось открыть файл блокировки\n"
    );

    exit(1);
}

if (!flock($lockHandle, LOCK_EX | LOCK_NB)) {
    echo "Другая копия скрипта уже работает\n";
    exit(0);
}

try {
    $config = parse_ini_file(
        DATABASE_CONFIG,
        false,
        INI_SCANNER_RAW
    );

    if (!is_array($config)) {
        throw new RuntimeException(
            'Не удалось прочитать конфигурацию базы данных'
        );
    }

    foreach (
        ['host', 'database', 'username', 'password']
        as $requiredField
    ) {
        if (
            !isset($config[$requiredField]) ||
            trim((string)$config[$requiredField]) === ''
        ) {
            throw new RuntimeException(
                'В database.ini отсутствует параметр: ' .
                $requiredField
            );
        }
    }

    $dsn =
        'mysql:host=' .
        $config['host'] .
        ';dbname=' .
        $config['database'] .
        ';charset=utf8mb4';

    $pdo = new PDO(
        $dsn,
        $config['username'],
        $config['password'],
        [
            PDO::ATTR_ERRMODE =>
                PDO::ERRMODE_EXCEPTION,

            PDO::ATTR_DEFAULT_FETCH_MODE =>
                PDO::FETCH_ASSOC,

            PDO::ATTR_EMULATE_PREPARES =>
                false,
        ]
    );

    /*
     * Cron будет запускаться каждую минуту.
     *
     * Берём поездки, до которых осталось
     * от 9 до 11 минут.
     */
    $sql = "
        SELECT
            id,
            departure_date,
            time,
            employee_name,
            email,
            vehicle,
            address,
            TIMESTAMP(
                departure_date,
                time
            ) AS trip_at
        FROM transport_requests
        WHERE email IS NOT NULL
          AND email <> ''
          AND vehicle IS NOT NULL
          AND vehicle <> ''
          AND TIMESTAMP(
                departure_date,
                time
              ) >= DATE_ADD(
                    NOW(),
                    INTERVAL 9 MINUTE
                  )
          AND TIMESTAMP(
                departure_date,
                time
              ) < DATE_ADD(
                    NOW(),
                    INTERVAL 11 MINUTE
                  )
          AND (
                max_reminder_sent_at IS NULL
                OR max_reminder_trip_at IS NULL
                OR max_reminder_trip_at <> TIMESTAMP(
                    departure_date,
                    time
                )
              )
        ORDER BY
            departure_date,
            time,
            id
    ";

    $statement = $pdo->query($sql);
    $requests = $statement->fetchAll();

    if (count($requests) === 0) {
        echo "Подходящих поездок нет\n";
        exit(0);
    }

    echo 'Найдено поездок: ' .
        count($requests) .
        PHP_EOL;

    $updateStatement = $pdo->prepare(
        "
        UPDATE transport_requests
        SET
            max_reminder_sent_at = NOW(),
            max_reminder_trip_at = TIMESTAMP(
                departure_date,
                time
            )
        WHERE id = :id
        "
    );

    foreach ($requests as $request) {
        $requestId = (int)$request['id'];
        $tripAt = (string)$request['trip_at'];

        if ($dryRun) {
            echo sprintf(
                "[DRY RUN] Заявка №%d; поездка=%s; сотрудник=%s\n",
                $requestId,
                $tripAt,
                $request['employee_name']
            );

            continue;
        }

        try {
            $result = maxTransportReminder(
                (string)$request['email'],
                [
                    'request_id' =>
                        (string)$requestId,

                    'vehicle' =>
                        (string)$request['vehicle'],

                    'date' =>
                        date(
                            'd.m.Y',
                            strtotime(
                                (string)$request[
                                    'departure_date'
                                ]
                            )
                        ),

                    'time' =>
                        substr(
                            (string)$request['time'],
                            0,
                            5
                        ),

                    'address' =>
                        (string)$request['address'],
                ]
            );

            if (
                !isset($result['ok']) ||
                $result['ok'] !== true
            ) {
                $error =
                    $result['error']
                    ?? 'unknown_error';

                $http =
                    $result['http']
                    ?? 0;

                maxTransportLog(
                    'Напоминание MAX не отправлено для заявки №' .
                    $requestId .
                    '; поездка=' .
                    $tripAt .
                    '; ошибка=' .
                    $error .
                    '; HTTP=' .
                    $http
                );

                echo sprintf(
                    "Ошибка заявки №%d: %s\n",
                    $requestId,
                    $error
                );

                /*
                 * Поля не обновляем.
                 * На следующей минуте cron попробует ещё раз.
                 */
                continue;
            }

            $updateStatement->execute(
                [
                    ':id' => $requestId,
                ]
            );

            maxTransportLog(
                'Напоминание MAX отправлено для заявки №' .
                $requestId .
                '; поездка=' .
                $tripAt
            );

            echo sprintf(
                "Напоминание отправлено: заявка №%d\n",
                $requestId
            );
        } catch (Throwable $error) {
            maxTransportLog(
                'Исключение при отправке напоминания MAX ' .
                'для заявки №' .
                $requestId .
                ': ' .
                $error->getMessage()
            );

            echo sprintf(
                "Исключение заявки №%d: %s\n",
                $requestId,
                $error->getMessage()
            );
        }
    }
} catch (Throwable $error) {
    maxTransportLog(
        'Критическая ошибка скрипта напоминаний: ' .
        $error->getMessage()
    );

    fwrite(
        STDERR,
        'Критическая ошибка: ' .
        $error->getMessage() .
        PHP_EOL
    );

    exit(1);
} finally {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
}

