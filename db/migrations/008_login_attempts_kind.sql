ALTER TABLE login_attempts ADD COLUMN kind ENUM('login', 'register') NOT NULL DEFAULT 'login' AFTER id
