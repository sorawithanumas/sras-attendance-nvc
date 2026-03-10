<?php
/**
 * Quick Access Portal
 * ตรวจสอบ Token และบังคับ Login ให้ Advisor อัตโนมัติ (ตาม SRS FR-07)
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/token_auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/rate_limit.php';

$token = $_GET['t'] ?? '';

// ถ้าไม่มี Token แระบุใน URL เลย
if (empty($token)) {
    redirect(BASE_URL . 'login');
}

// ตรวจสอบ Rate Limit ก่อน (ป้องกันการสุ่ม Token)
$ip = getClientIP();
if (!checkQuickAccessRateLimit($ip)) {
    // โดนแบนชั่วคราวจากการเดาลิงก์
    die("IP ของคุณถูกระงับชั่วคราวจากการเข้าใช้งาน Quick Link บ่อยเกินไป กรุณารอ 1 นาที");
}

// ไปที่ฐานข้อมูลตรวจสอบ Token
$db = getDB();

try {
    // ใช้ฟังก์ชันจาก token_auth.php (ที่จะจัดการเช็ค expiry และ active term ให้)
    $user = validateQuickToken($token);
    
    // ถ้า Token ถูกต้อง ระบบจะคืนค่าข้อมูล User กลับมา
    if ($user) {
        // ทำการสร้าง Session Login ให้ผู้ใช้คนนี้ทันที
        session_regenerate_id(true); // ป้องกัน Session Fixation
        $_SESSION['user_id'] = $user['user_id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['can_check_all'] = (int)($user['can_check_all'] ?? 0);
        $_SESSION['logged_in'] = true;
        $_SESSION['quick_access'] = true; // Flag for restricted actions

        // Redirect ไปหน้าเช็คชื่อ พร้อมส่งข้อความต้อนรับ
        redirect(BASE_URL . 'attendance', "เข้าสู่ระบบอัตโนมัติสำเร็จ! ยินดีต้อนรับ {$user['full_name']}", 'success');
    }
    
} catch (Exception $e) {
    // ถ้ารหัสผิด หรือหมดอายุ (Exception มาจาก validateQuickToken())
    // บันทึกความล้มเหลวเพื่อใช้นับ Rate Limit
    recordQuickAccessAttempt($ip);
    
    // ส่งไปหาหน้า Login กติ พร้อมแจ้ง Error
    redirect(BASE_URL . 'login', "ลิงก์เช็คชื่ออัตโนมัติใช้งานไม่ได้: " . $e->getMessage() . " กรุณาเข้าสู่ระบบด้วยรหัสผ่าน", 'error');
}

// เผื่อหลุดมาถึงตรงนี้
redirect(BASE_URL . 'login');
