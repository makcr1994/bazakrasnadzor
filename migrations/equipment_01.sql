-- ============================================================
-- Патч v46: раздел «Выдача оборудования».
-- Отдельная база equipment + 4 таблицы. Повторный запуск безопасен.
-- Применение: sudo mysql < /opt/baza1-src/migrations/equipment_01.sql
-- (пользователь базы portal_equipment@localhost и его права заводятся
--  отдельными командами — см. docs/equipment_db_setup.md).
-- ============================================================

CREATE DATABASE IF NOT EXISTS `equipment`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE `equipment`;

-- ---------- Справочник единиц оборудования ----------
CREATE TABLE IF NOT EXISTS equipment_items (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category     VARCHAR(100) NOT NULL COMMENT 'тип оборудования',
  model        VARCHAR(255) NULL     COMMENT 'модель, может быть пустой',
  inventory_no VARCHAR(100) NULL     COMMENT 'инвентарный №, может быть пустым',
  created_by   VARCHAR(64)  NOT NULL COMMENT 'логин, добавивший единицу',
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_by   VARCHAR(64)  NULL,
  updated_at   DATETIME NULL,
  deleted_at   DATETIME NULL COMMENT 'NULL = активна (мягкое удаление)',
  deleted_by   VARCHAR(64) NULL,
  KEY idx_category (category),
  KEY idx_model (model),
  KEY idx_inventory (inventory_no)
) ENGINE=InnoDB COMMENT='Справочник единиц оборудования (склад)';

-- ---------- Журнал выдач ----------
CREATE TABLE IF NOT EXISTS equipment_issues (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  item_id        INT UNSIGNED NOT NULL COMMENT 'единица справочника',
  employee_login VARCHAR(64)  NOT NULL COMMENT 'логин сотрудника',
  employee_fio   VARCHAR(255) NOT NULL COMMENT 'ФИО на момент выдачи',
  issued_by      VARCHAR(64)  NOT NULL COMMENT 'логин выдавшего (Kerberos)',
  issued_by_fio  VARCHAR(255) NULL COMMENT 'ФИО выдавшего на момент выдачи',
  issued_date    DATE NULL COMMENT 'дата выдачи, выбранная админом',
  issued_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'момент создания записи',
  status         ENUM('pending','confirmed','rejected','returned') NOT NULL DEFAULT 'pending',
  confirmed_at   DATETIME NULL,
  rejected_at    DATETIME NULL,
  reject_reason  VARCHAR(500) NULL COMMENT 'причина «Нет» от сотрудника, видна админу',
  returned_at    DATETIME NULL,
  returned_by    VARCHAR(64)  NULL,
  returned_by_fio VARCHAR(255) NULL,
  KEY idx_employee (employee_login),
  KEY idx_status (status),
  KEY idx_item (item_id),
  KEY idx_issued_date (issued_date),
  CONSTRAINT fk_equipment_issues_item FOREIGN KEY (item_id)
    REFERENCES equipment_items(id) ON DELETE RESTRICT
) ENGINE=InnoDB COMMENT='Журнал выдач и возвратов оборудования';

-- ---------- Журнал правок справочника ----------
CREATE TABLE IF NOT EXISTS equipment_edit_log (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  item_id     INT UNSIGNED NOT NULL,
  changed_by  VARCHAR(64) NOT NULL COMMENT 'логин изменившего',
  changed_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  action      ENUM('create','edit','delete') NOT NULL,
  old_values  TEXT NULL COMMENT 'JSON: категория/модель/инв.№ до правки',
  new_values  TEXT NULL COMMENT 'JSON: категория/модель/инв.№ после правки',
  KEY idx_item (item_id),
  KEY idx_changed_at (changed_at)
) ENGINE=InnoDB COMMENT='История правок справочника оборудования';

-- ---------- История писем ----------
CREATE TABLE IF NOT EXISTS equipment_notify_log (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  issue_id  INT UNSIGNED NOT NULL,
  kind      ENUM('issue','remind','return') NOT NULL,
  sent_by   VARCHAR(64) NOT NULL COMMENT 'логин админа (Напомнить) или cron',
  sent_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ok        TINYINT(1) NOT NULL DEFAULT 1 COMMENT '0 = SMTP не принял; повтор при следующем запуске',
  KEY idx_issue (issue_id, kind, sent_at),
  CONSTRAINT fk_equipment_notify_issue FOREIGN KEY (issue_id)
    REFERENCES equipment_issues(id) ON DELETE CASCADE
) ENGINE=InnoDB COMMENT='История писем по выдачам оборудования';
