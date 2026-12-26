-- Run against an existing Cent.SIS database to enable student excuse letters.
USE cent_sis;

CREATE TABLE IF NOT EXISTS excuse_letters (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id     INT UNSIGNED NOT NULL,
    section_label  VARCHAR(100) NOT NULL,
    letter_body    TEXT NOT NULL,
    image_filename VARCHAR(40) NOT NULL,
    image_mime     VARCHAR(30) NOT NULL,
    submitted_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_excuse_letters_student_date (student_id, submitted_at),
    CONSTRAINT fk_excuse_letter_student FOREIGN KEY (student_id)
        REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS excuse_letter_recipients (
    excuse_letter_id INT UNSIGNED NOT NULL,
    teacher_id       INT UNSIGNED NOT NULL,
    read_at          DATETIME NULL,
    PRIMARY KEY (excuse_letter_id, teacher_id),
    KEY idx_excuse_recipient_teacher (teacher_id, excuse_letter_id),
    CONSTRAINT fk_excuse_recipient_letter FOREIGN KEY (excuse_letter_id)
        REFERENCES excuse_letters(id) ON DELETE CASCADE,
    CONSTRAINT fk_excuse_recipient_teacher FOREIGN KEY (teacher_id)
        REFERENCES teachers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

SET @excuse_letter_read_at_exists = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'excuse_letter_recipients'
      AND COLUMN_NAME = 'read_at'
);

SET @excuse_letter_migration_sql = IF(
    @excuse_letter_read_at_exists = 0,
    'ALTER TABLE excuse_letter_recipients ADD COLUMN read_at DATETIME NULL AFTER teacher_id',
    'SELECT 1'
);

PREPARE excuse_letter_migration_statement FROM @excuse_letter_migration_sql;
EXECUTE excuse_letter_migration_statement;
DEALLOCATE PREPARE excuse_letter_migration_statement;
