-- Run against an existing Cent.SIS database after the enrollment and faculty
-- request tables are installed. Safe to re-import after successful completion.
USE cent_sis;

SET @app_status_token_hash_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'enrollment_applications'
      AND COLUMN_NAME = 'status_token_hash'
);
SET @migration_sql = IF(
    @app_status_token_hash_exists = 0,
    'ALTER TABLE enrollment_applications ADD COLUMN status_token_hash CHAR(64) NULL AFTER account_password_hash',
    'SELECT 1'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SET @app_status_notice_seen_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'enrollment_applications'
      AND COLUMN_NAME = 'status_notice_seen_at'
);
SET @migration_sql = IF(
    @app_status_notice_seen_exists = 0,
    'ALTER TABLE enrollment_applications ADD COLUMN status_notice_seen_at DATETIME NULL AFTER status_token_hash',
    'SELECT 1'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SET @faculty_status_token_hash_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'faculty_account_requests'
      AND COLUMN_NAME = 'status_token_hash'
);
SET @migration_sql = IF(
    @faculty_status_token_hash_exists = 0,
    'ALTER TABLE faculty_account_requests ADD COLUMN status_token_hash CHAR(64) NULL AFTER account_password_hash',
    'SELECT 1'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SET @faculty_status_notice_seen_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'faculty_account_requests'
      AND COLUMN_NAME = 'status_notice_seen_at'
);
SET @migration_sql = IF(
    @faculty_status_notice_seen_exists = 0,
    'ALTER TABLE faculty_account_requests ADD COLUMN status_notice_seen_at DATETIME NULL AFTER status_token_hash',
    'SELECT 1'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

-- Existing reviewed requests predate private codes and must not trigger a
-- misleading first-login approval notice. New requests have a non-NULL hash.
SET @migration_sql = IF(
    @app_status_notice_seen_exists = 0,
    'UPDATE enrollment_applications SET status_notice_seen_at = reviewed_at WHERE status <> ''pending'' AND reviewed_at IS NOT NULL AND status_notice_seen_at IS NULL',
    'SELECT 1'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SET @migration_sql = IF(
    @faculty_status_notice_seen_exists = 0,
    'UPDATE faculty_account_requests SET status_notice_seen_at = reviewed_at WHERE status <> ''pending'' AND reviewed_at IS NOT NULL AND status_notice_seen_at IS NULL',
    'SELECT 1'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SET @app_status_token_index_exists = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'enrollment_applications'
      AND INDEX_NAME = 'uq_app_status_token_hash'
);
SET @migration_sql = IF(
    @app_status_token_index_exists = 0,
    'ALTER TABLE enrollment_applications ADD UNIQUE KEY uq_app_status_token_hash (status_token_hash)',
    'SELECT 1'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SET @faculty_status_token_index_exists = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'faculty_account_requests'
      AND INDEX_NAME = 'uq_faculty_request_status_token_hash'
);
SET @migration_sql = IF(
    @faculty_status_token_index_exists = 0,
    'ALTER TABLE faculty_account_requests ADD UNIQUE KEY uq_faculty_request_status_token_hash (status_token_hash)',
    'SELECT 1'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;
