-- Run against an existing Cent.SIS database to enable profile picture uploads.
USE cent_sis;

SET @profile_picture_exists = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'users'
      AND COLUMN_NAME = 'profile_picture'
);

SET @migration_sql = IF(
    @profile_picture_exists = 0,
    'ALTER TABLE users ADD COLUMN profile_picture VARCHAR(255) NULL AFTER email',
    'SELECT 1'
);

PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;
