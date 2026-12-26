-- Run once against an existing Cent.SIS database to enable student accounts.
-- Do not run this against a fresh database created from cent_sis.sql.
USE cent_sis;

ALTER TABLE users
    MODIFY role ENUM('admin','registrar','teacher','student','principal') NOT NULL;

SET @student_user_id_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'students'
      AND COLUMN_NAME = 'user_id'
);
SET @migration_sql = IF(
    @student_user_id_exists = 0,
    'ALTER TABLE students ADD COLUMN user_id INT UNSIGNED NULL AFTER id',
    'SELECT 1'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SET @student_user_index_exists = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'students'
      AND INDEX_NAME = 'uq_students_user'
);
SET @migration_sql = IF(
    @student_user_index_exists = 0,
    'ALTER TABLE students ADD UNIQUE KEY uq_students_user (user_id)',
    'SELECT 1'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SET @student_user_fk_exists = (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'students'
      AND CONSTRAINT_NAME = 'fk_students_user'
      AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @migration_sql = IF(
    @student_user_fk_exists = 0,
    'ALTER TABLE students ADD CONSTRAINT fk_students_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SET @application_username_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'enrollment_applications'
      AND COLUMN_NAME = 'account_username'
);
SET @migration_sql = IF(
    @application_username_exists = 0,
    'ALTER TABLE enrollment_applications ADD COLUMN account_username VARCHAR(50) NULL AFTER guardian_email',
    'SELECT 1'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SET @application_password_hash_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'enrollment_applications'
      AND COLUMN_NAME = 'account_password_hash'
);
SET @migration_sql = IF(
    @application_password_hash_exists = 0,
    'ALTER TABLE enrollment_applications ADD COLUMN account_password_hash VARCHAR(255) NULL AFTER account_username',
    'SELECT 1'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SET @application_username_index_exists = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'enrollment_applications'
      AND INDEX_NAME = 'uq_app_account_username'
);
SET @migration_sql = IF(
    @application_username_index_exists = 0,
    'ALTER TABLE enrollment_applications ADD UNIQUE KEY uq_app_account_username (account_username)',
    'SELECT 1'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;
