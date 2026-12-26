-- Run once against an existing Cent.SIS database to let admins share schedules with section advisers.
USE cent_sis;

CREATE TABLE IF NOT EXISTS section_schedule_publications (
    section_id   INT UNSIGNED NOT NULL,
    published_by INT UNSIGNED NULL,
    published_at DATETIME NOT NULL,
    PRIMARY KEY (section_id),
    CONSTRAINT fk_schedule_publication_section FOREIGN KEY (section_id)
        REFERENCES sections(id) ON DELETE CASCADE,
    CONSTRAINT fk_schedule_publication_user FOREIGN KEY (published_by)
        REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
