<?php
/**
 * ดูประวัติย้อนหลัง (Audit Trail)
 * สำหรับให้ Admin ตรวจสอบประวัติการเข้าเรียนและการแก้ไขข้อมูล (อ้างอิง NFR Concurrent Access / Audit Log)
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireAdmin();
$db = getDB();

// ─── Filters ───
$filterDateFrom = $_GET['date_from'] ?? date('Y-m-01');
$filterDateTo = $_GET['date_to'] ?? date('Y-m-t');
$searchKeyword = trim($_GET['q'] ?? '');

$sql = "
    SELECT al.*, 
           ar.activity_date, ar.session as ar_session,
           s.full_name as student_name, s.level_year,
           u.full_name as changer_name, u.role as changer_role
    FROM attendance_logs al
    JOIN attendance_records ar ON al.record_id = ar.record_id
    JOIN students s ON ar.student_id = s.student_id
    JOIN users u ON al.changed_by = u.user_id
    WHERE DATE(al.changed_at) BETWEEN :dform AND :dto
";

$params = [
    ':dform' => $filterDateFrom,
    ':dto'   => $filterDateTo
];

if ($searchKeyword) {
    $sql .= " AND (s.full_name LIKE :q OR u.full_name LIKE :q)";
    $params[':q'] = "%$searchKeyword%";
}

$sql .= " ORDER BY al.changed_at DESC LIMIT 500"; // ป้องกันโหลดเกินลิมิตในหน้าเดียว

$stmtLog = $db->prepare($sql);
$stmtLog->execute($params);
$logs = $stmtLog->fetchAll();

$pageTitle = 'ประวัติการแก้ไขข้อมูล (Audit Trail)';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h3 class="mb-0 text-primary" style="color: var(--primary-purple) !important;">
        <i class="bi bi-clock-history"></i> ประวัติการเปลี่ยนแปลง (Audit Trail)
    </h3>
    <a href="settings" class="btn btn-outline-primary"><i class="bi bi-arrow-left"></i> กลับไปตั้งค่า</a>
</div>

<div class="card-custom mb-4 p-3 bg-light border">
    <form method="GET" class="row g-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label small fw-bold mb-1">ตั้งแต่วันที่</label>
            <input type="date" name="date_from" class="form-control form-control-sm" value="<?= $filterDateFrom ?>">
        </div>
        <div class="col-md-3">
            <label class="form-label small fw-bold mb-1">ถึงวันที่</label>
            <input type="date" name="date_to" class="form-control form-control-sm" value="<?= $filterDateTo ?>">
        </div>
        <div class="col-md-4">
            <label class="form-label small fw-bold mb-1">ค้นหา (ชื่อเด็ก หรือ ชื่อครู)</label>
            <input type="text" name="q" class="form-control form-control-sm" placeholder="คำค้นหา..." value="<?= sanitize($searchKeyword) ?>">
        </div>
        <div class="col-md-2">
            <button type="submit" class="btn btn-sm btn-primary-custom w-100 mb-0"><i class="bi bi-search"></i> ค้นหา</button>
        </div>
    </form>
</div>

<div class="alert alert-info py-2 small border-0 d-flex align-items-center mb-3 text-dark">
    <i class="bi bi-info-circle-fill text-info me-2 fs-5"></i> 
    ระบบจะบันทึก Log การแก้ไขเฉพาะกรณีที่ครูมีการ "เปลี่ยนใจแก้ไขข้อมูลเดิมที่เคยบันทึกไว้แล้ว" (เช่น แก้จากขาดเป็นมา, มาเป็นขาด) เท่านั้น เพื่อลดภาระเซิร์ฟเวอร์
</div>

<div class="card-custom">
    <?php if (empty($logs)): ?>
        <div class="empty-state">
            <i class="bi bi-journal-code empty-icon text-muted"></i>
            <h5 class="fw-bold">ไม่มีประวัติการเปลี่ยนแปลงข้อมูล</h5>
            <p>ไม่พบรายการที่ตรงกับเงื่อนไขการค้นหาในช่วงเวลาดังกล่าว</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 table-zebra bg-white">
                <thead class="table-light">
                    <tr>
                        <th width="140">วันเวลาที่แก้ไข</th>
                        <th>ผู้แก้ (คนกด Save)</th>
                        <th>นักศึกษาที่ได้รับผล</th>
                        <th>ข้อมูลของรอบกิจกรรม</th>
                        <th class="text-center" width="160">สถานะที่เปลี่ยนไป</th>
                    </tr>
                </thead>
                <tbody style="font-size: 13.5px;">
                    <?php foreach ($logs as $log): 
                        // Badge color mapping
                        $oldBg = $log['old_status'] ? 'bg-success' : 'bg-danger';
                        $oldTxt = $log['old_status'] ? 'มา' : 'ขาด';
                        $newBg = $log['new_status'] ? 'bg-success' : 'bg-danger';
                        $newTxt = $log['new_status'] ? 'มา' : 'ขาด';
                        $sessTxt = $log['ar_session'] === 'morning' ? '<i class="bi bi-sun text-warning"></i> เช้า' : '<i class="bi bi-sunset text-primary"></i> บ่าย';
                    ?>
                    <tr>
                        <td class="text-muted small">
                            <?= date('d/m/Y', strtotime($log['changed_at'])) ?><br>
                            <?= date('H:i:s', strtotime($log['changed_at'])) ?> น.
                        </td>
                        <td>
                            <div class="fw-bold text-dark"><?= sanitize($log['changer_name']) ?></div>
                            <small class="<?= $log['changer_role'] == 'admin' ? 'text-danger fw-bold' : 'text-primary' ?>">
                                <?= $log['changer_role'] == 'admin' ? '[ผู้ดูแลระบบ]' : 'ครูที่ปรึกษา' ?>
                            </small>
                        </td>
                        <td>
                            <div class="fw-bold text-dark"><?= sanitize($log['student_name']) ?></div>
                            <div class="text-secondary small"><?= sanitize($log['level_year']) ?></div>
                        </td>
                        <td>
                            <div>วันที่จัด: <strong><?= formatThaiDate($log['activity_date'], true) ?></strong></div>
                            <div class="small">รอบ: <?= $sessTxt ?></div>
                        </td>
                        <td class="text-center">
                            <div class="d-flex align-items-center justify-content-center border rounded p-1 bg-light">
                                <span class="badge <?= $oldBg ?> opacity-75" title="สถานะเดิม"><?= $oldTxt ?></span>
                                <i class="bi bi-arrow-right mx-2 text-muted"></i>
                                <span class="badge <?= $newBg ?>" title="สถานะใหม่"><?= $newTxt ?></span>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="text-end mt-3 small text-muted">แสดงข้อมูลล่าสุดสูงสุด 500 รายการ</div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
