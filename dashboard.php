<?php
/**
 * Dashboard (หน้าหลัก)
 * แสดง Summary Cards สลับตาม Role (Admin / Advisor)
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

requireLogin();

$db = getDB();
$currentUser = currentUser();
$errorHtml = '';

$pageTitle = 'หน้าหลัก';
require_once __DIR__ . '/includes/header.php';

// วิดเจ็ตข้อมูลต่างๆ
$stats = [
    'active_term' => null,
    'total_advisors' => 0,
    'total_students' => 0,
    'attendance_rate_today' => 0,
    'today_present' => 0,
    'today_absent' => 0,
    'my_students' => 0,
    'my_present_today' => 0,
    'my_absent_today' => 0
];

// ดึง Term ล่าสุดที่ Active
$stmtActive = $db->query("SELECT term_id, term_name FROM activity_terms WHERE is_active = 1 LIMIT 1");
$stats['active_term'] = $stmtActive->fetch();

if (!$stats['active_term'] && isAdmin()) {
    $errorHtml .= '<div class="alert alert-warning mb-4">
        <i class="bi bi-gear-fill me-2"></i> ยังไม่ได้ตั้งค่าช่วงกิจกรรม! 
        <a href="' . BASE_URL . 'admin/settings" class="alert-link ms-2">ไปที่หน้าตั้งค่า</a>
    </div>';
}

$today = date('Y-m-d');

// ====== Admin View ======
if (isAdmin()) {
    // 1. จำนวนครู
    $stats['total_advisors'] = $db->query("SELECT COUNT(*) FROM users WHERE role = 'advisor'")->fetchColumn();

    // 2. จำนวนนักเรียน (ไม่โดนลบ)
    if ($stats['active_term']) {
        $stmtStu = $db->prepare("SELECT COUNT(*) FROM students WHERE is_deleted = 0 AND activity_term_id = :tid");
        $stmtStu->execute([':tid' => $stats['active_term']['term_id']]);
        $stats['total_students'] = $stmtStu->fetchColumn();
    } else {
        $stats['total_students'] = $db->query("SELECT COUNT(*) FROM students WHERE is_deleted = 0")->fetchColumn();
    }

    // 3. แจ้งเตือน: ให้นำเข้าเด็ก
    if ($stats['total_students'] == 0 && $stats['active_term']) {
        $errorHtml .= '<div class="alert alert-info mb-4">
            <i class="bi bi-upload justify-content-center me-2"></i> ยังไม่มีรายชื่อนักศึกษาในระบบ! 
            <a href="' . BASE_URL . 'admin/import" class="alert-link ms-2">ไปที่หน้านำเข้ารายชื่อ CSV</a>
        </div>';
    }

    // 4. อัตราการเข้าร่วมวันนี้ (เปอร์เซ็นต์ มา = 1, ขาด = 0)
    // สำหรับรอบเช้าและบ่ายรวมกัน ของเด็กทุกคน
    $stmtRate = $db->prepare("
        SELECT COUNT(*) as total_records, SUM(status) as total_present 
        FROM attendance_records 
        WHERE activity_date = :today
    ");
    $stmtRate->execute([':today' => $today]);
    $rateRow = $stmtRate->fetch();
    
    if ($rateRow && $rateRow['total_records'] > 0) {
        $stats['attendance_rate_today'] = round(($rateRow['total_present'] / $rateRow['total_records']) * 100, 1);
    }
} 
// ====== Advisor View ======
else {
    if ($stats['active_term']) {
        // หาเด็กของครูคนนี้ใน Term ที่ active อยู่
        $stmtMyStu = $db->prepare("SELECT COUNT(*) FROM students WHERE advisor_id = :uid AND activity_term_id = :tid AND is_deleted = 0");
        $stmtMyStu->execute([
            ':uid' => $currentUser['user_id'],
            ':tid' => $stats['active_term']['term_id']
        ]);
        $stats['my_students'] = $stmtMyStu->fetchColumn();

        // แจ้งเตือน: ไม่มีเด็กให้เช็ค
        if ($stats['my_students'] == 0) {
            $errorHtml .= '<div class="alert alert-info mb-4">
                <i class="bi bi-info-circle-fill me-2"></i> คุณยังไม่มีรายชื่อนักศึกษาในความดูแลของช่วงกิจกรรมนี้ กรุณาติดต่อผู้ดูแลระบบแผนก
            </div>';
        }

        // หาสรุปเช็คชื่อวันนี้ของเด็กในห้อง (รวมทุก session)
        $stmtTodayStatus = $db->prepare("
            SELECT status, COUNT(*) as cnt 
            FROM attendance_records ar
            JOIN students s ON ar.student_id = s.student_id
            WHERE ar.activity_date = :today AND s.advisor_id = :uid AND s.is_deleted = 0
            GROUP BY status
        ");
        $stmtTodayStatus->execute([':today' => $today, ':uid' => $currentUser['user_id']]);
        
        while ($row = $stmtTodayStatus->fetch()) {
            if ($row['status'] == 1) $stats['my_present_today'] = $row['cnt'];
            else $stats['my_absent_today'] = $row['cnt'];
        }
    } else {
        $errorHtml .= '<div class="alert alert-secondary mb-4">
            <i class="bi bi-calendar-x me-2"></i> ขณะนี้ไม่มีช่วงกิจกรรมใดเปิดให้เช็คชื่อ (ยังไม่ถึงเวลา หรือจบรอบไปแล้ว)
        </div>';
    }
}
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h3 class="fw-bold mb-1" style="color: var(--primary-purple);">หน้าหลักภาพรวม</h3>
        <p class="text-secondary mb-0">ยินดีต้อนรับ, ครู<?= sanitize($currentUser['full_name']) ?></p>
    </div>
    
    <div class="text-end d-none d-sm-block">
        <h5 class="mb-0 fw-bold"><?= formatThaiDate($today) ?></h5>
        <?php if ($stats['active_term']): ?>
            <span class="badge" style="background: var(--gradient-navbar);"><?= sanitize($stats['active_term']['term_name']) ?></span>
        <?php else: ?>
            <span class="badge bg-secondary">นอกระยะเวลากิจกรรม</span>
        <?php endif; ?>
    </div>
</div>

<!-- Errors & Warnings -->
<?= $errorHtml ?>

<!-- Widgets -->
<div class="row g-4 mb-4">
    <?php if (isAdmin()): ?>
        <!-- วิดเจ็ตของ Admin -->
        <div class="col-sm-6 col-lg-3">
            <div class="card-custom h-100 d-flex flex-column text-center px-2 py-3">
                <div class="text-secondary mb-2"><i class="bi bi-person-badge fs-2"></i></div>
                <div class="fs-1 fw-bold" style="color: var(--primary-purple);"><?= number_format($stats['total_advisors']) ?></div>
                <div class="text-secondary small fw-medium text-uppercase mt-1">ครูที่ปรึกษาทั้งหมด</div>
            </div>
        </div>
        
        <div class="col-sm-6 col-lg-3">
            <div class="card-custom h-100 d-flex flex-column text-center px-2 py-3">
                <div class="text-secondary mb-2"><i class="bi bi-people fs-2"></i></div>
                <div class="fs-1 fw-bold" style="color: var(--primary-purple);"><?= number_format($stats['total_students']) ?></div>
                <div class="text-secondary small fw-medium text-uppercase mt-1">นักเรียนทั้งหมดในระบบ</div>
            </div>
        </div>

        <div class="col-sm-6 col-lg-3">
            <div class="card-custom h-100 d-flex flex-column text-center px-2 py-3">
                <div class="text-success mb-2"><i class="bi bi-graph-up-arrow fs-2"></i></div>
                <div class="fs-1 fw-bold text-success"><?= number_format($stats['attendance_rate_today'], 1) ?>%</div>
                <div class="text-secondary small fw-medium mt-1">การเข้าร่วมกิจกรรมวันนี้</div>
            </div>
        </div>

        <div class="col-sm-6 col-lg-3">
            <div class="card-custom h-100 p-4 d-flex align-items-center justify-content-center" style="background: var(--gradient-navbar); color: white;">
                <div class="text-center w-100">
                    <h5 class="fw-bold mb-3 text-white">ช่วงกิจกรรมปัจจุบัน</h5>
                    <p class="mb-0 small opacity-75">
                        <?= $stats['active_term'] ? sanitize($stats['active_term']['term_name']) : 'ยังไม่ได้ตั้งค่า' ?>
                    </p>
                </div>
            </div>
        </div>
    <?php else: ?>
        <!-- วิดเจ็ตของ Advisor -->
        <div class="col-sm-6 col-md-4">
            <div class="card-custom h-100 text-center">
                <div class="text-secondary mb-2"><i class="bi bi-people-fill fs-1"></i></div>
                <h3 class="fw-bold text-dark"><?= number_format($stats['my_students']) ?></h3>
                <p class="text-secondary small mb-0">นักเรียนในที่ปรึกษา</p>
            </div>
        </div>
        
        <div class="col-sm-6 col-md-4">
            <div class="card-custom h-100 text-center">
                <div class="text-success mb-2"><i class="bi bi-check-circle-fill fs-1"></i></div>
                <h3 class="fw-bold text-success"><?= number_format($stats['my_present_today']) ?></h3>
                <p class="text-secondary small mb-0">มา (ครั้ง) ประจำวันนี้</p>
            </div>
        </div>

        <div class="col-sm-12 col-md-4">
            <div class="card-custom h-100 p-0 overflow-hidden d-flex flex-column">
                <div class="p-4 text-center flex-grow-1 d-flex flex-column align-items-center justify-content-center" style="background: var(--gradient-navbar); color: white;">
                    <i class="bi bi-check2-square fs-1 mb-2"></i>
                    <h5 class="fw-bold text-white mb-0">เมนูลัด</h5>
                </div>
                <!-- Shortcut Buttons -->
                <div class="d-flex text-center">
                    <a href="<?= BASE_URL ?>attendance" class="flex-grow-1 p-3 text-decoration-none bg-light text-dark fw-bold border-end" style="transition: all 0.2s;">
                        <i class="bi bi-card-checklist mb-1 d-block fs-4 text-primary"></i>
                        เช็คชื่อด่วน
                    </a>
                    <a href="<?= BASE_URL ?>report" class="flex-grow-1 p-3 text-decoration-none bg-light text-dark fw-bold" style="transition: all 0.2s;">
                        <i class="bi bi-journal-text mb-1 d-block fs-4 text-success"></i>
                        ดูรายงาน
                    </a>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Shortcuts/Activities Area -->
<div class="row">
    <div class="col-12">
        <div class="card-custom">
            <h5 class="fw-bold mb-3"><i class="bi bi-lightning-charge-fill text-warning"></i> ระบบเช็คชื่อกิจกรรมซ่อมเสริม แผนกธุรกิจดิจิทัล</h5>
            <p class="text-secondary mb-0">
                ระบบนี้ออกแบบมาให้ใช้งานง่ายผ่านโทรศัพท์มือถือ เพื่อให้ครูที่ปรึกษาสามารถเปิดขึ้นมาตรวจสอบรายชื่อและเช็คชื่อหน้าแถวได้ทันที 
                โดยข้อมูลจะถูกบันทึกอัตโนมัติ 
                <br><br>
                <?= isAdmin() ? 'ในฐานะผู้ดูแลระบบ คุณสามารถนำเข้ารายชื่อนักศึกษา สร้างบัญชีครู และตั้งค่าช่วงกิจกรรมได้จากเมนูด้านบน หรือใช้เมนูลัดผ่าน Navbar.' : 'ในฐานะครูที่ปรึกษา คุณสามารถเช็คชื่อนักเรียนในความรับผิดชอบของคุณ หรือดูข้อมูลสรุปผ่านเมนูเช็คชื่อด้านบน.' ?>
            </p>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
