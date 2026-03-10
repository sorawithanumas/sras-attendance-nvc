<?php
/**
 * หน้าเช็คชื่อหลัก (Attendance Interface)
 * อ้างอิงจาก SRS 8.4 (UI/UX)
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/csrf.php';

requireLogin();
$db = getDB();

// ดึง Active Term
$stmtActive = $db->query("SELECT * FROM activity_terms WHERE is_active = 1 LIMIT 1");
$activeTerm = $stmtActive->fetch();

if (!$activeTerm) {
    // ถ้าไม่มีกิจกรรมเปิด ให้โชว์ Empty State ไปเลย (ถ้าเป็น Admin มีปุ่มไปตังค่า)
    $pageTitle = 'เช็คชื่อกิจกรรมซ่อมเสริม';
    require_once __DIR__ . '/includes/header.php';
    ?>
    <div class="empty-state card-custom">
        <i class="bi bi-calendar-x empty-icon text-muted"></i>
        <h5 class="fw-bold">ยังไม่มีช่วงกิจกรรมที่เปิดใช้งาน</h5>
        <p class="text-secondary">ไม่สามารถเช็คชื่อได้ เนื่องจากยังไม่มีการตั้งค่ากิจกรรม<br>กรุณาติดต่อผู้ดูแลระบบ</p>
        <?php if (isAdmin()): ?>
            <a href="<?= BASE_URL ?>admin/settings" class="btn btn-primary-custom mt-3">ไปตั้งค่ากิจกรรม (Admin)</a>
        <?php endif; ?>
    </div>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

// ─── Filter & Parameters ───
// ค่าเริ่มต้น วันนี้ หรือตาม URL
$filterDate = $_GET['date'] ?? date('Y-m-d');

// ป้องกันกรณีผู้ใช้พิมพ์ URL เป็น พ.ศ. มาตรงๆ 
$parts = explode('-', $filterDate);
if (count($parts) === 3 && (int)$parts[0] >= 2500) {
    $parts[0] = (string)((int)$parts[0] - 543);
    $filterDate = implode('-', $parts);
}

// ตอนเช้า (morning) หรือ ตอนบ่าย (afternoon)
$filterSession = $_GET['session'] ?? 'morning';

// ตรวจสอบว่าใช่วันหยุดหรือไม่
$excludedDates = json_decode($activeTerm['excluded_dates'] ?: '[]', true);
$isHoliday = in_array($filterDate, $excludedDates);
$isOutOfRange = ($filterDate < $activeTerm['start_date'] || $filterDate > $activeTerm['end_date']);

// กรุ๊ป/ระดับชั้น หรือค้นหาชื่อ
$searchGroup = trim($_GET['group'] ?? '');
$searchName = trim($_GET['name'] ?? '');

// สถานะการบันทึก (สำหรับโชว์ข้อความ)
$saveStatus = $_GET['saved'] ?? '';

// ดึงรายชื่อนักศึกษาของครูคนนี้ใน Term นี้ (ถ้า Admin หรือครูเวร ให้เลือกที่ปรึกษาได้)
$user = currentUser();
$canCheckAll = isAdmin() || (!empty($user['can_check_all']) && $user['can_check_all']);

if ($canCheckAll) {
    // Admin หรือครูเวร: เลือกดูของครูคนไหนก็ได้ หรือดูทั้งหมด
    $advisorId = $_GET['advisor_id'] ?? '';
} else {
    // ครูปกติ: ดูได้เฉพาะของตัวเอง
    $advisorId = $user['user_id'];
}

// ดึงรายชื่อครูเพื่อทำ Dropdown สำหรับ Admin หรือครูเวร
$advisors = [];
if ($canCheckAll) {
    $advisors = $db->query("SELECT user_id, full_name, username FROM users WHERE role = 'advisor' ORDER BY full_name")->fetchAll();
}

// ─── Query นักศึกษา ───
$sql = "
    SELECT s.*,
           (SELECT status FROM attendance_records ar 
            WHERE ar.student_id = s.student_id 
              AND ar.activity_date = :fdate 
              AND ar.session = :fsession
           ) as current_attendance,
           (SELECT COUNT(*) FROM attendance_records ar2 
            WHERE ar2.student_id = s.student_id 
              AND ar2.status = 1
           ) as total_present
    FROM students s
    WHERE s.activity_term_id = :tid 
      AND s.is_deleted = 0
";
$params = [
    ':fdate' => $filterDate,
    ':fsession' => $filterSession,
    ':tid' => $activeTerm['term_id']
];

if (!empty($advisorId)) {
    $sql .= " AND s.advisor_id = :adv";
    $params[':adv'] = $advisorId;
}
if ($searchGroup) {
    $sql .= " AND s.level_year LIKE :grp";
    $params[':grp'] = "%$searchGroup%";
}
if ($searchName) {
    $sql .= " AND s.full_name LIKE :name";
    $params[':name'] = "%$searchName%";
}

$sql .= " ORDER BY s.order_number ASC, s.student_id ASC";
$stmtStudents = $db->prepare($sql);
$stmtStudents->execute($params);
$students = $stmtStudents->fetchAll();

// ข้อมูลสถานะเช็คชื่อรวมของวันนี้
$hasChecked = array_reduce($students, fn($carry, $stu) => $carry || !is_null($stu['current_attendance']), false);

$pageTitle = 'เช็คชื่อกิจกรรมซ่อมเสริม';
require_once __DIR__ . '/includes/header.php';
?>

<!-- Date & Filters Card -->
<div class="card-custom mb-4 p-3 border-0 bg-primary bg-opacity-10 position-relative overflow-hidden">
    <!-- ลวดลายพื้นหลังเบาๆ ตกแต่ง -->
    <i class="bi bi-calendar-check position-absolute opacity-25" style="font-size: 8rem; right: -20px; bottom: -30px; color: var(--primary-purple);"></i>
    
    <div class="position-relative z-index-1">
        <h4 class="fw-bold mb-1" style="color: var(--primary-purple);"><?= sanitize($activeTerm['term_name']) ?></h4>
        <div class="text-secondary small mb-3">
            <i class="bi bi-clock-history"></i> เริ่ม <?= formatThaiDate($activeTerm['start_date']) ?> - สิ้นสุด <?= formatThaiDate($activeTerm['end_date']) ?> 
            <span class="badge bg-white text-primary border border-primary ms-1">ผ่านด่านที่ <?= $activeTerm['pass_percentage'] ?>%</span>
        </div>

        <form method="GET" class="row g-2 align-items-end" id="filterForm">
            <?php if ($canCheckAll): ?>
            <div class="col-md-3">
                <label class="form-label small fw-bold mb-1"><?= isAdmin() ? 'สวมบทบาท (Admin)' : 'เลือกครูที่ปรึกษา' ?></label>
                <select name="advisor_id" class="form-select border-primary" onchange="this.form.submit()">
                    <option value="">-- แสดงทั้งหมด --</option>
                    <?php foreach($advisors as $adv): ?>
                        <option value="<?= $adv['user_id'] ?>" <?= $advisorId == $adv['user_id'] ? 'selected' : '' ?>><?= sanitize($adv['full_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            
            <div class="col-md-3 col-6">
                <label class="form-label small fw-bold mb-1">วันที่เช็คชื่อ</label>
                <input type="date" name="date" class="form-control fw-bold text-primary" 
                       value="<?= $filterDate ?>" 
                       min="<?= $activeTerm['start_date'] ?>"
                       max="<?= $activeTerm['end_date'] ?>"
                       onchange="this.form.submit()">
            </div>
            
            <div class="col-md-3 col-6">
                <label class="form-label small fw-bold mb-1">ช่วงเวลา</label>
                <div class="d-flex bg-white rounded-3 shadow-sm border p-1" style="height: 38px;">
                    <div class="flex-fill text-center rounded <?= $filterSession === 'morning' ? 'bg-primary text-white' : '' ?> cursor-pointer transition-fast" 
                         onclick="document.getElementById('mornRad').click(); document.getElementById('filterForm').submit();" style="line-height:28px;">
                        <input type="radio" name="session" id="mornRad" value="morning" class="d-none" <?= $filterSession === 'morning' ? 'checked' : '' ?>>
                        <small class="fw-bold"><i class="bi bi-sun"></i> เช้า</small>
                    </div>
                    <div class="flex-fill text-center rounded <?= $filterSession === 'afternoon' ? 'bg-primary text-white' : '' ?> cursor-pointer transition-fast" 
                         onclick="document.getElementById('aftRad').click(); document.getElementById('filterForm').submit();" style="line-height:28px;">
                        <input type="radio" name="session" id="aftRad" value="afternoon" class="d-none" <?= $filterSession === 'afternoon' ? 'checked' : '' ?>>
                        <small class="fw-bold"><i class="bi bi-sunset"></i> บ่าย</small>
                    </div>
                </div>
            </div>

            <div class="col-md-2 col-6">
                <label class="form-label small fw-bold mb-1">ค้นหากลุ่ม</label>
                <input type="text" name="group" class="form-control" placeholder="ปวส.1..." value="<?= sanitize($searchGroup) ?>">
            </div>
            
            <div class="col-md-auto col-6">
                <button type="submit" class="btn btn-primary-custom w-100" style="margin-bottom: 2px;"><i class="bi bi-search"></i></button>
            </div>
        </form>
    </div>
</div>

<!-- Warning Messages -->
<?php if ($isOutOfRange): ?>
    <div class="alert alert-danger d-flex align-items-center mb-4">
        <i class="bi bi-exclamation-triangle-fill flex-shrink-0 me-2 fs-4"></i>
        <div><strong>วันที่อยู่นอกระยะเวลากิจกรรม</strong><br><small>สามารถตรวจสอบประวัติได้ แต่ไม่ควรบันทึกข้อมูลย้อนหลังนอกช่วงเวลา</small></div>
    </div>
<?php elseif ($isHoliday): ?>
    <div class="alert alert-warning d-flex align-items-center mb-4 text-dark border-warning">
        <i class="bi bi-calendar-x-fill text-warning flex-shrink-0 me-2 fs-4"></i>
        <div><strong>วันนี้ถูกตั้งเป็นวันหยุด/วันยกเลิกกิจกรรม</strong><br><small>ระบบจะไม่มีการนับจำนวนนักเรียนไม่มาในวันนี้</small></div>
    </div>
<?php endif; ?>

<!-- ── Sticky Session Indicator ── -->
<?php if (!empty($students)): ?>
<div class="session-indicator <?= $filterSession === 'morning' ? 'session-morning' : 'session-afternoon' ?>">
    <div class="d-flex align-items-center justify-content-center gap-2">
        <?php if ($filterSession === 'morning'): ?>
            <i class="bi bi-sun-fill fs-5"></i>
            <span class="fw-bold">กำลังเช็ค: รอบเช้า</span>
        <?php else: ?>
            <i class="bi bi-moon-stars-fill fs-5"></i>
            <span class="fw-bold">กำลังเช็ค: รอบบ่าย</span>
        <?php endif; ?>
        <span class="opacity-75">|</span>
        <span class="opacity-85"><i class="bi bi-calendar3"></i> <?= formatThaiDate($filterDate, true) ?></span>
    </div>
</div>
<?php endif; ?>

<!-- Main Checklist -->
<div class="card-custom mb-5">
    <?php if (empty($students)): ?>
        <div class="empty-state">
            <i class="bi bi-people empty-icon text-muted"></i>
            <h5 class="fw-bold">ไม่มีนักศึกษาในความดูแล</h5>
            <?php if ($searchGroup || $searchName): ?>
                <p>ไม่พบผลลัพธ์จากการค้นหา</p>
                <a href="attendance?date=<?= $filterDate ?>&session=<?= $filterSession ?>" class="btn btn-outline-primary mt-2">ล้างการค้นหา</a>
            <?php else: ?>
                <p>อาจจะยังไม่มีการเพิ่มรายชื่อเขาระบบ หรือนำเข้า CSV</p>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <form id="attendanceForm" onsubmit="return false;">
            <?= csrfField() ?>
            <input type="hidden" name="activity_date" value="<?= sanitize($filterDate) ?>">
            <input type="hidden" name="session" value="<?= sanitize($filterSession) ?>">

            <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom flex-wrap gap-2">
                <div class="fw-bold">
                    <span class="fs-5 text-dark">นักศึกษาทั้งหมด <?= count($students) ?> คน</span>
                    <?php if ($hasChecked): ?>
                        <span class="badge bg-success ms-2"><i class="bi bi-check-circle"></i> บันทึกแล้วบางส่วน</span>
                    <?php else: ?>
                        <span class="badge bg-warning text-dark ms-2">ยังไม่บันทึกเลย</span>
                    <?php endif; ?>
                </div>
                
                <div class="ms-auto d-flex gap-1 flex-wrap">
                    <button type="button" class="btn btn-sm btn-outline-success rounded-pill" onclick="markAll(1)">มาทั้งหมด</button>
                    <button type="button" class="btn btn-sm btn-outline-danger rounded-pill" onclick="markAll(0)">ขาดทั้งหมด</button>
                    <button type="button" class="btn btn-sm btn-outline-warning rounded-pill d-none" onclick="markAll(2)">ป่วยทั้งหมด</button>
                    <button type="button" class="btn btn-sm btn-outline-info rounded-pill d-none" onclick="markAll(3)">ลากิจทั้งหมด</button>
                </div>
            </div>

            <!-- List Layout: Horizontal Scroll on Mobile -->
            <div class="attendance-scroll-wrapper" style="overflow-x: auto; -webkit-overflow-scrolling: touch; margin: 0 -20px; padding-bottom: 150px;">
                <div class="list-group list-group-flush" style="min-width: 500px;">
                <?php foreach ($students as $stu): 
                    $curStatus = $stu['current_attendance'];
                    $recordExist = !is_null($curStatus);
                ?>
                <div class="list-group-item py-2 px-3 border-bottom student-row hover-overlay transition-fast" data-id="<?= $stu['student_id'] ?>">
                    <div class="d-flex align-items-center">
                        <!-- ลำดับ -->
                        <div class="text-muted fw-bold text-center flex-shrink-0" style="width: 28px; font-size: 14px;">
                            <?= $stu['order_number'] ?>
                        </div>

                        <!-- ชื่อ + ระดับชั้น (ยืดเต็ม) -->
                        <div class="flex-grow-1 px-2" style="min-width: 140px;">
                            <div class="fw-bold text-dark" style="font-size: 14px; line-height: 1.3;"><?= sanitize($stu['full_name']) ?></div>
                            <div class="text-secondary" style="font-size: 11px;">
                                <?= sanitize($stu['level_year']) ?>
                                <?php if($stu['term_status'] && $stu['term_status'] !== 'ปกติ'): ?>
                                    <span class="badge bg-danger ms-1" style="font-size:9px;"><?= sanitize($stu['term_status']) ?></span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- 4 ปุ่มสถานะ (fixed width) -->
                        <div class="d-flex gap-2 flex-shrink-0 status-pills">
                            <input type="radio" class="btn-check statusRadio" name="attendance[<?= $stu['student_id'] ?>]" id="st_<?= $stu['student_id'] ?>_1" value="1" autocomplete="off" <?= ($recordExist && (int)$curStatus === 1) ? 'checked' : '' ?> onchange="updateRowColor(<?= $stu['student_id'] ?>, 1)">
                            <label class="btn btn-outline-success rounded-pill status-pill" for="st_<?= $stu['student_id'] ?>_1">มา</label>

                            <input type="radio" class="btn-check statusRadio" name="attendance[<?= $stu['student_id'] ?>]" id="st_<?= $stu['student_id'] ?>_0" value="0" autocomplete="off" <?= ($recordExist && (int)$curStatus === 0) ? 'checked' : '' ?> onchange="updateRowColor(<?= $stu['student_id'] ?>, 0)">
                            <label class="btn btn-outline-danger rounded-pill status-pill" for="st_<?= $stu['student_id'] ?>_0">ขาด</label>

                            <input type="radio" class="btn-check statusRadio d-none" name="attendance[<?= $stu['student_id'] ?>]" id="st_<?= $stu['student_id'] ?>_2" value="2" autocomplete="off" <?= ($recordExist && (int)$curStatus === 2) ? 'checked' : '' ?> onchange="updateRowColor(<?= $stu['student_id'] ?>, 2)">
                            <label class="btn btn-outline-warning rounded-pill status-pill d-none" for="st_<?= $stu['student_id'] ?>_2">ป่วย</label>

                            <input type="radio" class="btn-check statusRadio d-none" name="attendance[<?= $stu['student_id'] ?>]" id="st_<?= $stu['student_id'] ?>_3" value="3" autocomplete="off" <?= ($recordExist && (int)$curStatus === 3) ? 'checked' : '' ?> onchange="updateRowColor(<?= $stu['student_id'] ?>, 3)">
                            <label class="btn btn-outline-info rounded-pill status-pill d-none" for="st_<?= $stu['student_id'] ?>_3">ลากิจ</label>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
                </div>
            </div>

            <!-- เพิ่มปุ่มล่างสุดสำหรับ Desktop ด้วย (เนื่องจาก Fixed bar อาจจะบัง) -->
            <div class="mt-4 text-center pb-5 pt-3" id="desktopSaveArea">
                <button type="button" class="btn btn-primary-custom btn-lg w-100 fw-bold rounded-pill" id="btnSaveInline" onclick="saveAttendance()">
                    <i class="bi bi-save"></i> ยืนยันการบันทึกข้อมูล
                </button>
            </div>
        </form>
    <?php endif; ?>
</div>

<!-- Fixed Summary Bar (Mobile-first UX) ย้ายออกมานอก Card เพื่อป้องกันปัญหา z-index -->
<?php if (!empty($students)): ?>
<div class="fixed-summary-bar w-100 position-fixed bottom-0 start-0 bg-white border-top shadow-lg p-3 z-index-1030 d-flex justify-content-between align-items-center" style="display: none !important; z-index: 1050 !important;">
    <div>
        <div class="d-flex gap-3" style="font-size: 13px;">
            <span class="text-success fw-bold">✅ มา <span id="countPresent" class="fs-5">0</span></span>
            <span class="text-danger fw-bold">❌ ขาด <span id="countAbsent" class="fs-5">0</span></span>
            <span class="text-warning fw-bold d-none">🤒 <span id="countSick" class="fs-5">0</span></span>
            <span class="text-info fw-bold d-none">📋 <span id="countLeave" class="fs-5">0</span></span>
        </div>
    </div>
    <button type="button" class="btn btn-primary-custom btn-lg shadow fw-bold px-4 rounded-pill" id="btnSaveBottom" onclick="saveAttendance()">
        <i class="bi bi-cloud-arrow-up-fill"></i> บันทึก
    </button>
</div>
<?php endif; ?>

<!-- Spacer for fixed bar -->
<div style="height: 100px;"></div>

<script>
// ─── Status Config ───
const STATUS_CONFIG = {
    1: { bg: 'bg-success', icon: 'bi-check2',             rowBg: ['bg-success','bg-opacity-10'] },
    0: { bg: 'bg-danger',  icon: 'bi-x-lg',               rowBg: ['bg-danger','bg-opacity-10'] },
    2: { bg: 'bg-warning', icon: 'bi-thermometer-half',    rowBg: ['bg-warning','bg-opacity-10'] },
    3: { bg: 'bg-info',    icon: 'bi-calendar-event',      rowBg: ['bg-info','bg-opacity-10'] }
};

// ─── Mark All with given status ───
function markAll(status) {
    document.querySelectorAll(`.statusRadio[value="${status}"]`).forEach(radio => {
        radio.checked = true;
        const sid = radio.name.match(/\[(\d+)\]/)[1];
        updateRowColor(sid, status);
    });
}

// ─── Update Row Color based on selected status ───
function updateRowColor(studentId, status) {
    const row = document.querySelector(`.student-row[data-id="${studentId}"]`);
    if(row) {
        const cfg = STATUS_CONFIG[status];
        row.classList.remove('bg-success','bg-danger','bg-warning','bg-info','bg-opacity-10');
        cfg.rowBg.forEach(c => row.classList.add(c));
    }
    updateCounters();
}

// ─── Update summary counters ───
function updateCounters() {
    const allRadios = document.querySelectorAll('.statusRadio:checked');
    let counts = {1:0, 0:0, 2:0, 3:0};
    allRadios.forEach(r => { counts[parseInt(r.value)]++; });
    
    const el = (id, val) => { const e = document.getElementById(id); if(e) e.innerText = val; };
    el('countPresent', counts[1]);
    el('countAbsent', counts[0]);
    el('countSick', counts[2]);
    el('countLeave', counts[3]);
    
    const fixedBar = document.querySelector('.fixed-summary-bar');
    if (fixedBar) {
        fixedBar.style.setProperty('display', 'flex', 'important');
        const dsa = document.getElementById('desktopSaveArea');
        if(dsa) dsa.classList.add('d-none');
    }
}

// Initial Sync on load
document.addEventListener('DOMContentLoaded', () => {
    updateCounters();
});

// ─── AJAX Save Attendance ───
function saveAttendance() {
    const form = document.getElementById('attendanceForm');
    if(!form) return;

    const offlineBar = document.querySelector('.offline-bar');
    if (offlineBar && !offlineBar.classList.contains('d-none')) {
        showToast('ไม่สามารถบันทึกได้ กรุณาตรวจสอบการเชื่อมต่ออินเทอร์เน็ต', 'danger');
        return;
    }

    const btnBtm = document.getElementById('btnSaveBottom');
    const btnInl = document.getElementById('btnSaveInline');
    const oriTextBtm = btnBtm ? btnBtm.innerHTML : '';
    const oriTextInl = btnInl ? btnInl.innerHTML : '';

    if(btnBtm) btnBtm.innerHTML = '<span class="spinner-border spinner-border-sm"></span> กำลังบันทึก...';
    if(btnInl) btnInl.innerHTML = '<span class="spinner-border spinner-border-sm"></span> กำลังบันทึก...';
    if(btnBtm) btnBtm.classList.add('disabled');
    if(btnInl) btnInl.classList.add('disabled');

    // สร้าง FormData จาก form — Radio buttons จะส่งค่าที่เลือกมาเอง
    const formData = new FormData(form);

    apiFetch('ajax/save_attendance', {
        method: 'POST',
        body: formData
    })
    .then(res => {
        if (res.success) {
            showToast(res.message, 'success');
            const fixedBar = document.querySelector('.fixed-summary-bar');
            if (fixedBar) {
                fixedBar.classList.add('bg-success', 'bg-opacity-25');
                setTimeout(() => {
                    fixedBar.classList.remove('bg-success', 'bg-opacity-25');
                }, 1000);
            }
            // อัปเดตป้ายเตือน
            const statusBadge = document.querySelector('.badge.bg-warning');
            if (statusBadge) {
                statusBadge.className = 'badge bg-success ms-2';
                statusBadge.innerHTML = '<i class="bi bi-check-circle"></i> บันทึกแล้ว';
            }
        } else {
            showToast(res.message || 'เกิดข้อผิดพลาดในการบันทึก', 'danger');
        }
    })
    .catch(err => {
        console.error(err);
        showToast('ระบบเครือข่ายขัดข้อง หรือเซสชั่นหมดอายุ กรุณารีเฟรชหน้า', 'warning');
    })
    .finally(() => {
        if(btnBtm) { btnBtm.innerHTML = oriTextBtm; btnBtm.classList.remove('disabled'); }
        if(btnInl) { btnInl.innerHTML = oriTextInl; btnInl.classList.remove('disabled'); }
    });
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
