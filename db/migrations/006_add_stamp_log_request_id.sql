ALTER TABLE stamp_log ADD COLUMN request_id CHAR(32) NULL AFTER amount, ADD UNIQUE KEY uq_log_request (request_id)
