<?php
/**
 * ตั้งค่าช่วงกิจกรรม (Term Settings)
 * จัดการข้อมูล activity_terms
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/csrf.php';

requireAdmin();
$db = getDB();

// ─── บันทึกข้อมูล (Add / Edit) ───
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save') {
    requireCsrfToken();
    
    $termId = $_POST['term_id'] ?? '';
    $termName = trim($_POST['term_name'] ?? '');
    
    // ─── ฟังก์ชันช่วยแปลง พ.ศ. เป็น ค.ศ. ก่อนลงฐานข้อมูล ───
    // ป้องกันกรณีผู้ใช้อาจจะตั้งค่าเครื่องเป็นพุทธศักราช แล้วตอน Submit ค่ามาเป็น 2569-03-09
    // ซึ่ง MySQL จะบันทึกเป็นปี 2569 ทำให้ตอนแสดงผล ปฏิทินจะเพี้ยน
    $convertBEtoAD = function($dateStr) {
        if (empty($dateStr)) return '';
        $parts = explode('-', $dateStr);
        if (count($parts) === 3 && (int)$parts[0] >= 2500) {
            $parts[0] = (string)((int)$parts[0] - 543);
            return implode('-', $parts);
        }
        return $dateStr;
    };

    $startDate = $convertBEtoAD($_POST['start_date'] ?? '');
    $endDate = $convertBEtoAD($_POST['end_date'] ?? '');
    
    $passPercentage = (int)($_POST['pass_percentage'] ?? 80);
    $volunteerHours = (int)($_POST['volunteer_hours'] ?? 30);
    $isActive = isset($_POST['is_active']) ? 1 : 0;
    
    // รับค่า Excluded Dates เป็น Array แล้วแปลงเป็น JSON (พร้อมแปลง พ.ศ. เป็น ค.ศ.)
    $excludedDates = [];
    if (!empty($_POST['excluded_dates']) && is_array($_POST['excluded_dates'])) {
        foreach ($_POST['excluded_dates'] as $date) {
            $date = trim($date);
            if (!empty($date)) {
                $excludedDates[] = $convertBEtoAD($date);
            }
        }
    }
    $excludedDatesJson = json_encode(array_values(array_unique($excludedDates)));

    // Validation Basic
    if (empty($termName) || empty($startDate) || empty($endDate)) {
        redirect(BASE_URL . 'admin/settings', 'กรุณากรอกข้อมูลที่จำเป็นให้ครบถ้วน', 'error');
    }
    if ($startDate > $endDate) {
        redirect(BASE_URL . 'admin/settings', 'วันที่สิ้นสุดต้องไม่ก่อนวันที่เริ่มต้น', 'error');
    }

    try {
        $db->beginTransaction();

        // ถ้าตั้งค่าเป็น Active ต้องไปปิดอันอื่นทั้งหมดก่อน
        if ($isActive) {
            $db->exec("UPDATE activity_terms SET is_active = 0");
        }

        if (empty($termId)) {
            // INSERT
            $stmt = $db->prepare("
                INSERT INTO activity_terms (term_name, start_date, end_date, pass_percentage, volunteer_hours, excluded_dates, is_active)
                VALUES (:name, :start, :end, :pass, :vol, :excl, :active)
            ");
            $stmt->execute([
                ':name' => $termName, ':start' => $startDate, ':end' => $endDate,
                ':pass' => $passPercentage, ':vol' => $volunteerHours, ':excl' => $excludedDatesJson, ':active' => $isActive
            ]);
            $msg = 'สร้างช่วงกิจกรรมเรียบร้อยแล้ว';
        } else {
            // UPDATE
            $stmt = $db->prepare("
                UPDATE activity_terms 
                SET term_name = :name, start_date = :start, end_date = :end, 
                    pass_percentage = :pass, volunteer_hours = :vol, excluded_dates = :excl, is_active = :active
                WHERE term_id = :id
            ");
            $stmt->execute([
                ':name' => $termName, ':start' => $startDate, ':end' => $endDate,
                ':pass' => $passPercentage, ':vol' => $volunteerHours, ':excl' => $excludedDatesJson,
                ':active' => $isActive, ':id' => $termId
            ]);
            $msg = 'อัปเดตช่วงกิจกรรมเรียบร้อยแล้ว';
        }

        $db->commit();
        redirect(BASE_URL . 'admin/settings', $msg);
    } catch (Exception $e) {
        $db->rollBack();
        redirect(BASE_URL . 'admin/settings', 'เกิดข้อผิดพลาด: ' . $e->getMessage(), 'error');
    }
}

// ─── การตั้งสถานะ Active ด่วน ───
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'set_active') {
    requireCsrfToken();
    $termId = $_POST['term_id'] ?? 0;
    
    try {
        $db->beginTransaction();
        $db->exec("UPDATE activity_terms SET is_active = 0");
        $stmt = $db->prepare("UPDATE activity_terms SET is_active = 1 WHERE term_id = :id");
        $stmt->execute([':id' => $termId]);
        $db->commit();
        redirect(BASE_URL . 'admin/settings', 'เปลี่ยนช่วงกิจกรรมปัจจุบันเรียบร้อยแล้ว');
    } catch (Exception $e) {
        $db->rollBack();
        redirect(BASE_URL . 'admin/settings', 'เกิดข้อผิดพลาด: ' . $e->getMessage(), 'error');
    }
}

// ─── ดึงข้อมูลทั้งหมด ───
$terms = $db->query("SELECT * FROM activity_terms ORDER BY term_id DESC")->fetchAll();

$pageTitle = 'จัดการช่วงกิจกรรม (Term)';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h3 class="mb-0 text-primary" style="color: var(--primary-purple) !important;"><i class="bi bi-sliders"></i> ตั้งค่าช่วงกิจกรรม</h3>
    <button type="button" class="btn btn-primary-custom" data-bs-toggle="modal" data-bs-target="#termModal" onclick="resetForm()">
        <i class="bi bi-plus-circle"></i> สร้างช่วงกิจกรรมใหม่
    </button>
</div>

<div class="card-custom">
    <?php if (empty($terms)): ?>
        <div class="empty-state">
            <i class="bi bi-calendar-x empty-icon text-muted"></i>
            <h5 class="fw-bold">ยังไม่มีข้อมูลช่วงกิจกรรม</h5>
            <p>กรุณาสร้างช่วงกิจกรรมก่อน เพื่อให้ครูสามารถเช็คชื่อและดูรายงานได้</p>
            <button class="btn btn-primary-custom mt-2" data-bs-toggle="modal" data-bs-target="#termModal" onclick="resetForm()">
                สร้างกิจกรรมแรกเลย
            </button>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 table-zebra">
                <thead class="table-light">
                    <tr>
                        <th>ชื่อกิจกรรม / ปีการศึกษา</th>
                        <th>ระยะเวลา</th>
                        <th class="text-center">เกณฑ์ผ่าน</th>
                        <th class="text-center">สถานะ</th>
                        <th class="text-end">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($terms as $term): 
                        // คำนวณวันทำการ
                        $excl = json_decode($term['excluded_dates'] ?: '[]', true);
                        $workingDays = count(getWorkingDays($term['start_date'], $term['end_date'], $excl));
                    ?>
                    <tr>
                        <td>
                            <div class="fw-bold"><?= sanitize($term['term_name']) ?></div>
                            <small class="text-secondary"><i class="bi bi-calendar-range"></i> รวม <?= $workingDays ?> วันทำการ (หยุด/ยกเลิก <?= count($excl) ?> วัน)</small>
                        </td>
                        <td>
                            <div><?= formatThaiDate($term['start_date'], true) ?> – <?= formatThaiDate($term['end_date'], true) ?></div>
                        </td>
                        <td class="text-center">
                            <span class="badge bg-info text-dark rounded-pill"><?= $term['pass_percentage'] ?>%</span>
                        </td>
                        <td class="text-center">
                            <?php if ($term['is_active']): ?>
                                <span class="badge bg-success"><i class="bi bi-check-circle"></i> ใช้งานอยู่</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">ปิดใช้งาน</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <?php if (!$term['is_active']): ?>
                                <form method="POST" class="d-inline" onsubmit="return confirm('ยืนยันตั้งเป็นช่วงกิจกรรมปัจจุบัน (ระบบจะปิดอันเดิมอัตโนมัติ)?')">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="set_active">
                                    <input type="hidden" name="term_id" value="<?= $term['term_id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-success" title="ตั้งเป็นปัจจุบัน"><i class="bi bi-power"></i></button>
                                </form>
                            <?php endif; ?>
                            
                            <button type="button" class="btn btn-sm btn-outline-primary ms-1" 
                                    onclick='editTerm(<?= json_encode($term, JSON_UNESCAPED_UNICODE) ?>)'
                                    data-bs-toggle="modal" data-bs-target="#termModal" title="แก้ไข">
                                <i class="bi bi-pencil-square"></i>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Modal ── Add/Edit Term -->
<div class="modal fade" id="termModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="" id="termForm" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="term_id" id="modal_term_id" value="">
            
            <div class="modal-header border-bottom-0 pb-0">
                <h5 class="modal-title fw-bold text-primary" id="modalTitle" style="color: var(--primary-purple) !important;">
                    <i class="bi bi-calendar-plus"></i> เพิ่มช่วงกิจกรรม
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label small fw-bold">ชื่อกิจกรรม / ปีการศึกษา <span class="text-danger">*</span></label>
                        <input type="text" class="form-control form-control-custom" name="term_name" id="modal_term_name" required placeholder="เช่น กิจกรรมเข้าแถวเคารพธงชาติ 1/2569">
                    </div>
                    
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">วันที่เริ่มต้น <span class="text-danger">*</span></label>
                        <input type="date" class="form-control form-control-custom" name="start_date" id="modal_start_date" required>
                    </div>
                    
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">วันที่สิ้นสุด <span class="text-danger">*</span></label>
                        <input type="date" class="form-control form-control-custom" name="end_date" id="modal_end_date" required>
                    </div>
                    
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">เกณฑ์ผ่าน (เปอร์เซ็นต์) <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="number" class="form-control form-control-custom border-end-0" name="pass_percentage" id="modal_pass_percentage" required min="1" max="100" value="80">
                            <span class="input-group-text bg-white text-secondary">%</span>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-bold">ชั่วโมงจิตอาสา (ชั่วโมง) <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="number" class="form-control form-control-custom border-end-0" name="volunteer_hours" id="modal_volunteer_hours" required min="0" max="500" value="30">
                            <span class="input-group-text bg-white text-secondary">ชั่วโมง</span>
                        </div>
                    </div>
                    
                    <div class="col-md-4 d-flex align-items-end">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" role="switch" id="modal_is_active" name="is_active" style="transform: scale(1.3); margin-right: 10px;">
                            <label class="form-check-label fw-bold" for="modal_is_active">เปิดใช้งาน (ตั้งเป็นปัจจุบัน)</label>
                        </div>
                    </div>
                    
                    <!-- ส่วนเพิ่มวันที่ยกเว้น -->
                    <div class="col-12 mt-4">
                        <label class="form-label small fw-bold"><i class="bi bi-calendar-x text-danger"></i> วันที่ยกเว้น / วันหยุด (ไม่นำมาคิดเปอร์เซ็นต์)</label>
                        <div id="excludedDatesContainer">
                            <!-- JS จะเติม input ไว้ที่นี่ -->
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-secondary mt-2" onclick="addExcludedDateLine()">
                            <i class="bi bi-plus"></i> เพิ่มวันหยุด
                        </button>
                    </div>
                </div>
            </div>
            
            <div class="modal-footer border-top-0 pt-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">ยกเลิก</button>
                <button type="submit" class="btn btn-primary-custom" id="btnSaveTerm">
                    <i class="bi bi-save"></i> บันทึกข้อมูล
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function resetForm() {
    document.getElementById('modalTitle').innerHTML = '<i class="bi bi-calendar-plus"></i> เพิ่มช่วงกิจกรรม';
    document.getElementById('termForm').reset();
    document.getElementById('modal_term_id').value = '';
    document.getElementById('modal_is_active').checked = false;
    document.getElementById('modal_volunteer_hours').value = 30;
    document.getElementById('excludedDatesContainer').innerHTML = ''; // Clear
}

function editTerm(term) {
    document.getElementById('modalTitle').innerHTML = '<i class="bi bi-pencil-square"></i> แก้ไขช่วงกิจกรรม';
    document.getElementById('modal_term_id').value = term.term_id;
    document.getElementById('modal_term_name').value = term.term_name;
    document.getElementById('modal_start_date').value = term.start_date;
    document.getElementById('modal_end_date').value = term.end_date;
    document.getElementById('modal_pass_percentage').value = term.pass_percentage;
    document.getElementById('modal_volunteer_hours').value = term.volunteer_hours || 30;
    document.getElementById('modal_is_active').checked = parseInt(term.is_active) === 1;
    
    // Clear and refill excluded dates
    const container = document.getElementById('excludedDatesContainer');
    container.innerHTML = '';
    
    let exclDates = [];
    try {
        exclDates = JSON.parse(term.excluded_dates) || [];
    } catch(e) {}
    
    if (exclDates.length > 0) {
        exclDates.forEach(date => addExcludedDateLine(date));
    } else {
        addExcludedDateLine(); // Empty line
    }
}

function addExcludedDateLine(val = '') {
    const container = document.getElementById('excludedDatesContainer');
    const div = document.createElement('div');
    div.className = 'd-flex mt-2 mb-2 gap-2 animate__animated animate__fadeIn';
    div.innerHTML = `
        <input type="date" class="form-control form-control-sm form-control-custom w-auto" name="excluded_dates[]" value="${val}">
        <button type="button" class="btn btn-sm btn-outline-danger" onclick="this.parentElement.remove()" title="ลบออก">
            <i class="bi bi-trash"></i>
        </button>
    `;
    container.appendChild(div);
}

// Add loading state on submit
document.getElementById('termForm').addEventListener('submit', function() {
    const btn = document.getElementById('btnSaveTerm');
    btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> กำลังบันทึก...';
    btn.classList.add('disabled');
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
