<?php

declare(strict_types=1);

const MAX_TRANSPORT_CONFIG = '/var/www/html/prazdniki/transport-max/client.ini';

/**
 * Значение из «Настроек портала» (site_settings) или резерв из client.ini.
 * При недоступной БД скрипты (cron, сайт) продолжают работать по client.ini.
 */
function maxTransportSetting(string $key, string $fallback): string
{
    static $loaded = false;
    static $settings = [];

    if (!$loaded) {
        $loaded = true;
        try {
            require_once __DIR__ . '/../config.php';
            require_once __DIR__ . '/site_settings.php';
            if (function_exists('site_settings_get')) {
                foreach ([
                    'max_base_url',
                    'max_api_key',
                    'max_employee_id_secret',
                    'max_connect_timeout',
                    'max_timeout'
                ] as $settingKey) {
                    $value = trim(
                        (string)site_settings_get($settingKey, '')
                    );
                    if ($value !== '') {
                        $settings[$settingKey] = $value;
                    }
                }
            }
        } catch (Throwable $error) {
            error_log('[MAX transport] site_settings недоступны, использую client.ini');
        }
    }

    return isset($settings[$key]) ? (string)$settings[$key] : $fallback;
}

function maxTransportConfig(): array
{
    static $config = null;

    if ($config !== null) {
        return $config;
    }

    $config = parse_ini_file(
        MAX_TRANSPORT_CONFIG,
        false,
        INI_SCANNER_TYPED
    );

    if (!is_array($config)) {
        throw new RuntimeException(
            'Не удалось прочитать конфигурацию MAX'
        );
    }

    foreach ([
        'base_url',
        'api_key',
        'employee_id_secret',
        'log_file'
    ] as $requiredField) {
        if (empty($config[$requiredField])) {
            throw new RuntimeException(
                "В конфигурации MAX отсутствует {$requiredField}"
            );
        }
    }

    /* Настройки из админки («Настройки портала») перекрывают client.ini. */
    foreach ([
        'base_url'           => maxTransportSetting('max_base_url', ''),
        'api_key'            => maxTransportSetting('max_api_key', ''),
        'employee_id_secret' => maxTransportSetting('max_employee_id_secret', '')
    ] as $overrideField => $overrideValue) {
        if ($overrideValue !== '') {
            $config[$overrideField] = $overrideValue;
        }
    }

    $connectTimeout = maxTransportSetting('max_connect_timeout', '');
    if (preg_match('/^\d+$/', $connectTimeout)) {
        $config['connect_timeout'] = (int)$connectTimeout;
    }

    $requestTimeout = maxTransportSetting('max_timeout', '');
    if (preg_match('/^\d+$/', $requestTimeout)) {
        $config['timeout'] = (int)$requestTimeout;
    }

    return $config;
}


function maxTransportLog(string $message): void
{
    try {
        $config = maxTransportConfig();
        $line = sprintf(
            "[%s] %s%s",
            date('c'),
            $message,
            PHP_EOL
        );

        error_log(
            $line,
            3,
            (string)$config['log_file']
        );
    } catch (Throwable $error) {
        error_log(
            '[MAX transport] ' . $message
        );
    }
}

/**
 * Формирует постоянный обезличенный идентификатор сотрудника.
 *
 * На публичный сервер не передаются ФИО и email.
 */
function maxTransportEmployeeId(string $email): string
{
    $config = maxTransportConfig();

    $normalizedEmail = strtolower(trim($email));

    if (
        $normalizedEmail === '' ||
        !filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL)
    ) {
        throw new InvalidArgumentException(
            'Некорректный email сотрудника'
        );
    }

    return hash_hmac(
        'sha256',
        $normalizedEmail,
        (string)$config['employee_id_secret']
    );
}

function maxTransportPost(
    string $path,
    array $payload
): array {
    $config = maxTransportConfig();

    $url =
        rtrim((string)$config['base_url'], '/') .
        '/' .
        ltrim($path, '/');

    $curl = curl_init($url);

    if ($curl === false) {
        return [
            'ok' => false,
            'http' => 0,
            'error' => 'curl_init_failed',
            'data' => null,
        ];
    }

    $body = json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES |
        JSON_THROW_ON_ERROR
    );

    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT =>
            (int)($config['connect_timeout'] ?? 3),
        CURLOPT_TIMEOUT =>
            (int)($config['timeout'] ?? 7),

        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json',
            'X-Internal-Api-Key: ' .
                (string)$config['api_key'],
        ],

        CURLOPT_POSTFIELDS => $body,

        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);

    $responseBody = curl_exec($curl);
    $curlError = curl_error($curl);
    $httpCode = (int)curl_getinfo(
        $curl,
        CURLINFO_RESPONSE_CODE
    );

    curl_close($curl);

    if ($responseBody === false) {
        maxTransportLog(
            "Ошибка соединения {$path}: {$curlError}"
        );

        return [
            'ok' => false,
            'http' => 0,
            'error' => $curlError ?: 'curl_error',
            'data' => null,
        ];
    }

    $response = json_decode(
        $responseBody,
        true
    );

    if (!is_array($response)) {
        maxTransportLog(
            "Некорректный JSON {$path}; HTTP {$httpCode}"
        );

        return [
            'ok' => false,
            'http' => $httpCode,
            'error' => 'invalid_json_response',
            'data' => $responseBody,
        ];
    }

    $success =
        $httpCode >= 200 &&
        $httpCode < 300 &&
        ($response['ok'] ?? false) === true;

    if (!$success) {
        $errorCode =
            (string)($response['error'] ?? 'unknown_error');

        maxTransportLog(
            "Ответ {$path}; HTTP {$httpCode}; ошибка {$errorCode}"
        );

        return [
            'ok' => false,
            'http' => $httpCode,
            'error' => $errorCode,
            'data' => $response,
        ];
    }

    return [
        'ok' => true,
        'http' => $httpCode,
        'error' => null,
        'data' => $response,
    ];
}

function maxTransportCreateLink(
    string $employeeEmail
): array {
    return maxTransportPost(
        '/transport-link',
        [
            'employee_id' =>
                maxTransportEmployeeId($employeeEmail),
        ]
    );
}

function maxTransportStatus(
    string $employeeEmail
): array {
    return maxTransportPost(
        '/transport-status',
        [
            'employee_id' =>
                maxTransportEmployeeId($employeeEmail),
        ]
    );
}

function maxTransportNotify(
    string $employeeEmail,
    array $application
): array {
    return maxTransportPost(
        '/transport-notify',
        [
            'employee_id' =>
                maxTransportEmployeeId($employeeEmail),

            'request_id' =>
                (string)$application['request_id'],

            'vehicle' =>
                (string)$application['vehicle'],

            'date' =>
                (string)$application['date'],

            'time' =>
                (string)$application['time'],

            'address' =>
                (string)$application['address'],
        ]
    );
}

/**
 * Отправляет напоминание о поездке за 10 минут.
 */
function maxTransportReminder(
    string $employeeEmail,
    array $application
): array {
    return maxTransportPost(
        '/transport-notify',
        [
            'employee_id' =>
                maxTransportEmployeeId($employeeEmail),

            'request_id' =>
                (string)$application['request_id'],

            'vehicle' =>
                (string)$application['vehicle'],

            'date' =>
                (string)$application['date'],

            'time' =>
                (string)$application['time'],

            'address' =>
                (string)$application['address'],

            'notification_type' => 'reminder',
        ]
    );
}

