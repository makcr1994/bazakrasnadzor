-- v46.6: новые действия журнала правок справочника оборудования.
-- Применить в БД equipment (в той же БД, где таблицы equipment_items):
--   sudo mysql equipment < migrations/equipment_02.sql
ALTER TABLE equipment_edit_log
  MODIFY COLUMN action ENUM('create','edit','delete','inventory_by_employee') NOT NULL
  COMMENT 'действие: create/edit/delete/inventory_by_employee';
