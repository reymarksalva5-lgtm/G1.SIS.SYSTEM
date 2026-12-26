-- Run once against an existing Cent.SIS database to enable class schedules.
-- Do not run this against a fresh database created from cent_sis.sql.
USE cent_sis;

CREATE TABLE IF NOT EXISTS schedules (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    section_subject_id INT UNSIGNED NOT NULL,
    day_of_week        ENUM('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday') NOT NULL,
    start_time         TIME NOT NULL,
    end_time           TIME NOT NULL,
    room               VARCHAR(80) NULL,
    created_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_schedules_day_time (day_of_week, start_time, end_time),
    CONSTRAINT fk_schedules_section_subject FOREIGN KEY (section_subject_id)
        REFERENCES section_subjects(id) ON DELETE CASCADE
) ENGINE=InnoDB;
