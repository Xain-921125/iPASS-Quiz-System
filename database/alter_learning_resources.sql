-- ============================================================
-- 更新 learning_resources 資料表
-- 新增 created_by 欄位（記錄新增者，控制編輯/刪除權限）
-- ============================================================
USE `ipass_quiz`;

-- 新增 created_by 欄位
ALTER TABLE `learning_resources`
    ADD COLUMN `created_by` INT UNSIGNED NULL DEFAULT NULL
        COMMENT '新增者 user_id（NULL = 系統初始資料）'
        AFTER `is_active`,
    ADD INDEX `idx_created_by` (`created_by`);