<?php
/**
 * CSRF Protection — สร้างและตรวจสอบ CSRF Token
 */

/**
 * สร้าง CSRF Token เก็บใน Session
 */
function generateCsrfToken(): string {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * สร้าง hidden input field สำหรับ form
 */
function csrfField(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(generateCsrfToken()) . '">';
}

/**
 * ตรวจสอบ CSRF Token จาก POST request
 */
function validateCsrfToken(): bool {
    if (session_status() === PHP_SESSION_NONE) session_start();
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    return !empty($token) && hash_equals($_SESSION['csrf_token'] ?? '', $token);
}

/**
 * ตรวจสอบ + ตอบกลับ error ถ้าไม่ผ่าน (สำหรับ AJAX)
 */
function requireCsrfToken(): void {
    if (!validateCsrfToken()) {
        http_response_code(403);
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
            header('Content-Type: application/json');
            die(json_encode(['success' => false, 'error' => 'CSRF token ไม่ถูกต้อง']));
        }
        die('CSRF token ไม่ถูกต้อง — กรุณารีเฟรชหน้าแล้วลองใหม่');
    }
}
