-- Миграция: раздел «Анонимные опросы» (baza1). v79: опрос = несколько вопросов.
-- MySQL / MariaDB. Idempotent (CREATE TABLE IF NOT EXISTS).
-- Внимание: идёт в основную базу сайта; бэкап перед применением — по регламенту.

CREATE TABLE IF NOT EXISTS polls (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(255) NOT NULL,
  description TEXT NULL,
  poll_type ENUM('single','multi') NOT NULL DEFAULT 'single',
  max_choices INT UNSIGNED NULL,
  allow_other TINYINT(1) NOT NULL DEFAULT 0,
  show_results ENUM('after_vote','after_close','creator') NOT NULL DEFAULT 'after_vote',
  hidden TINYINT(1) NOT NULL DEFAULT 0,
  deadline DATETIME NULL,
  closed TINYINT(1) NOT NULL DEFAULT 0,
  created_by VARCHAR(64) NULL,
  created_at DATETIME NOT NULL,
  imported TINYINT(1) NOT NULL DEFAULT 0,
  INDEX idx_polls_status (closed, deadline),
  INDEX idx_polls_title (title)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS poll_questions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  poll_id INT UNSIGNED NOT NULL,
  title VARCHAR(255) NOT NULL,
  poll_type ENUM('single','multi') NOT NULL DEFAULT 'single',
  max_choices INT UNSIGNED NULL,
  allow_other TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0,
  INDEX idx_questions_poll (poll_id, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS poll_options (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  poll_id INT UNSIGNED NOT NULL,
  question_id INT UNSIGNED NOT NULL DEFAULT 0,
  label VARCHAR(190) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  INDEX idx_options_poll (poll_id, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Сами голоса. БЕЗ связи с voter'ами: «логин → выбор» не хранится нигде.
CREATE TABLE IF NOT EXISTS poll_votes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  poll_id INT UNSIGNED NOT NULL,
  question_id INT UNSIGNED NOT NULL DEFAULT 0,
  option_id INT UNSIGNED NOT NULL,
  voted_at DATETIME NOT NULL,
  INDEX idx_votes_poll_opt (poll_id, option_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Факт участия (для запрета повторного голосования). Хеш логина, не логин.
CREATE TABLE IF NOT EXISTS poll_voters (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  poll_id INT UNSIGNED NOT NULL,
  login_hash CHAR(64) NOT NULL,
  voted_at DATETIME NOT NULL,
  UNIQUE KEY uniq_voter (poll_id, login_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS poll_settings (
  k VARCHAR(64) PRIMARY KEY,
  value VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO poll_settings (k, value) VALUES ('creator_mode', 'admins');
