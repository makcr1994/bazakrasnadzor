-- Модуль «График отпусков» — миграция 01 (идемпотентная).
-- Таблицы создаются в базе «Test» (как результаты теста, календарь, стикеры).
-- Префикс vacation_. Движок InnoDB, кодировка utf8mb4.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS vacation_year_settings (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    year SMALLINT UNSIGNED NOT NULL,
    default_limit SMALLINT UNSIGNED NOT NULL DEFAULT 28,
    collect_deadline DATE NULL COMMENT 'окно распределения: до этой даты',
    sign_deadline DATE NULL COMMENT 'подпись и ознакомление: до этой даты',
    remind_days SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    collect_open TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_year (year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vacation_employees (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    login VARCHAR(100) NOT NULL,
    full_name VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL DEFAULT '',
    department VARCHAR(150) NOT NULL DEFAULT '',
    position VARCHAR(150) NOT NULL DEFAULT '',
    is_manager TINYINT(1) NOT NULL DEFAULT 0,
    is_hr TINYINT(1) NOT NULL DEFAULT 0,
    personal_limit SMALLINT UNSIGNED NULL COMMENT 'NULL = базовый лимит года',
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_login (login)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vacation_limit_history (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    employee_id INT UNSIGNED NOT NULL,
    old_limit SMALLINT UNSIGNED NULL,
    new_limit SMALLINT UNSIGNED NOT NULL,
    changed_by VARCHAR(100) NOT NULL,
    reason VARCHAR(500) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_employee (employee_id),
    CONSTRAINT fk_vlh_employee FOREIGN KEY (employee_id)
        REFERENCES vacation_employees (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vacation_groups (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(200) NOT NULL,
    created_by VARCHAR(100) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vacation_group_members (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    group_id INT UNSIGNED NOT NULL,
    employee_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_group_employee (group_id, employee_id),
    CONSTRAINT fk_vgm_group FOREIGN KEY (group_id)
        REFERENCES vacation_groups (id) ON DELETE CASCADE,
    CONSTRAINT fk_vgm_employee FOREIGN KEY (employee_id)
        REFERENCES vacation_employees (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vacation_holidays (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    holiday_date DATE NOT NULL,
    title VARCHAR(200) NOT NULL DEFAULT '',
    PRIMARY KEY (id),
    UNIQUE KEY uq_date (holiday_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vacation_requests (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    employee_id INT UNSIGNED NOT NULL,
    year SMALLINT UNSIGNED NOT NULL,
    status ENUM('draft','submitted','approved','returned') NOT NULL DEFAULT 'draft',
    manager_comment TEXT NULL,
    reviewed_by VARCHAR(100) NULL,
    reviewed_at DATETIME NULL,
    submitted_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_employee_year (employee_id, year),
    CONSTRAINT fk_vrq_employee FOREIGN KEY (employee_id)
        REFERENCES vacation_employees (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vacation_intervals (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_id INT UNSIGNED NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    bonus_requested TINYINT(1) NOT NULL DEFAULT 0,
    employee_comment VARCHAR(500) NOT NULL DEFAULT '',
    status ENUM('active','replaced','cancelled') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_request (request_id),
    CONSTRAINT fk_vin_request FOREIGN KEY (request_id)
        REFERENCES vacation_requests (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vacation_transfer_requests (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    employee_id INT UNSIGNED NOT NULL,
    interval_id INT UNSIGNED NULL,
    new_start DATE NULL,
    new_end DATE NULL,
    statement_file VARCHAR(255) NULL,
    status ENUM('draft','submitted','approved','rejected') NOT NULL DEFAULT 'draft',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_employee (employee_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vacation_notifications (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    employee_id INT UNSIGNED NULL,
    recipient_login VARCHAR(100) NOT NULL,
    type VARCHAR(50) NOT NULL,
    channel ENUM('email','max') NOT NULL,
    subject VARCHAR(255) NOT NULL DEFAULT '',
    payload TEXT NULL,
    status ENUM('queued','sent','failed') NOT NULL DEFAULT 'queued',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sent_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_recipient (recipient_login, type, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
