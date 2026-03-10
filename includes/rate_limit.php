<?php
/**
 * Rate Limiting — ป้องกัน Brute-force Login + Quick Access guessing
 */

require_once __DIR__ . '/../config/database.php';

/**
 * ตรวจสอบว่า IP นี้ login ผิดเกิน 5 ครั้งใน 15 นาทีหรือไม่
 */
function checkLoginRateLimit(string $ip): bool {
    $db = getDB();
    $stmt = $db->prepare("
        SELECT COUNT(*) FROM login_attempts
        WHERE ip_address = :ip AND success = 0 AND attempted_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)
    ");
    $stmt->execute([':ip' => $ip]);
    return $stmt->fetchColumn() < 5;  // true = ยังไม่เกิน
}

/**
 * ตรวจสอบว่า IP นี้เข้า quick.php เกิน 30 ครั้งใน 1 นาทีหรือไม่
 */
function checkQuickAccessRateLimit(string $ip): bool {
    $db = getDB();
    $stmt = $db->prepare("
        SELECT COUNT(*) FROM login_attempts
        WHERE ip_address = :ip AND username = '__quick_access__' AND attempted_at > DATE_SUB(NOW(), INTERVAL 1 MINUTE)
    ");
    $stmt->execute([':ip' => $ip]);
    return $stmt->fetchColumn() < 30;
}

/**
 * บันทึก Login attempt
 */
function recordLoginAttempt(string $ip, string $username, bool $success): void {
    $db = getDB();
    $stmt = $db->prepare("
        INSERT INTO login_attempts (ip_address, username, success) VALUES (:ip, :username, :success)
    ");
    $stmt->execute([
        ':ip'       => $ip,
        ':username' => $username,
        ':success'  => $success ? 1 : 0,
    ]);
}

/**
 * บันทึก Quick Access attempt
 */
function recordQuickAccessAttempt(string $ip): void {
    recordLoginAttempt($ip, '__quick_access__', false);
}

/**
 * ดึง IP จริงของ client
 */
function getClientIP(): string {
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        return trim($ips[0]);
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}
