-- Run once against an existing Cent.SIS database to enable faculty account requests.
-- Do not run this against a fresh database created from cent_sis.sql.
USE cent_sis;

CREATE TABLE IF NOT EXISTS faculty_account_requests (
    id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    employee_no          VARCHAR(30) NULL,
    first_name           VARCHAR(60) NOT NULL,
    middle_name          VARCHAR(60) NULL,
    last_name            VARCHAR(60) NOT NULL,
    sex                  ENUM('Male','Female') NOT NULL,
    email                VARCHAR(120) NULL,
    phone                VARCHAR(30) NULL,
    account_username     VARCHAR(50) NULL,
    account_password_hash VARCHAR(255) NULL,
    status               ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    submitted_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_by          INT UNSIGNED NULL,
    reviewed_at          DATETIME NULL,
    review_note          VARCHAR(255) NULL,
    teacher_id           INT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_faculty_request_employee_no (employee_no),
    UNIQUE KEY uq_faculty_request_username (account_username),
    UNIQUE KEY uq_faculty_request_teacher (teacher_id),
    KEY idx_faculty_request_status (status),
    CONSTRAINT fk_faculty_request_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_faculty_request_teacher FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE SET NULL
) ENGINE=InnoDB;
