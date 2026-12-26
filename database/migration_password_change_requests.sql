-- Run against an existing Cent.SIS database to enable password change approvals.
USE cent_sis;

CREATE TABLE IF NOT EXISTS password_change_requests (
    id                       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id                  INT UNSIGNED NOT NULL,
    requested_by_username    VARCHAR(50) NOT NULL,
    requested_by_name        VARCHAR(120) NOT NULL,
    requested_password_hash  VARCHAR(255) NULL,
    status                   ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    requested_at             TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_by              INT UNSIGNED NULL,
    reviewed_at              DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_password_requests_status_date (status, requested_at),
    KEY idx_password_requests_user_date (user_id, requested_at),
    CONSTRAINT fk_password_request_user FOREIGN KEY (user_id)
        REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_password_request_reviewer FOREIGN KEY (reviewed_by)
        REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
