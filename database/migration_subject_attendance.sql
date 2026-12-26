-- Add subject-specific attendance while retaining existing daily records.
-- Existing rows remain subject-unspecified (subject_id = NULL).
USE cent_sis;

SET @column_exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'attendance'
      AND COLUMN_NAME = 'subject_id'
);
SET @sql := IF(@column_exists = 0,
    'ALTER TABLE attendance ADD COLUMN subject_id INT UNSIGNED NULL AFTER enrollment_id',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @index_exists := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'attendance'
      AND INDEX_NAME = 'uq_attendance_once'
);
SET @sql := IF(@index_exists > 0,
    'ALTER TABLE attendance DROP INDEX uq_attendance_once',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @index_exists := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'attendance'
      AND INDEX_NAME = 'uq_attendance_subject_once'
);
SET @sql := IF(@index_exists = 0,
    'ALTER TABLE attendance ADD UNIQUE KEY uq_attendance_subject_once (enrollment_id, attendance_date, subject_id)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @index_exists := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'attendance'
      AND INDEX_NAME = 'idx_att_subject'
);
SET @sql := IF(@index_exists = 0,
    'ALTER TABLE attendance ADD KEY idx_att_subject (subject_id)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @constraint_exists := (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'attendance'
      AND CONSTRAINT_NAME = 'fk_att_subject'
);
SET @sql := IF(@constraint_exists = 0,
    'ALTER TABLE attendance ADD CONSTRAINT fk_att_subject FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE SET NULL',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
