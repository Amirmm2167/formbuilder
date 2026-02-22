-- ============================================================
-- FormBuilder Pro — Complete Database Schema
-- Run once in phpMyAdmin or MySQL CLI
-- ============================================================

CREATE DATABASE IF NOT EXISTS formbuilder CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE formbuilder;

-- ============================================================
-- 1. ADMIN USERS (team logins)
-- ============================================================
CREATE TABLE IF NOT EXISTS admin_users (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    username    VARCHAR(50)  NOT NULL UNIQUE,
    email       VARCHAR(150) NOT NULL UNIQUE,
    password    VARCHAR(255) NOT NULL,
    role        ENUM('superadmin','admin') DEFAULT 'admin',
    avatar      VARCHAR(255) DEFAULT NULL,
    theme       ENUM('light','dark') DEFAULT 'light',
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_login  TIMESTAMP NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO admin_users (name, username, email, password, role) VALUES
('مدیر سیستم', 'admin', 'admin@example.com',
 '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'superadmin');

-- ============================================================
-- 2. FORMS
-- ============================================================
CREATE TABLE IF NOT EXISTS forms (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    uuid                CHAR(36)     NOT NULL UNIQUE,
    admin_id            INT          NOT NULL,
    title               VARCHAR(255) NOT NULL,
    description         TEXT,
    type                ENUM('form','survey','quiz') DEFAULT 'form',
    mode                ENUM('standard','conversational') DEFAULT 'standard',
    slug                VARCHAR(100) NOT NULL UNIQUE,
    status              ENUM('draft','active','closed','archived') DEFAULT 'draft',

    -- Access control
    is_public           TINYINT(1) DEFAULT 1,
    password            VARCHAR(255) DEFAULT NULL,

    -- Limits & scheduling
    deadline            DATETIME DEFAULT NULL,
    max_responses       INT DEFAULT NULL,
    allow_edit          TINYINT(1) DEFAULT 0,
    allow_save_resume   TINYINT(1) DEFAULT 0,

    -- Anti-spam
    limit_per_ip        TINYINT(1) DEFAULT 1,
    limit_per_cookie    TINYINT(1) DEFAULT 1,
    captcha_enabled     TINYINT(1) DEFAULT 0,

    -- Appearance & UX
    show_progress_bar   TINYINT(1) DEFAULT 1,
    show_question_numbers TINYINT(1) DEFAULT 1,
    theme_color         VARCHAR(7)   DEFAULT '#4f46e5',
    cover_image         VARCHAR(255) DEFAULT NULL,

    -- Completion
    thankyou_message    TEXT,
    redirect_url        VARCHAR(500) DEFAULT NULL,

    -- Approval workflow
    approval_required   TINYINT(1) DEFAULT 0,

    -- Quiz/score
    quiz_mode           TINYINT(1) DEFAULT 0,
    show_score          TINYINT(1) DEFAULT 1,
    passing_score       INT DEFAULT NULL,

    -- Partial saves
    allow_partial       TINYINT(1) DEFAULT 0,

    -- Bot notifications
    telegram_bot_token  VARCHAR(255) DEFAULT NULL,
    telegram_chat_id    VARCHAR(100) DEFAULT NULL,
    bale_bot_token      VARCHAR(255) DEFAULT NULL,
    bale_chat_id        VARCHAR(100) DEFAULT NULL,
    notify_message_tpl  TEXT,

    -- Metadata
    version             INT DEFAULT 1,
    response_count      INT DEFAULT 0,
    created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (admin_id) REFERENCES admin_users(id) ON DELETE CASCADE,
    INDEX idx_slug (slug),
    INDEX idx_status (status),
    INDEX idx_uuid (uuid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- 3. FORM VERSIONS (history)
-- ============================================================
CREATE TABLE IF NOT EXISTS form_versions (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    form_id     INT NOT NULL,
    version     INT NOT NULL,
    snapshot    LONGTEXT NOT NULL COMMENT 'JSON snapshot of form+questions',
    changed_by  INT NOT NULL,
    note        VARCHAR(255) DEFAULT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (form_id) REFERENCES forms(id) ON DELETE CASCADE,
    FOREIGN KEY (changed_by) REFERENCES admin_users(id),
    INDEX idx_form_version (form_id, version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- 4. QUESTIONS
-- ============================================================
CREATE TABLE IF NOT EXISTS questions (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    form_id         INT NOT NULL,
    page            INT DEFAULT 1,
    sort_order      INT DEFAULT 0,
    type            ENUM(
                        'short_text','long_text','email','phone','number','url',
                        'radio','checkbox','dropdown','likert',
                        'rating','linear_scale','matrix',
                        'date','time','datetime',
                        'file_upload','signature',
                        'section_break','statement'
                    ) NOT NULL,
    title           TEXT NOT NULL,
    description     TEXT,
    placeholder     VARCHAR(255),
    is_required     TINYINT(1) DEFAULT 0,
    -- Validation
    min_value       VARCHAR(50) DEFAULT NULL,
    max_value       VARCHAR(50) DEFAULT NULL,
    min_length      INT DEFAULT NULL,
    max_length      INT DEFAULT NULL,
    -- Quiz
    points          INT DEFAULT 0,
    -- Linear scale labels
    scale_min       INT DEFAULT 1,
    scale_max       INT DEFAULT 10,
    scale_min_label VARCHAR(100) DEFAULT NULL,
    scale_max_label VARCHAR(100) DEFAULT NULL,
    -- File upload
    allowed_types   VARCHAR(255) DEFAULT 'jpg,png,pdf,docx',
    max_file_size   INT DEFAULT 5,
    -- Conditional logic (JSON)
    conditions      TEXT DEFAULT NULL COMMENT 'JSON array of condition rules',
    -- Answer piping key
    pipe_key        VARCHAR(50) DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (form_id) REFERENCES forms(id) ON DELETE CASCADE,
    INDEX idx_form_order (form_id, page, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- 5. QUESTION OPTIONS (radio, checkbox, dropdown, matrix)
-- ============================================================
CREATE TABLE IF NOT EXISTS question_options (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    question_id INT NOT NULL,
    label       TEXT NOT NULL,
    value       VARCHAR(255),
    sort_order  INT DEFAULT 0,
    is_other    TINYINT(1) DEFAULT 0,
    score       INT DEFAULT 0 COMMENT 'For quiz mode',
    row_label   TEXT DEFAULT NULL COMMENT 'For matrix rows',
    FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE,
    INDEX idx_question (question_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- 6. RESPONSES
-- ============================================================
CREATE TABLE IF NOT EXISTS responses (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    uuid            CHAR(36) NOT NULL UNIQUE,
    form_id         INT NOT NULL,
    respondent_token CHAR(64) DEFAULT NULL COMMENT 'For save & resume',
    ip_address      VARCHAR(45),
    user_agent      TEXT,
    fingerprint     VARCHAR(128) COMMENT 'Browser fingerprint hash',
    -- Status
    status          ENUM('partial','complete','pending_approval','approved','rejected') DEFAULT 'complete',
    -- Quiz
    total_score     INT DEFAULT 0,
    -- Timestamps
    started_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    completed_at    TIMESTAMP NULL,
    -- Review
    reviewed_by     INT DEFAULT NULL,
    reviewed_at     TIMESTAMP NULL,
    review_note     TEXT,
    FOREIGN KEY (form_id) REFERENCES forms(id) ON DELETE CASCADE,
    FOREIGN KEY (reviewed_by) REFERENCES admin_users(id) ON DELETE SET NULL,
    INDEX idx_form_status (form_id, status),
    INDEX idx_fingerprint (fingerprint),
    INDEX idx_ip (ip_address)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- 7. ANSWERS
-- ============================================================
CREATE TABLE IF NOT EXISTS answers (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    response_id INT NOT NULL,
    question_id INT NOT NULL,
    value       MEDIUMTEXT,
    file_path   VARCHAR(500) DEFAULT NULL,
    score       INT DEFAULT 0,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (response_id) REFERENCES responses(id) ON DELETE CASCADE,
    FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE,
    INDEX idx_response (response_id),
    INDEX idx_question (question_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- 8. SPAM / BLOCK LOG
-- ============================================================
CREATE TABLE IF NOT EXISTS spam_log (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    form_id     INT DEFAULT NULL,
    ip_address  VARCHAR(45),
    fingerprint VARCHAR(128),
    reason      VARCHAR(100),
    blocked_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ip (ip_address),
    INDEX idx_fp (fingerprint)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- 9. FORM TEMPLATES
-- ============================================================
CREATE TABLE IF NOT EXISTS templates (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    title       VARCHAR(255) NOT NULL,
    description TEXT,
    category    VARCHAR(100),
    thumbnail   VARCHAR(255),
    snapshot    LONGTEXT NOT NULL COMMENT 'JSON form+questions',
    is_builtin  TINYINT(1) DEFAULT 0,
    created_by  INT DEFAULT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES admin_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- 10. SESSIONS (save & resume tokens)
-- ============================================================
CREATE TABLE IF NOT EXISTS resume_tokens (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    token       CHAR(64) NOT NULL UNIQUE,
    form_id     INT NOT NULL,
    response_id INT NOT NULL,
    email       VARCHAR(150) DEFAULT NULL,
    expires_at  TIMESTAMP NOT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (form_id) REFERENCES forms(id) ON DELETE CASCADE,
    FOREIGN KEY (response_id) REFERENCES responses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
