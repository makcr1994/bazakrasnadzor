-- Миграция 03 модуля «График отпусков»:
-- расширение статусов заявки для цепочки согласования переноса
-- (transfer_pending — перенос у руководителя, hr_review — на подтверждении у ОК)
ALTER TABLE vacation_requests
    MODIFY status ENUM('draft','submitted','approved','returned','transfer_pending','hr_review')
    NOT NULL DEFAULT 'draft';
