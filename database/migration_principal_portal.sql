-- Run once against an existing Cent.SIS database to enable the principal portal.
-- Apply after migration_student_portal.sql, if that migration is needed.
USE cent_sis;

ALTER TABLE users
    MODIFY role ENUM('admin','registrar','teacher','student','principal') NOT NULL;

CREATE TABLE IF NOT EXISTS principal_announcements (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    title       VARCHAR(120) NOT NULL,
    message     TEXT NOT NULL,
    created_by  INT UNSIGNED NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    removed_at  TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_principal_announcements_created (created_at),
    CONSTRAINT fk_principal_announcement_user FOREIGN KEY (created_by)
        REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
