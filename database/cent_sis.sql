-- =====================================================================
--  Cent.SIS  -  Student Information System (Kindergarten to Grade 6)
--  Main database file: structure + required starting data.
--
--  HOW TO USE (phpMyAdmin):
--    1. Open http://localhost/phpmyadmin
--    2. Click "Import" -> choose this file -> click "Import".
--       (The database "cent_sis" is created automatically.)
--    3. OPTIONAL: import database/cent_sis_sample_data.sql afterwards
--       to load demo students, sections, grades and attendance.
--
--  Re-importing this file DELETES the old cent_sis database first.
-- =====================================================================

DROP DATABASE IF EXISTS cent_sis;
CREATE DATABASE cent_sis CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE cent_sis;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- 1. USERS  (people who can log in: admin, registrar, teacher, student, principal)
-- ---------------------------------------------------------------------
CREATE TABLE users (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username        VARCHAR(50)  NOT NULL,
    password_hash   VARCHAR(255) NOT NULL,              -- bcrypt hash, never plain text
    full_name       VARCHAR(120) NOT NULL,
    email           VARCHAR(120) NULL,
    profile_picture VARCHAR(255) NULL,
    role            ENUM('admin','registrar','teacher','student','principal') NOT NULL,
    status          ENUM('active','inactive') NOT NULL DEFAULT 'active',
    failed_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0, -- for login lock-out
    locked_until    DATETIME NULL,
    last_login      DATETIME NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB;

CREATE TABLE password_change_requests (
    id                       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id                  INT UNSIGNED NOT NULL,
    requested_by_username    VARCHAR(50) NOT NULL,
    requested_by_name        VARCHAR(120) NOT NULL,
    requested_password_hash  VARCHAR(255) NULL,
    status                   ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    requested_at             TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_by              INT UNSIGNED NULL,
    reviewed_at              DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_password_requests_status_date (status, requested_at),
    KEY idx_password_requests_user_date (user_id, requested_at),
    CONSTRAINT fk_password_request_user FOREIGN KEY (user_id)
        REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_password_request_reviewer FOREIGN KEY (reviewed_by)
        REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2. SCHOOL YEARS
-- ---------------------------------------------------------------------
CREATE TABLE school_years (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(20) NOT NULL,                    -- e.g. 2026-2027
    start_date  DATE NOT NULL,
    end_date    DATE NOT NULL,
    is_current  TINYINT(1) NOT NULL DEFAULT 0,           -- only one should be 1
    PRIMARY KEY (id),
    UNIQUE KEY uq_school_years_name (name)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 3. GRADE LEVELS  (Kindergarten = order 0, Grade 1..6 = order 1..6)
-- ---------------------------------------------------------------------
CREATE TABLE grade_levels (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(30) NOT NULL,
    level_order TINYINT UNSIGNED NOT NULL,               -- used to find the "next" grade
    PRIMARY KEY (id),
    UNIQUE KEY uq_grade_levels_name (name),
    UNIQUE KEY uq_grade_levels_order (level_order)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 4. TEACHERS  (may optionally be linked to a login account)
-- ---------------------------------------------------------------------
CREATE TABLE teachers (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id      INT UNSIGNED NULL,
    employee_no  VARCHAR(30) NOT NULL,
    first_name   VARCHAR(60) NOT NULL,
    middle_name  VARCHAR(60) NULL,
    last_name    VARCHAR(60) NOT NULL,
    sex          ENUM('Male','Female') NOT NULL,
    email        VARCHAR(120) NULL,
    phone        VARCHAR(30) NULL,
    status       ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_teachers_employee_no (employee_no),
    UNIQUE KEY uq_teachers_user (user_id),
    CONSTRAINT fk_teachers_user FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 5. FACULTY ACCOUNT REQUESTS  (admin approves before a login is created)
-- ---------------------------------------------------------------------
CREATE TABLE faculty_account_requests (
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
    status_token_hash    CHAR(64) NULL,
    status_notice_seen_at DATETIME NULL,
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
    UNIQUE KEY uq_faculty_request_status_token_hash (status_token_hash),
    KEY idx_faculty_request_status (status),
    CONSTRAINT fk_faculty_request_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_faculty_request_teacher FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6. SECTIONS  (a class of one grade level in one school year)
-- ---------------------------------------------------------------------
CREATE TABLE sections (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    school_year_id    INT UNSIGNED NOT NULL,
    grade_level_id    INT UNSIGNED NOT NULL,
    name              VARCHAR(50) NOT NULL,              -- e.g. "Rizal"
    adviser_teacher_id INT UNSIGNED NULL,                -- homeroom adviser
    capacity          TINYINT UNSIGNED NOT NULL DEFAULT 40,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sections (school_year_id, grade_level_id, name),
    KEY idx_sections_adviser (adviser_teacher_id),
    CONSTRAINT fk_sections_year    FOREIGN KEY (school_year_id)  REFERENCES school_years(id),
    CONSTRAINT fk_sections_grade   FOREIGN KEY (grade_level_id)  REFERENCES grade_levels(id),
    CONSTRAINT fk_sections_adviser FOREIGN KEY (adviser_teacher_id) REFERENCES teachers(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 7. SUBJECTS, CURRICULUM (which subjects each grade level takes),
--    and SECTION_SUBJECTS (which teacher teaches a subject in a section)
-- ---------------------------------------------------------------------
CREATE TABLE subjects (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code       VARCHAR(15) NOT NULL,
    name       VARCHAR(80) NOT NULL,
    is_active  TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_subjects_code (code),
    UNIQUE KEY uq_subjects_name (name)
) ENGINE=InnoDB;

CREATE TABLE grade_level_subjects (
    grade_level_id INT UNSIGNED NOT NULL,
    subject_id     INT UNSIGNED NOT NULL,
    PRIMARY KEY (grade_level_id, subject_id),
    CONSTRAINT fk_gls_grade   FOREIGN KEY (grade_level_id) REFERENCES grade_levels(id) ON DELETE CASCADE,
    CONSTRAINT fk_gls_subject FOREIGN KEY (subject_id)     REFERENCES subjects(id)     ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE section_subjects (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    section_id  INT UNSIGNED NOT NULL,
    subject_id  INT UNSIGNED NOT NULL,
    teacher_id  INT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_section_subject (section_id, subject_id),
    KEY idx_ss_teacher (teacher_id),
    CONSTRAINT fk_ss_section FOREIGN KEY (section_id) REFERENCES sections(id) ON DELETE CASCADE,
    CONSTRAINT fk_ss_subject FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    CONSTRAINT fk_ss_teacher FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE schedules (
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

CREATE TABLE section_schedule_publications (
    section_id   INT UNSIGNED NOT NULL,
    published_by INT UNSIGNED NULL,
    published_at DATETIME NOT NULL,
    PRIMARY KEY (section_id),
    CONSTRAINT fk_schedule_publication_section FOREIGN KEY (section_id)
        REFERENCES sections(id) ON DELETE CASCADE,
    CONSTRAINT fk_schedule_publication_user FOREIGN KEY (published_by)
        REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 8. GUARDIANS and STUDENTS
-- ---------------------------------------------------------------------
CREATE TABLE guardians (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name     VARCHAR(120) NOT NULL,
    relationship  VARCHAR(40)  NOT NULL,                 -- Mother, Father, Grandmother...
    phone         VARCHAR(30)  NOT NULL,
    email         VARCHAR(120) NULL,
    occupation    VARCHAR(80)  NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB;

CREATE TABLE students (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id      INT UNSIGNED NULL,                      -- student portal login, created on application approval
    student_no   VARCHAR(20) NOT NULL,                   -- school-generated, e.g. 2026-0001
    lrn          CHAR(12) NULL,                          -- DepEd Learner Reference Number
    first_name   VARCHAR(60) NOT NULL,
    middle_name  VARCHAR(60) NULL,
    last_name    VARCHAR(60) NOT NULL,
    suffix       VARCHAR(10) NULL,
    sex          ENUM('Male','Female') NOT NULL,
    birth_date   DATE NOT NULL,
    birth_place  VARCHAR(120) NULL,
    address      VARCHAR(255) NOT NULL,
    guardian_id  INT UNSIGNED NOT NULL,
    status       ENUM('active','inactive','archived') NOT NULL DEFAULT 'active',
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_students_no (student_no),
    UNIQUE KEY uq_students_lrn (lrn),
    UNIQUE KEY uq_students_user (user_id),
    KEY idx_students_name (last_name, first_name),
    KEY idx_students_guardian (guardian_id),
    CONSTRAINT fk_students_guardian FOREIGN KEY (guardian_id) REFERENCES guardians(id),
    CONSTRAINT fk_students_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 9. ENROLLMENTS  (one row per student per school year - this is the
--    central table: grades and attendance both point to it)
-- ---------------------------------------------------------------------
CREATE TABLE enrollments (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id      INT UNSIGNED NOT NULL,
    school_year_id  INT UNSIGNED NOT NULL,
    grade_level_id  INT UNSIGNED NOT NULL,
    section_id      INT UNSIGNED NULL,                    -- NULL = enrolled, no section yet
    status          ENUM('enrolled','promoted','retained','completed','dropped','transferred')
                    NOT NULL DEFAULT 'enrolled',
    enrolled_on     DATE NOT NULL,
    remarks         VARCHAR(255) NULL,
    created_by      INT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_enrollment_once (student_id, school_year_id),  -- stops duplicate enrollment
    KEY idx_enr_section (section_id),
    KEY idx_enr_year_grade (school_year_id, grade_level_id),
    CONSTRAINT fk_enr_student FOREIGN KEY (student_id)     REFERENCES students(id),
    CONSTRAINT fk_enr_year    FOREIGN KEY (school_year_id) REFERENCES school_years(id),
    CONSTRAINT fk_enr_grade   FOREIGN KEY (grade_level_id) REFERENCES grade_levels(id),
    CONSTRAINT fk_enr_section FOREIGN KEY (section_id)     REFERENCES sections(id) ON DELETE SET NULL,
    CONSTRAINT fk_enr_user    FOREIGN KEY (created_by)     REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 10. ENROLLMENT APPLICATIONS  (public online form; registrar approves)
-- ---------------------------------------------------------------------
CREATE TABLE enrollment_applications (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    first_name       VARCHAR(60) NOT NULL,
    middle_name      VARCHAR(60) NULL,
    last_name        VARCHAR(60) NOT NULL,
    sex              ENUM('Male','Female') NOT NULL,
    birth_date       DATE NOT NULL,
    lrn              CHAR(12) NULL,
    address          VARCHAR(255) NOT NULL,
    grade_level_id   INT UNSIGNED NOT NULL,
    guardian_name    VARCHAR(120) NOT NULL,
    guardian_relationship VARCHAR(40) NOT NULL,
    guardian_phone   VARCHAR(30) NOT NULL,
    guardian_email   VARCHAR(120) NULL,
    account_username VARCHAR(50) NULL,
    account_password_hash VARCHAR(255) NULL,
    status_token_hash CHAR(64) NULL,
    status_notice_seen_at DATETIME NULL,
    status           ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    submitted_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_by      INT UNSIGNED NULL,
    reviewed_at      DATETIME NULL,
    review_note      VARCHAR(255) NULL,
    student_id       INT UNSIGNED NULL,                    -- filled when approved
    PRIMARY KEY (id),
    KEY idx_app_status (status),
    UNIQUE KEY uq_app_account_username (account_username),
    UNIQUE KEY uq_app_status_token_hash (status_token_hash),
    CONSTRAINT fk_app_grade   FOREIGN KEY (grade_level_id) REFERENCES grade_levels(id),
    CONSTRAINT fk_app_user    FOREIGN KEY (reviewed_by)    REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_app_student FOREIGN KEY (student_id)     REFERENCES students(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 11. GRADES  (one row per enrollment + subject + quarter)
-- ---------------------------------------------------------------------
CREATE TABLE grades (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    enrollment_id  INT UNSIGNED NOT NULL,
    subject_id     INT UNSIGNED NOT NULL,
    quarter        TINYINT UNSIGNED NOT NULL,              -- 1 to 4
    grade          DECIMAL(5,2) NOT NULL,                  -- 0 to 100
    recorded_by    INT UNSIGNED NULL,
    updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_grade_once (enrollment_id, subject_id, quarter),
    CONSTRAINT chk_grade_range   CHECK (grade >= 0 AND grade <= 100),
    CONSTRAINT chk_grade_quarter CHECK (quarter BETWEEN 1 AND 4),
    CONSTRAINT fk_grades_enr     FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE,
    CONSTRAINT fk_grades_subject FOREIGN KEY (subject_id)    REFERENCES subjects(id),
    CONSTRAINT fk_grades_user    FOREIGN KEY (recorded_by)   REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 12. ATTENDANCE  (one record per student, subject and day)
-- ---------------------------------------------------------------------
CREATE TABLE attendance (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    enrollment_id  INT UNSIGNED NOT NULL,
    subject_id     INT UNSIGNED NULL,
    attendance_date DATE NOT NULL,
    status         ENUM('present','absent','late','excused') NOT NULL,
    remarks        VARCHAR(150) NULL,
    recorded_by    INT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_attendance_subject_once (enrollment_id, attendance_date, subject_id),
    KEY idx_att_date (attendance_date),
    KEY idx_att_subject (subject_id),
    CONSTRAINT fk_att_enr  FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE,
    CONSTRAINT fk_att_subject FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE SET NULL,
    CONSTRAINT fk_att_user FOREIGN KEY (recorded_by)   REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 13. EXCUSE LETTERS  (student submissions delivered to subject teachers)
-- ---------------------------------------------------------------------
CREATE TABLE excuse_letters (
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

CREATE TABLE excuse_letter_recipients (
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

-- ---------------------------------------------------------------------
-- 14. ACTIVITY LOG  (shown as "Recent activity" on the dashboard)
-- ---------------------------------------------------------------------
CREATE TABLE activity_log (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     INT UNSIGNED NULL,
    action      VARCHAR(60)  NOT NULL,
    details     VARCHAR(255) NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_log_created (created_at),
    CONSTRAINT fk_log_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE principal_announcements (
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

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================================
--  REQUIRED STARTING DATA
-- =====================================================================

-- Grade levels
INSERT INTO grade_levels (id, name, level_order) VALUES
 (1,'Kindergarten',0),(2,'Grade 1',1),(3,'Grade 2',2),(4,'Grade 3',3),
 (5,'Grade 4',4),(6,'Grade 5',5),(7,'Grade 6',6);

-- Subjects (you can add/edit these later in Settings > Subjects)
INSERT INTO subjects (id, code, name) VALUES
 (1,'MT',   'Mother Tongue'),
 (2,'FIL',  'Filipino'),
 (3,'ENG',  'English'),
 (4,'MATH', 'Mathematics'),
 (5,'SCI',  'Science'),
 (6,'AP',   'Araling Panlipunan'),
 (7,'EPP',  'Edukasyong Pantahanan at Pangkabuhayan'),
 (8,'MAPEH','Music, Arts, PE and Health'),
 (9,'ESP',  'Edukasyon sa Pagpapakatao');

-- Curriculum: which subject is taken by which grade level
-- (grade_level ids: 1=K, 2=G1, 3=G2, 4=G3, 5=G4, 6=G5, 7=G6)
INSERT INTO grade_level_subjects (grade_level_id, subject_id) VALUES
 (1,1),(1,4),(1,8),(1,9),                                 -- Kindergarten
 (2,1),(2,2),(2,3),(2,4),(2,6),(2,8),(2,9),               -- Grade 1
 (3,1),(3,2),(3,3),(3,4),(3,6),(3,8),(3,9),               -- Grade 2
 (4,1),(4,2),(4,3),(4,4),(4,5),(4,6),(4,8),(4,9),         -- Grade 3
 (5,2),(5,3),(5,4),(5,5),(5,6),(5,7),(5,8),(5,9),         -- Grade 4
 (6,2),(6,3),(6,4),(6,5),(6,6),(6,7),(6,8),(6,9),         -- Grade 5
 (7,2),(7,3),(7,4),(7,5),(7,6),(7,7),(7,8),(7,9);         -- Grade 6

-- School years
INSERT INTO school_years (id, name, start_date, end_date, is_current) VALUES
 (1,'2025-2026','2025-06-16','2026-03-31',0),
 (2,'2026-2027','2026-06-08','2027-03-31',1);

-- Starting administrator account.
-- Username: admin    Password: Admin@12345   (CHANGE IT after the first login!)
-- The principal account is created the first time principal signs in with the requested default credentials.
INSERT INTO users (id, username, password_hash, full_name, email, role) VALUES
 (1,'admin','$2y$10$5IB66MaqPUFS./Zy5jrg3O25URvJ.FoJi4cbzG4Z.wK6KsRPgN8Me','Administrator','admin@school.local','admin');
