<?php
/**
 * จัดการรายชื่อนักศึกษา (Students Management)
 * รองรับ Soft Delete (ย้ายไปถังขยะ) โดยไม่ลบประวัติเช็คชื่อเดิม
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/csrf.php';

requireAdmin();
$db = getDB();

// ดึง Term List สำหรับ Dropdown
$terms = $db->query("SELECT term_id, term_name, is_active FROM activity_terms ORDER BY term_id DESC")->fetchAll();
// ดึงพนักงานทั้งหมด สำหรับ Dropdown
$advisors = $db->query("SELECT user_id, full_name FROM users WHERE role = 'advisor' ORDER BY full_name")->fetchAll();

// ─── Filters ───
$activeTermId = null;
foreach ($terms as $t) {
    if ($t['is_active']) {
        $activeTermId = $t['term_id'];
        break;
    }
}
$filterTermId = $_GET['term_id'] ?? $activeTermId;
$filterAdvisorId = $_GET['advisor_id'] ?? '';
$filterStatus = $_GET['status'] ?? 'active'; // active, deleted, all

// ─── POST Actions ───
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    requireCsrfToken();
    $action = $_POST['action'];
    $studentId = $_POST['student_id'] ?? '';

    try {
        if ($action === 'save_student') {
            $orderNumber = (int)($_POST['order_number'] ?? 0);
            $fullName = trim($_POST['full_name'] ?? '');
            $levelYear = trim($_POST['level_year'] ?? '');
            $termStatus = trim($_POST['term_status'] ?? '');
            $advisorId = $_POST['advisor_id'] ?? '';
            $activityTermId = $_POST['activity_term_id'] ?? '';

            if (empty($fullName) || empty($advisorId) || empty($activityTermId)) {
                throw new Exception("กรุณากรอกข้อมูลที่จำเป็นให้ครบถ้วน");
            }

            if (empty($studentId)) {
                // ถ้าไม่ได้ระบุลำดับ (0) ให้หาค่ามากสุดในกลุ่มเดียวกัน (Term + Advisor + Level) + 1
                if ($orderNumber <= 0) {
                    $stmtMax = $db->prepare("
                        SELECT MAX(order_number) FROM students 
                        WHERE activity_term_id = :at AND advisor_id = :a AND level_year = :l
                    ");
                    $stmtMax->execute([
                        ':at' => $activityTermId, 
                        ':a' => $advisorId, 
                        ':l' => $levelYear
                    ]);
                    $maxOrder = (int)$stmtMax->fetchColumn();
                    $orderNumber = $maxOrder + 1;
                }

                // INSERT
                $stmt = $db->prepare("
                    INSERT INTO students (order_number, full_name, level_year, term_status, advisor_id, activity_term_id)
                    VALUES (:o, :n, :l, :ts, :a, :at)
                ");
                $stmt->execute([
                    ':o' => $orderNumber, ':n' => $fullName, ':l' => $levelYear,
                    ':ts' => $termStatus, ':a' => $advisorId, ':at' => $activityTermId
                ]);
                $msg = "เพิ่มนักศึกษา {$fullName} เรียบร้อยแล้ว";
            } else {
                // UPDATE
                $stmt = $db->prepare("
                    UPDATE students 
                    SET order_number = :o, full_name = :n, level_year = :l, 
                        term_status = :ts, advisor_id = :a, activity_term_id = :at
                    WHERE student_id = :id
                ");
                $stmt->execute([
                    ':o' => $orderNumber, ':n' => $fullName, ':l' => $levelYear,
                    ':ts' => $termStatus, ':a' => $advisorId, ':at' => $activityTermId,
                    ':id' => $studentId
                ]);
                $msg = "แก้ไขข้อมูลนักศึกษา {$fullName} สำเร็จ";
            }
            redirect(BASE_URL . 'admin/students?term_id=' . $activityTermId, $msg);

        } elseif ($action === 'soft_delete') {
            // Soft Delete (is_deleted = 1)
            $stmt = $db->prepare("UPDATE students SET is_deleted = 1 WHERE student_id = :id");
            $stmt->execute([':id' => $studentId]);
            redirect($_SERVER['HTTP_REFERER'] ?? BASE_URL . 'admin/students', "ลบรายชื่อนักศึกษาไปที่ถังขยะแล้ว (ดึงกลับมาได้)", "success");

        } elseif ($action === 'restore') {
            // Restore (is_deleted = 0)
            $stmt = $db->prepare("UPDATE students SET is_deleted = 0 WHERE student_id = :id");
            $stmt->execute([':id' => $studentId]);
            redirect($_SERVER['HTTP_REFERER'] ?? BASE_URL . 'admin/students', "กู้คืนรายชื่อนักศึกษากลับมาแล้ว", "success");
        }
    } catch (Exception $e) {
        redirect($_SERVER['HTTP_REFERER'] ?? BASE_URL . 'admin/students', "เกิดข้อผิดพลาด: " . $e->getMessage(), "error");
    }
}

// ─── Query List ───
$sql = "
    SELECT s.*, u.full_name as advisor_name, t.term_name 
    FROM students s
    LEFT JOIN users u ON s.advisor_id = u.user_id
    LEFT JOIN activity_terms t ON s.activity_term_id = t.term_id
    WHERE 1=1
";
$params = [];

if ($filterTermId) {
    $sql .= " AND s.activity_term_id = :tid";
    $params[':tid'] = $filterTermId;
}
if ($filterAdvisorId) {
    $sql .= " AND s.advisor_id = :aid";
    $params[':aid'] = $filterAdvisorId;
}
if ($filterStatus === 'deleted') {
    $sql .= " AND s.is_deleted = 1";
} elseif ($filterStatus === 'active') {
    $sql .= " AND s.is_deleted = 0";
}

// เรียงลำดับตาม: ไม่ลบ -> ลำดับที่ (Order Number) -> รหัสนักศึกษา (ID)
$sql .= " ORDER BY s.is_deleted ASC, s.activity_term_id DESC, s.order_number ASC, s.student_id ASC";

$stmtList = $db->prepare($sql);
$stmtList->execute($params);
$studentsList = $stmtList->fetchAll();

$pageTitle = 'รายชื่อนักศึกษา';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <h3 class="mb-0 text-primary" style="color: var(--primary-purple) !important;">
        <i class="bi bi-person-lines-fill"></i> จัดการรายชื่อนักศึกษา
    </h3>
    <button type="button" class="btn btn-primary-custom" data-bs-toggle="modal" data-bs-target="#studentModal" onclick="resetStudentForm()">
        <i class="bi bi-plus-circle"></i> เพิ่มรายชื่อด้วยตนเอง
    </button>
</div>

<!-- ── Filters ── -->
<div class="card-custom mb-4 p-3 bg-light border">
    <form method="GET" class="row g-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label small fw-bold mb-1">ช่วงกิจกรรม</label>
            <select name="term_id" class="form-select form-select-sm">
                <option value="">ทั้งหมด</option>
                <?php foreach($terms as $t): ?>
                    <option value="<?= $t['term_id'] ?>" <?= $filterTermId == $t['term_id'] ? 'selected' : '' ?>>
                        <?= sanitize($t['term_name']) ?> <?= $t['is_active'] ? '(Active)' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small fw-bold mb-1">ครูที่ปรึกษา</label>
            <select name="advisor_id" class="form-select form-select-sm">
                <option value="">ทั้งหมด</option>
                <?php foreach($advisors as $a): ?>
                    <option value="<?= $a['user_id'] ?>" <?= $filterAdvisorId == $a['user_id'] ? 'selected' : '' ?>>
                        <?= sanitize($a['full_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small fw-bold mb-1">สถานะ (ถังขยะ)</label>
            <select name="status" class="form-select form-select-sm">
                <option value="all" <?= $filterStatus === 'all' ? 'selected' : '' ?>>รวมทั้งหมด</option>
                <option value="active" <?= $filterStatus === 'active' ? 'selected' : '' ?>>ปกติ (ไม่ถูกลบ)</option>
                <option value="deleted" <?= $filterStatus === 'deleted' ? 'selected' : '' ?>>ถังขยะ (Soft Deleted)</option>
            </select>
        </div>
        <div class="col-md-3">
            <button type="submit" class="btn btn-sm btn-outline-primary w-100 mb-0"><i class="bi bi-search"></i> กรองข้อมูล</button>
        </div>
    </form>
</div>

<!-- ── Table ── -->
<div class="card-custom">
    <?php if (empty($studentsList)): ?>
        <div class="empty-state">
            <i class="bi bi-people empty-icon text-muted"></i>
            <h5 class="fw-bold">ไม่พบรายชื่อนักศึกษา</h5>
            <p>อาจจะไม่ได้เลือกช่วงกิจกรรมที่ถูกต้อง หรือยังไม่ได้นำเข้าข้อมูล</p>
            <a href="import" class="btn btn-outline-primary mt-2">ไปที่หน้านำเข้า CSV</a>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 table-zebra bg-white">
                <thead class="table-light">
                    <tr>
                        <th class="text-center" width="60">ลำดับ</th>
                        <th>ชื่อ-นามสกุล</th>
                        <th>ระดับชั้น</th>
                        <th>สถานะภาพ</th>
                        <th>ที่ปรึกษา</th>
                        <th class="text-end">จัดการ</th>
                    </tr>
                </thead>
                <tbody style="font-size: 14px;">
                    <?php foreach ($studentsList as $stu): 
                        $isDeleted = $stu['is_deleted'] == 1;
                        $opacity = $isDeleted ? 'opacity-50 text-decoration-line-through' : '';
                    ?>
                    <tr class="<?= $isDeleted ? 'table-secondary' : '' ?>">
                        <td class="text-center <?= $opacity ?>"><?= $stu['order_number'] ?></td>
                        <td class="fw-bold <?= $opacity ?>">
                            <?= sanitize($stu['full_name']) ?>
                            <?php if($isDeleted): ?> <span class="badge bg-danger ms-1" style="font-size:10px;">ลบ (ถังขยะ)</span> <?php endif; ?>
                        </td>
                        <td class="<?= $opacity ?>"><?= sanitize($stu['level_year']) ?></td>
                        <td class="<?= $opacity ?>"><?= sanitize($stu['term_status']) ?></td>
                        <td>
                            <div class="fw-bold text-primary" style="font-size: 13px;"><?= sanitize($stu['advisor_name']) ?></div>
                            <div class="text-muted" style="font-size: 11px;"><?= sanitize($stu['term_name']) ?></div>
                        </td>
                        <td class="text-end">
                            <?php if ($isDeleted): ?>
                                <!-- กู้คืน -->
                                <form method="POST" class="d-inline" onsubmit="return confirm('ยืนยันการกู้คืนนักศึกษาคนนี้กลับเข้าระบบ?')">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="restore">
                                    <input type="hidden" name="student_id" value="<?= $stu['student_id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-success" title="กู้คืน"><i class="bi bi-arrow-counterclockwise"></i> กู้คืน</button>
                                </form>
                            <?php else: ?>
                                <!-- แก้ไข -->
                                <button type="button" class="btn btn-sm btn-outline-primary" 
                                        onclick='editStudent(<?= json_encode($stu, JSON_UNESCAPED_UNICODE) ?>)'
                                        data-bs-toggle="modal" data-bs-target="#studentModal" title="แก้ไข">
                                    <i class="bi bi-pencil-square"></i>
                                </button>
                                
                                <!-- Soft Delete -->
                                <form method="POST" class="d-inline ms-1" onsubmit="return confirm('🚨 ยืนยันการลบนักศึกษาคนนี้? (ข้อมูลประวัติการเช็คชื่อจะยังอยู่ แต่จะไม่แสดงบนหน้าเช็คชื่อ)')">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="soft_delete">
                                    <input type="hidden" name="student_id" value="<?= $stu['student_id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="ลบลงถังขยะ"><i class="bi bi-trash"></i></button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Modal ── Add/Edit Student ── -->
<div class="modal fade" id="studentModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" action="" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="save_student">
            <input type="hidden" name="student_id" id="modal_student_id" value="">
            
            <div class="modal-header border-bottom-0 pb-0">
                <h5 class="modal-title fw-bold text-primary" id="modalStudentTitle" style="color: var(--primary-purple) !important;">
                    <i class="bi bi-person-plus"></i> เพิ่มรายชื่อด้วยตนเอง
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-3">
                        <label class="form-label small fw-bold">ลำดับในใบรายชื่อ</label>
                        <input type="number" class="form-control form-control-custom" name="order_number" id="modal_order_number" placeholder="เว้นไว้ = รันให้อัตโนมัติ" value="">
                    </div>
                    <div class="col-9">
                        <label class="form-label small fw-bold">ชื่อ-นามสกุล <span class="text-danger">*</span></label>
                        <input type="text" class="form-control form-control-custom" name="full_name" id="modal_full_name" required>
                    </div>
                    
                    <div class="col-6">
                        <label class="form-label small fw-bold">ระดับชั้น / ห้อง / กลุ่ม</label>
                        <input type="text" class="form-control form-control-custom" name="level_year" id="modal_level_year" placeholder="เช่น ปวช.1/1">
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-bold">สถานะภาพ</label>
                        <input type="text" class="form-control form-control-custom" name="term_status" id="modal_term_status" placeholder="เช่น ปกติ">
                    </div>
                    
                    <div class="col-12 mt-4">
                        <label class="form-label small fw-bold text-secondary border-bottom w-100 pb-1">อ้างอิงของระบบ <span class="text-danger">*</span></label>
                    </div>
                    
                    <div class="col-md-6 mt-2">
                        <label class="form-label small text-muted">ช่วงกิจกรรม</label>
                        <select name="activity_term_id" id="modal_activity_term_id" class="form-select form-control-custom" required>
                            <?php foreach($terms as $t): ?>
                                <option value="<?= $t['term_id'] ?>"><?= sanitize($t['term_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6 mt-2">
                        <label class="form-label small text-muted">ครูที่ปรึกษา</label>
                        <select name="advisor_id" id="modal_advisor_id" class="form-select form-control-custom" required>
                            <option value="">-- เลือกครู --</option>
                            <?php foreach($advisors as $a): ?>
                                <option value="<?= $a['user_id'] ?>"><?= sanitize($a['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
            
            <div class="modal-footer border-top-0 pt-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">ยกเลิก</button>
                <button type="submit" class="btn btn-primary-custom">บันทึกข้อมูล</button>
            </div>
        </form>
    </div>
</div>

<script>
function resetStudentForm() {
    document.getElementById('modalStudentTitle').innerHTML = '<i class="bi bi-person-plus"></i> เพิ่มรายชื่อด้วยตนเอง';
    document.getElementById('modal_student_id').value = '';
    document.getElementById('modal_order_number').value = ''; // Auto
    document.getElementById('modal_full_name').value = '';
    document.getElementById('modal_level_year').value = '';
    document.getElementById('modal_term_status').value = 'ปกติ';
    // Let current filter apply to specific term if available
    <?php if ($filterTermId): ?> document.getElementById('modal_activity_term_id').value = '<?= $filterTermId ?>'; <?php endif; ?>
    <?php if ($filterAdvisorId): ?> document.getElementById('modal_advisor_id').value = '<?= $filterAdvisorId ?>'; <?php endif; ?>
}

function editStudent(stu) {
    document.getElementById('modalStudentTitle').innerHTML = '<i class="bi bi-pencil-square"></i> แก้ไขข้อมูลนักศึกษา';
    document.getElementById('modal_student_id').value = stu.student_id;
    document.getElementById('modal_order_number').value = stu.order_number;
    document.getElementById('modal_full_name').value = stu.full_name;
    document.getElementById('modal_level_year').value = stu.level_year || '';
    document.getElementById('modal_term_status').value = stu.term_status || '';
    document.getElementById('modal_advisor_id').value = stu.advisor_id;
    document.getElementById('modal_activity_term_id').value = stu.activity_term_id;
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
