-- Run once against an existing Cent.SIS database after the principal portal migration.
-- Adds a soft-removal timestamp while preserving the original announcement record.
USE cent_sis;

SET @removed_at_exists = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'principal_announcements'
      AND COLUMN_NAME = 'removed_at'
);

SET @migration_sql = IF(
    @removed_at_exists = 0,
    'ALTER TABLE principal_announcements ADD COLUMN removed_at TIMESTAMP NULL DEFAULT NULL',
    'SELECT 1'
);

PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;
