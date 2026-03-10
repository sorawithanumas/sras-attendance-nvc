<?php
/**
 * Token Authentication — Quick Access Link validation
 */

require_once __DIR__ . '/../config/database.php';

/**
 * ตรวจสอบ Quick Access Token
 * คืนข้อมูล user ถ้า token ถูกต้องและยังไม่หมดอายุ, คืน null ถ้าไม่ผ่าน
 */
function validateQuickToken(string $token): ?array {
    if (empty($token) || strlen($token) !== 32) {
        throw new Exception("รูปแบบ Token ไม่ถูกต้อง");
    }

    $db = getDB();
    $stmt = $db->prepare("
        SELECT u.user_id, u.username, u.full_name, u.role, u.token_expires_at, u.token_expiry_mode, u.can_check_all
        FROM users u
        WHERE u.quick_token = :token AND u.role = 'advisor'
        LIMIT 1
    ");
    $stmt->execute([':token' => $token]);
    $user = $stmt->fetch();

    if (!$user) {
        throw new Exception("ไม่พบครูที่ปรึกษาที่ผูกกับลิงก์นี้ หรือลิงก์ถูกยกเลิกไปแล้ว");
    }

    // ตรวจสอบวันหมดอายุตาม mode
    switch ($user['token_expiry_mode']) {
        case 'custom':
            // กำหนดวันเอง — ตรวจจาก token_expires_at
            if ($user['token_expires_at'] && strtotime($user['token_expires_at']) < time()) {
                throw new Exception("ลิงก์นี้หมดอายุการใช้งานแล้ว (เกินเวลาที่กำหนด)");
            }
            break;

        case 'term':
            // หมดอายุตาม Term — ตรวจว่ามี active term หรือไม่
            $termStmt = $db->prepare("SELECT COUNT(*) FROM activity_terms WHERE is_active = 1");
            $termStmt->execute();
            if ($termStmt->fetchColumn() == 0) {
                throw new Exception("ขณะนี้ยังไม่มีช่วงกิจกรรมที่เปิดใช้งาน (Active Term) จึงเข้าสู่ระบบด้วยลิงก์ไม่ได้");
            }
            break;

        case 'never':
            // ไม่หมดอายุ — ผ่านเลย
            break;
    }

    return $user;
}
