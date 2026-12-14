CREATE TABLE sessions (
    id         VARCHAR(128) NOT NULL PRIMARY KEY,
    data       MEDIUMBLOB NOT NULL,
    updated_at INT UNSIGNED NOT NULL,
    KEY idx_sessions_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
