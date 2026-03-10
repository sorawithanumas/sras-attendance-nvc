<?php
/**
 * หน้าล็อกอิน (Login Page)
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/rate_limit.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/functions.php';

// ถ้า Login อยู่แล้ว ให้ redirect ไป Dashboard
if (isLoggedIn()) {
    header('Location: ' . BASE_URL . 'dashboard');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    // ตรวจสอบ CSRF
    if (!validateCsrfToken()) {
        $error = "Session หมดอายุ หรือ Token ไม่ถูกต้อง กรุณาลองใหม่";
    } else {
        $ip = getClientIP();

        // ตรวจสอบ Brute-force Limit (ไม่เกิน 5 ครั้ง/15 นาที)
        if (!checkLoginRateLimit($ip)) {
            $error = "คุณพยายามเข้าสู่ระบบผิดพลาดเกินกำหนด กรุณารอสักครู่ (15 นาที) แล้วลองใหม่";
        } elseif (empty($username) || empty($password)) {
            $error = "กรุณากรอกชื่อผู้ใช้และรหัสผ่าน";
        } else {
            // ดำเนินการล็อกอิน
            $result = login($username, $password);

            // บันทึก Log การล็อกอิน
            recordLoginAttempt($ip, $username, $result['success']);

            if ($result['success']) {
                // ถ้า admin ล็อกอินด้วยรหัสผ่าน admin1234 (เพิ่งลงระบบ) ควรเตือนให้เปลี่ยน
                if ($username === 'admin' && $password === 'admin1234') {
                    redirect(BASE_URL . 'change_password', 'กรุณาเปลี่ยนรหัสผ่านเพื่อความปลอดภัย', 'warning');
                }

                redirect(BASE_URL . 'dashboard', 'เข้าสู่ระบบสำเร็จ! ยินดีต้อนรับ ' . $result['user']['full_name']);
            } else {
                $error = $result['error'];
            }
        }
    }
}

$pageTitle = 'เข้าสู่ระบบ';
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?> | DBTech</title>
    <!-- Fonts & Bootstrap -->
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css" rel="stylesheet">
    <link href="<?= BASE_URL ?>assets/css/style.css" rel="stylesheet">
    <style>
        body {
            background: var(--gradient-navbar);
        }

        .login-page {
            background: transparent;
        }

        .login-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
        }
    </style>
</head>

<body>

    <div class="login-page">
        <div class="login-card animate__animated animate__fadeInUp">
            <img src="<?= BASE_URL ?>assets/img/DBT-Logo.png" alt="DBTech Logo" class="logo mb-4"
                style="height: 120px; object-fit: contain;">
            <h1>ระบบเช็คชื่อกิจกรรมซ่อมเสริม</h1>
            <p class="subtitle">แผนกวิชาเทคโนโลยีธุรกิจดิจิทัล</p>

            <?php if ($error): ?>
                <div class="alert alert-danger d-flex align-items-center gap-2 text-start p-3 rounded-3"
                    style="font-size: 14px;">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                    <div><?= sanitize($error) ?></div>
                </div>
            <?php endif; ?>

            <?php $flash = getFlashMessage();
            if ($flash): ?>
                <div class="alert <?= $flash['type'] === 'success' ? 'alert-success' : ($flash['type'] === 'warning' ? 'alert-warning' : 'alert-danger') ?> d-flex align-items-center gap-2 text-start p-3 rounded-3"
                    style="font-size: 14px;">
                    <i class="bi <?= $flash['type'] === 'success' ? 'bi-check-circle-fill' : 'bi-info-circle-fill' ?>"></i>
                    <div><?= sanitize($flash['message']) ?></div>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <?= csrfField() ?>
                <div class="mb-3 text-start">
                    <label for="username" class="form-label text-secondary small mb-1">ชื่อผู้ใช้งาน</label>
                    <div class="input-group">
                        <span class="input-group-text bg-white border-end-0 text-secondary"><i
                                class="bi bi-person"></i></span>
                        <input type="text" class="form-control form-control-custom border-start-0 ps-0" id="username"
                            name="username" placeholder="Username" required autofocus
                            value="<?= isset($_POST['username']) ? sanitize($_POST['username']) : '' ?>">
                    </div>
                </div>
                <div class="mb-4 text-start">
                    <label for="password" class="form-label text-secondary small mb-1">รหัสผ่าน</label>
                    <div class="input-group">
                        <span class="input-group-text bg-white border-end-0 text-secondary"><i
                                class="bi bi-key"></i></span>
                        <input type="password" class="form-control form-control-custom border-start-0 ps-0"
                            id="password" name="password" placeholder="Password" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary-custom w-100 fs-5 mb-3"><i
                        class="bi bi-box-arrow-in-right"></i> เข้าสู่ระบบ</button>
            </form>

            <hr class="text-secondary opacity-25">

            <p class="text-muted small mb-0">
                <i class="bi bi-info-circle"></i> สำหรับครูที่ปรึกษาที่เข้าผ่าน <strong>Quick Access Link</strong> (สแกน
                QR) ไม่ต้องล็อกอินในหน้านี้
            </p>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>