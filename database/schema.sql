
-- Initial MariaDB 10.11 schema
-- Import with: mariadb -u USER -p DATABASE < database/schema.sql

SET NAMES utf8mb4;

CREATE TABLE users (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    username      VARCHAR(64)     NOT NULL,
    email         VARCHAR(254)    NOT NULL,
    password_hash VARCHAR(255)    NOT NULL,
    role          ENUM('admin','user') NOT NULL DEFAULT 'user',
    created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE publications (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name             VARCHAR(190)    NOT NULL,
    description      TEXT            NULL,
    logo             MEDIUMBLOB      NULL,
    logo_mime        VARCHAR(50)     NULL,
    periodicity      ENUM('daily','weekly','monthly','quarterly','yearly','irregular') NOT NULL DEFAULT 'irregular',
    is_out_of_print  TINYINT(1)      NOT NULL DEFAULT 0,
    website          VARCHAR(255)    NULL,
    is_subscriber    TINYINT(1)      NOT NULL DEFAULT 0,
    created_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_publications_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE issues (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    publication_id  BIGINT UNSIGNED NOT NULL,
    issue_number    VARCHAR(64)     NOT NULL,
    issue_date      DATE            NOT NULL,
    is_special      TINYINT(1)      NOT NULL DEFAULT 0,
    title           VARCHAR(255)    NULL,
    pdf_path        VARCHAR(255)    NOT NULL,
    cover           MEDIUMBLOB      NULL,
    cover_mime      VARCHAR(50)     NULL,
    page_count      INT UNSIGNED    NULL,
    created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_issues_publication_number (publication_id, issue_number),
    UNIQUE KEY uq_issues_pdf_path (pdf_path),
    KEY idx_issues_issue_date (issue_date),
    CONSTRAINT fk_issues_publication
        FOREIGN KEY (publication_id) REFERENCES publications (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_issue_state (
    user_id     BIGINT UNSIGNED NOT NULL,
    issue_id    BIGINT UNSIGNED NOT NULL,
    status      ENUM('unread','in_progress','read') NOT NULL DEFAULT 'unread',
    last_page   INT UNSIGNED    NOT NULL DEFAULT 1,
    updated_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, issue_id),
    KEY idx_user_issue_state_issue (issue_id),
    CONSTRAINT fk_uis_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_uis_issue
        FOREIGN KEY (issue_id) REFERENCES issues (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE issue_shares (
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

CREATE TABLE settings (
    `key`   VARCHAR(64) NOT NULL,
    `value` TEXT        NULL,
    PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE password_resets (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     BIGINT UNSIGNED NOT NULL,
    token_hash  CHAR(64)        NOT NULL,
    expires_at  DATETIME        NOT NULL,
    used_at     DATETIME        NULL,
    created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_password_resets_token_hash (token_hash),
    KEY idx_password_resets_user (user_id),
    KEY idx_password_resets_expires (expires_at),
    CONSTRAINT fk_password_resets_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reset_requests (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id       BIGINT UNSIGNED NOT NULL,
    requested_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_reset_requests_user_time (user_id, requested_at),
    CONSTRAINT fk_reset_requests_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE login_failures (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    email      VARCHAR(254)    NOT NULL,
    failed_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_login_failures_email_time (email, failed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
