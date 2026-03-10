<?php
/**
 * Authentication — Login / Logout / Session Guard
 */

session_start();

require_once __DIR__ . '/../config/database.php';

/**
 * เข้าสู่ระบบ
 */
function login(string $username, string $password): array {
    $db = getDB();
    $stmt = $db->prepare("SELECT user_id, username, password_hash, full_name, role, can_check_all FROM users WHERE username = :username LIMIT 1");
    $stmt->execute([':username' => $username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        // Login สำเร็จ → สร้าง Session
        session_regenerate_id(true);
        $_SESSION['user_id']       = $user['user_id'];
        $_SESSION['username']      = $user['username'];
        $_SESSION['full_name']     = $user['full_name'];
        $_SESSION['role']          = $user['role'];
        $_SESSION['can_check_all'] = (int)$user['can_check_all'];
        $_SESSION['logged_in']     = true;
        return ['success' => true, 'user' => $user];
    }

    return ['success' => false, 'error' => 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง'];
}

/**
 * ออกจากระบบ
 */
function logout(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']
        );
    }
    session_destroy();
}

/**
 * ตรวจสอบว่า Login อยู่หรือไม่
 */
function isLoggedIn(): bool {
    return isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true;
}

/**
 * ตรวจสอบว่าเป็น Admin หรือไม่
 */
function isAdmin(): bool {
    return isLoggedIn() && isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

/**
 * Guard: ต้อง Login ก่อนถึงจะเข้าหน้านี้ได้
 */
function requireLogin(): void {
    if (!isLoggedIn()) {
        header('Location: ' . BASE_URL . 'login');
        exit;
    }
}

/**
 * Guard: ต้องเป็น Admin เท่านั้น
 */
function requireAdmin(): void {
    requireLogin();
    if (!isAdmin()) {
        http_response_code(403);
        die('คุณไม่มีสิทธิ์เข้าถึงหน้านี้');
    }
}

/**
 * ดึงข้อมูล User ปัจจุบัน
 */
function currentUser(): ?array {
    if (!isLoggedIn()) return null;
    return [
        'user_id'       => $_SESSION['user_id'],
        'username'      => $_SESSION['username'],
        'full_name'     => $_SESSION['full_name'],
        'role'          => $_SESSION['role'],
        'can_check_all' => $_SESSION['can_check_all'] ?? 0,
    ];
}
