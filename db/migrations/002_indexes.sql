-- Индексы по внешним ключам и статусу: ускоряют подсчёт суммы позиций, фильтр по статусу и журнал заявки.
CREATE INDEX idx_items_request ON request_items (request_id);
CREATE INDEX idx_requests_status ON purchase_requests (status);
CREATE INDEX idx_requests_author ON purchase_requests (author_id);
CREATE INDEX idx_log_request ON approval_log (request_id);
