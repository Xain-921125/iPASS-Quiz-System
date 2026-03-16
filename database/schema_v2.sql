-- ============================================================
-- iPASS AI 應用規劃師 — 資料庫 Schema v2
-- 新增：帳號系統、考試記錄、詳細作答記錄
-- ============================================================
CREATE DATABASE IF NOT EXISTS `ipass_quiz`
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `ipass_quiz`;

-- ── 1. 考題主表（不變）──────────────────────────────────────
CREATE TABLE IF NOT EXISTS `questions` (
    `id`              INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    `question_text`   TEXT             NOT NULL,
    `option_a`        VARCHAR(500)     NOT NULL DEFAULT '',
    `option_b`        VARCHAR(500)     NOT NULL DEFAULT '',
    `option_c`        VARCHAR(500)     NOT NULL DEFAULT '',
    `option_d`        VARCHAR(500)     NOT NULL DEFAULT '',
    `correct_answer`  CHAR(1)          NOT NULL,
    `explanation`     TEXT             NOT NULL DEFAULT '',
    `category`        VARCHAR(100)     NOT NULL DEFAULT 'AI應用規劃師初級',
    `difficulty`      TINYINT UNSIGNED NOT NULL DEFAULT 1,
    `source_url`      VARCHAR(500)     NOT NULL DEFAULT '',
    `is_active`       TINYINT(1)       NOT NULL DEFAULT 1,
    `created_at`      DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`      DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_question_text` (question_text(255)),
    INDEX `idx_category`   (`category`),
    INDEX `idx_is_active`  (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 2. 使用者帳號表 ──────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `users` (
    `id`            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `username`      VARCHAR(80)   NOT NULL COMMENT '帳號（唯一）',
    `display_name`  VARCHAR(100)  NOT NULL DEFAULT '' COMMENT '顯示名稱',
    `password_hash` VARCHAR(255)  NOT NULL COMMENT '密碼 bcrypt 雜湊',
    `created_at`    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_login`    DATETIME      NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 3. 考試場次表（每次開始作答 = 一場考試）────────────────
CREATE TABLE IF NOT EXISTS `exams` (
    `id`            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `user_id`       INT UNSIGNED  NOT NULL COMMENT '作答者',
    `category`      VARCHAR(100)  NOT NULL COMMENT '科目',
    `status`        ENUM('in_progress','completed','timeout') NOT NULL DEFAULT 'in_progress',
    `total_q`       TINYINT       NOT NULL DEFAULT 50 COMMENT '總題數',
    `correct_count` TINYINT       NOT NULL DEFAULT 0  COMMENT '答對題數',
    `score`         DECIMAL(5,2)  NOT NULL DEFAULT 0  COMMENT '分數（百分制）',
    `time_limit`    SMALLINT      NOT NULL DEFAULT 75  COMMENT '限制時間（分鐘）',
    `time_spent`    SMALLINT      NOT NULL DEFAULT 0   COMMENT '實際耗時（分鐘）',
    `started_at`    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `finished_at`   DATETIME      NULL,
    PRIMARY KEY (`id`),
    INDEX `idx_user_id`  (`user_id`),
    INDEX `idx_status`   (`status`),
    CONSTRAINT `fk_exam_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 4. 考試題目清單（每場考試隨機抽的 50 題及選項順序）─────
CREATE TABLE IF NOT EXISTS `exam_questions` (
    `id`            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `exam_id`       INT UNSIGNED  NOT NULL,
    `question_id`   INT UNSIGNED  NOT NULL,
    `order_no`      TINYINT       NOT NULL COMMENT '此場考試的出題順序',
    `shuffled_opts` VARCHAR(20)   NOT NULL DEFAULT 'ABCD' COMMENT '打亂後選項對應原始ABCD的順序',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_exam_q` (`exam_id`, `question_id`),
    CONSTRAINT `fk_eq_exam` FOREIGN KEY (`exam_id`)     REFERENCES `exams`(`id`)     ON DELETE CASCADE,
    CONSTRAINT `fk_eq_q`    FOREIGN KEY (`question_id`) REFERENCES `questions`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 5. 作答記錄表（每題的作答詳情）─────────────────────────
CREATE TABLE IF NOT EXISTS `answer_logs` (
    `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `exam_id`         INT UNSIGNED    NOT NULL,
    `user_id`         INT UNSIGNED    NOT NULL,
    `question_id`     INT UNSIGNED    NOT NULL,
    `user_answer`     CHAR(1)         NULL     COMMENT '學生作答（未答為NULL）',
    `correct_answer`  CHAR(1)         NOT NULL COMMENT '正確答案（記錄當下快照）',
    `is_correct`      TINYINT(1)      NOT NULL DEFAULT 0,
    `answered_at`     DATETIME        NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_exam_q_log` (`exam_id`, `question_id`),
    INDEX `idx_user_id`   (`user_id`),
    INDEX `idx_exam_id`   (`exam_id`),
    CONSTRAINT `fk_log_exam` FOREIGN KEY (`exam_id`)     REFERENCES `exams`(`id`)     ON DELETE CASCADE,
    CONSTRAINT `fk_log_user` FOREIGN KEY (`user_id`)     REFERENCES `users`(`id`)     ON DELETE CASCADE,
    CONSTRAINT `fk_log_q`    FOREIGN KEY (`question_id`) REFERENCES `questions`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 統計視圖 ─────────────────────────────────────────────────
CREATE OR REPLACE VIEW `v_user_exam_stats` AS
SELECT
    u.id            AS user_id,
    u.display_name,
    COUNT(e.id)     AS exam_count,
    ROUND(AVG(e.score), 1)  AS avg_score,
    MAX(e.score)    AS best_score,
    SUM(CASE WHEN e.score >= 60 THEN 1 ELSE 0 END) AS pass_count
FROM users u
LEFT JOIN exams e ON e.user_id = u.id AND e.status = 'completed'
GROUP BY u.id, u.display_name;