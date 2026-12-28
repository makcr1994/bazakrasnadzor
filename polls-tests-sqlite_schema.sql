-- Схема SQLite для смоука (та же структура, что и в mysql_migration.sql).
CREATE TABLE IF NOT EXISTS polls (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  title TEXT NOT NULL,
  description TEXT,
  poll_type TEXT NOT NULL DEFAULT 'single',
  max_choices INTEGER,
  allow_other INTEGER NOT NULL DEFAULT 0,
  show_results TEXT NOT NULL DEFAULT 'after_vote',
  hidden INTEGER NOT NULL DEFAULT 0,
  deadline TEXT,
  closed INTEGER NOT NULL DEFAULT 0,
  created_by TEXT,
  created_at TEXT NOT NULL,
  imported INTEGER NOT NULL DEFAULT 0
);
CREATE TABLE IF NOT EXISTS poll_options (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  poll_id INTEGER NOT NULL,
  label TEXT NOT NULL,
  sort_order INTEGER NOT NULL DEFAULT 0
);
CREATE TABLE IF NOT EXISTS poll_votes (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  poll_id INTEGER NOT NULL,
  option_id INTEGER NOT NULL,
  voted_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS poll_voters (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  poll_id INTEGER NOT NULL,
  login_hash TEXT NOT NULL,
  voted_at TEXT NOT NULL,
  UNIQUE (poll_id, login_hash)
);
CREATE TABLE IF NOT EXISTS poll_settings (
  k TEXT PRIMARY KEY,
  value TEXT NOT NULL
);
INSERT OR IGNORE INTO poll_settings (k, value) VALUES ('creator_mode', 'admins');
