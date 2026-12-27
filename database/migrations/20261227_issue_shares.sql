CREATE TABLE IF NOT EXISTS issue_shares (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id         BIGINT UNSIGNED NOT NULL,
    issue_id        BIGINT UNSIGNED NOT NULL,
    token_hash      CHAR(64)        NOT NULL,
    token_encrypted TEXT            NOT NULL,
    expires_at      DATETIME        NULL,
    created_at      DATETIME        NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_issue_shares_token_hash (token_hash),
    KEY idx_issue_shares_user_expiry (user_id, expires_at),
    KEY idx_issue_shares_issue (issue_id),
    CONSTRAINT fk_issue_shares_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_issue_shares_issue
        FOREIGN KEY (issue_id) REFERENCES issues (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
