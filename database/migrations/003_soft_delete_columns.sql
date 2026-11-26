-- 003 — служебные поля, используемые приложением (идемпотентность, ETag-версия).
ALTER TABLE movies
    ADD COLUMN version INT UNSIGNED NOT NULL DEFAULT 1 AFTER comments_count;

-- Ключи идемпотентности для POST /api/v1/movies (доп. задание работы № 2).
CREATE TABLE IF NOT EXISTS idempotency_keys (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    idem_key       CHAR(64) NOT NULL,
    user_id        INT UNSIGNED NOT NULL,
    endpoint       VARCHAR(120) NOT NULL,
    request_hash   CHAR(64) NOT NULL,
    response_code  SMALLINT UNSIGNED NOT NULL,
    response_body  MEDIUMTEXT NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_idem (idem_key, user_id, endpoint),
    CONSTRAINT fk_idem_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
