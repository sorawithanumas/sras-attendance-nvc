<?php
/**
 * หน้าเปลี่ยนรหัสผ่าน (Change Password)
 * ใช้ได้ทั้ง Admin และ Advisor
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/csrf.php';

requireLogin();

// ─── ป้องกัน Quick Access เปลี่ยนรหัสผ่าน ───
if (isset($_SESSION['quick_access']) && $_SESSION['quick_access'] === true) {
    redirect(BASE_URL . 'dashboard', 'ไม่สามารถเปลี่ยนรหัสผ่านได้ เนื่องจากคุณเข้าสู่ระบบผ่าน Quick Access', 'error');
}

$currentUser = currentUser();
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfToken();
    
    $oldPassword = $_POST['old_password'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    
    if (empty($oldPassword) || empty($newPassword) || empty($confirmPassword)) {
        $error = "กรุณากรอกข้อมูลให้ครบถ้วน";
    } elseif ($newPassword !== $confirmPassword) {
        $error = "รหัสผ่านใหม่ไม่ตรงกัน กล่องยืนยันต้องเหมือนกับรหัสผ่านใหม่";
    } elseif (strlen($newPassword) < 6) {
        $error = "รหัสผ่านใหม่ต้องมีความยาวอย่างน้อย 6 ตัวอักษร";
    } else {
        $db = getDB();
        
        // ดึง Hash ปัจจุบันจากฐานข้อมูลเพื่อตรวจสอบรหัสเดิม
        $stmt = $db->prepare("SELECT password_hash FROM users WHERE user_id = :id");
        $stmt->execute([':id' => $currentUser['user_id']]);
        $hash = $stmt->fetchColumn();
        
        if (!password_verify($oldPassword, $hash)) {
            $error = "รหัสผ่านปัจจุบันไม่ถูกต้อง";
        } else {
            // รหัสเดิมถูกต้อง ทำการ Update ด้วย Hash ใหม่
            $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
            $updateStmt = $db->prepare("UPDATE users SET password_hash = :hash WHERE user_id = :id");
            $updateStmt->execute([
                ':hash' => $newHash,
                ':id' => $currentUser['user_id']
            ]);
            
            redirect(BASE_URL . 'dashboard', 'เปลี่ยนรหัสผ่านสำเร็จแล้ว', 'success');
        }
    }
}

$pageTitle = 'เปลี่ยนรหัสผ่าน';
require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-8 col-lg-6">
        <div class="card-custom">
            <h4 class="mb-4 text-primary" style="color: var(--primary-purple) !important;">
                <i class="bi bi-key"></i> เปลี่ยนรหัสผ่านของคุณ
            </h4>
            
            <?php if ($error): ?>
                <div class="alert alert-danger d-flex align-items-center gap-2">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                    <div><?= sanitize($error) ?></div>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="">
                <?= csrfField() ?>
                
                <div class="mb-3">
                    <label for="old_password" class="form-label text-secondary small">รหัสผ่านปัจจุบัน</label>
                    <input type="password" class="form-control form-control-custom" id="old_password" name="old_password" required>
                </div>
                
                <hr class="text-secondary opacity-25 my-4">
                
                <div class="mb-3">
                    <label for="new_password" class="form-label text-secondary small">รหัสผ่านใหม่ (ต้อง 6 ตัวอักษรขึ้นไป)</label>
                    <input type="password" class="form-control form-control-custom" id="new_password" name="new_password" required minlength="6">
                </div>
                
                <div class="mb-4">
                    <label for="confirm_password" class="form-label text-secondary small">ยืนยันรหัสผ่านใหม่</label>
                    <input type="password" class="form-control form-control-custom" id="confirm_password" name="confirm_password" required minlength="6">
                </div>
                
                <div class="d-flex justify-content-between align-items-center">
                    <a href="<?= BASE_URL ?>dashboard" class="btn btn-light"><i class="bi bi-arrow-left"></i> กลับหน้าหลัก</a>
                    <button type="submit" class="btn btn-primary-custom"><i class="bi bi-save"></i> บันทึกรหัสผ่านใหม่</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
