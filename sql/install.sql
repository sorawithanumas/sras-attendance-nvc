-- ============================================================
-- ระบบเช็คชื่อกิจกรรมซ่อมเสริม (Summer Remedial Activity System)
-- install.sql — สร้างตาราง + Indexes + Seed Data
-- Version: 1.4 | วันที่: 9 มีนาคม 2569
-- ============================================================

-- ตั้งค่าเขตเวลาและ Character Set ให้ตรงกับ Server ทั่วไป
SET time_zone = "+07:00";
/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

-- ระบุฐานข้อมูลที่จะใช้งาน
USE `dbtnvcco_dbt483`;

-- ============================================================
-- 1. ตาราง users (ครูที่ปรึกษา / ผู้ดูแลระบบ)
-- ============================================================
CREATE TABLE IF NOT EXISTS `users` (
    `user_id` INT AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `full_name` VARCHAR(150) NOT NULL,
    `role` ENUM('admin', 'advisor') NOT NULL DEFAULT 'advisor',
    `quick_token` VARCHAR(64) UNIQUE DEFAULT NULL,
    `token_expires_at` DATETIME DEFAULT NULL,
    `token_expiry_mode` ENUM('term', 'custom', 'never') NOT NULL DEFAULT 'term',
    `can_check_all` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'ครูเวร: สามารถเช็คชื่อเด็กทุกกลุ่มได้',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 2. ตาราง activity_terms (ช่วงกิจกรรม)
-- ============================================================
CREATE TABLE IF NOT EXISTS `activity_terms` (
    `term_id` INT AUTO_INCREMENT PRIMARY KEY,
    `term_name` VARCHAR(255) NOT NULL,
    `start_date` DATE NOT NULL,
    `end_date` DATE NOT NULL,
    `excluded_dates` TEXT DEFAULT NULL COMMENT 'JSON array of excluded dates',
    `pass_percentage` INT NOT NULL DEFAULT 80,
    `volunteer_hours` INT NOT NULL DEFAULT 30 COMMENT 'จำนวนชั่วโมงจิตอาสารวมที่ต้องทำใน Term นี้',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 3. ตาราง students (รายชื่อนักศึกษา)
-- ============================================================
CREATE TABLE IF NOT EXISTS `students` (
    `student_id` INT AUTO_INCREMENT PRIMARY KEY,
    `order_number` INT NOT NULL DEFAULT 0,
    `full_name` VARCHAR(200) NOT NULL,
    `level_year` VARCHAR(20) NOT NULL,
    `term_status` VARCHAR(20) DEFAULT NULL,
    `volunteer_hours` INT NOT NULL DEFAULT 30,
    `advisor_id` INT NOT NULL,
    `activity_term_id` INT NOT NULL,
    `is_deleted` TINYINT(1) NOT NULL DEFAULT 0,
    FOREIGN KEY (`advisor_id`) REFERENCES `users`(`user_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    FOREIGN KEY (`activity_term_id`) REFERENCES `activity_terms`(`term_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    INDEX `idx_advisor` (`advisor_id`),
    INDEX `idx_term` (`activity_term_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 4. ตาราง attendance_records (บันทึกการเข้ากิจกรรม)
-- ============================================================
CREATE TABLE IF NOT EXISTS `attendance_records` (
    `record_id` INT AUTO_INCREMENT PRIMARY KEY,
    `student_id` INT NOT NULL,
    `activity_date` DATE NOT NULL,
    `session` ENUM('morning', 'afternoon') NOT NULL,
    `status` TINYINT NOT NULL DEFAULT 0 COMMENT '1=มา, 0=ขาด, 2=ลาป่วย, 3=ลากิจ',
    `marked_by` INT NOT NULL,
    `marked_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`student_id`) REFERENCES `students`(`student_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    FOREIGN KEY (`marked_by`) REFERENCES `users`(`user_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    UNIQUE KEY `uk_student_date_session` (`student_id`, `activity_date`, `session`),
    INDEX `idx_date` (`activity_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 5. ตาราง attendance_logs (ประวัติการแก้ไขเช็คชื่อ — Audit Trail)
-- ============================================================
CREATE TABLE IF NOT EXISTS `attendance_logs` (
    `log_id` INT AUTO_INCREMENT PRIMARY KEY,
    `record_id` INT NOT NULL,
    `old_status` TINYINT(1) NOT NULL,
    `new_status` TINYINT(1) NOT NULL,
    `changed_by` INT NOT NULL,
    `changed_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`record_id`) REFERENCES `attendance_records`(`record_id`) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (`changed_by`) REFERENCES `users`(`user_id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 6. ตาราง login_attempts (บันทึกการพยายาม Login — Rate Limiting)
-- ============================================================
CREATE TABLE IF NOT EXISTS `login_attempts` (
    `attempt_id` INT AUTO_INCREMENT PRIMARY KEY,
    `ip_address` VARCHAR(45) NOT NULL,
    `username` VARCHAR(50) NOT NULL,
    `attempted_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `success` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1=สำเร็จ, 0=ล้มเหลว',
    INDEX `idx_ip_time` (`ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Seed Data
-- ============================================================

-- บัญชี Admin เริ่มต้น (admin / admin1234)
-- password_hash = bcrypt('admin1234')
INSERT INTO `users` (`username`, `password_hash`, `full_name`, `role`) VALUES
('admin', '$2y$10$8K1p/a0dL1LXMIgoEDFrwOfMQkf7EqGE0SWRAUI1c.3TO0sXzIhXa', 'ผู้ดูแลระบบ', 'admin');

-- ช่วงกิจกรรมตัวอย่าง
INSERT INTO `activity_terms` (`term_name`, `start_date`, `end_date`, `excluded_dates`, `pass_percentage`, `is_active`) VALUES
('กิจกรรมเข้าแถวเคารพธงชาติ และกิจกรรมจิตอาสา', '2569-03-09', '2569-03-20', '["2569-03-15","2569-03-16"]', 80, 1);
