<?php
/**
 * หน้าสรุปรายงาน (Report)
 * ดูสถิติการมาเข้าร่วมกิจกรรม และคำนวณผ่าน/ไม่ผ่านตามเกณฑ์
 * รองรับการกรองตามเทอม และกลุ่ม/ห้อง
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/csrf.php';

requireLogin();
$db = getDB();

// ดึงรายการ Term ทั้งหมดสำหรับ Dropdown
$terms = $db->query("SELECT * FROM activity_terms ORDER BY term_id DESC")->fetchAll();
$activeTermId = null;
foreach ($terms as $t) {
    if ($t['is_active']) {
        $activeTermId = $t['term_id'];
        break;
    }
}

// ─── Filters ───
$filterTermId = $_GET['term_id'] ?? $activeTermId;
$filterGroup = trim($_GET['group'] ?? '');
$filterAdvisorId = $_GET['advisor_id'] ?? '';

// ล็อคการดูรายงาน: ถ้าเข้าด้วยครูที่ปรึกษา จะดูได้เฉพาะของตัวเอง (Admin ดูได้หมด)
$user = currentUser();
$canCheckAll = isAdmin() || (!empty($user['can_check_all']) && $user['can_check_all']);
if (!$canCheckAll && $user['role'] === 'advisor') {
    $filterAdvisorId = $user['user_id'];
}

// หาข้อมูลของ Term ที่เลือก
$selectedTerm = null;
foreach ($terms as $t) {
    if ($t['term_id'] == $filterTermId) {
        $selectedTerm = $t;
        break;
    }
}

$students = [];
$totalWorkingDays = 0;
$totalSessions = 0;

if ($selectedTerm) {
    // 1. คำนวณวันทำการจริงใน Term นี้
    $excludedDates = json_decode($selectedTerm['excluded_dates'] ?: '[]', true);
    $workingDays = getWorkingDays($selectedTerm['start_date'], $selectedTerm['end_date'], $excludedDates);
    
    // กิจกรรมจัดวันละ 2 รอบ (เช้า-บ่าย)
    $totalWorkingDays = count($workingDays);
    $totalSessions = $totalWorkingDays * 2;
    $passPercentage = (int)$selectedTerm['pass_percentage'];
    
    // จำนวนครั้งขั้นต่ำที่ต้องมาเพื่อให้ผ่านเกณฑ์
    // สูตร: ceil(ทศนิยม) เช่น 80% ของ 20 ครั้ง = 16 ครั้ง
    // ถ้า $totalSessions = 0 (เช่นยังไม่ถึงวันเปิดเทอม) การผ่าน/ไม่ผ่านยังประเมินไม่ได้
    $minRequiredSessions = ceil(($totalSessions * $passPercentage) / 100);

    // 2. Query ดึงรายชื่อเด็ก พร้อมนับจำนวนครั้งที่ "มา" "ขาด" "ป่วย" "ลากิจ" รวมทั้งหมดในเทอมนี้
    $sql = "
        SELECT s.*, 
               u.full_name as advisor_name,
               COALESCE(SUM(CASE WHEN ar.status = 1 THEN 1 ELSE 0 END), 0) as present_count,
               COALESCE(SUM(CASE WHEN ar.status = 0 THEN 1 ELSE 0 END), 0) as absent_count,
               COALESCE(SUM(CASE WHEN ar.status = 2 THEN 1 ELSE 0 END), 0) as sick_count,
               COALESCE(SUM(CASE WHEN ar.status = 3 THEN 1 ELSE 0 END), 0) as leave_count
        FROM students s
        LEFT JOIN users u ON s.advisor_id = u.user_id
        LEFT JOIN attendance_records ar ON s.student_id = ar.student_id AND ar.session IN ('morning', 'afternoon')
        WHERE s.activity_term_id = :tid 
          AND s.is_deleted = 0
    ";
    
    $params = [':tid' => $filterTermId];

    if ($filterAdvisorId) {
        $sql .= " AND s.advisor_id = :adv";
        $params[':adv'] = $filterAdvisorId;
    }
    if ($filterGroup) {
        $sql .= " AND s.level_year LIKE :grp";
        $params[':grp'] = "%$filterGroup%";
    }

    $sql .= " GROUP BY s.student_id ORDER BY s.order_number ASC, s.student_id ASC";
    
    $stmtStudents = $db->prepare($sql);
    $stmtStudents->execute($params);
    $students = $stmtStudents->fetchAll();

    // 3. Query ดึงข้อมูลการเช็คชื่อรายวันของเด็กทุกคนในกลุ่มที่กรองมา เพื่อเอามาวาด Grid
    $studentIds = array_column($students, 'student_id');
    $attendanceData = []; // รูปแบบ: $attendanceData[student_id][date][session] = status
    if (!empty($studentIds)) {
        $inQuery = implode(',', array_fill(0, count($studentIds), '?'));
        // parameters ใส่ term id ไม่ได้แล้ว เพราะ WHERE IN (?) ใช้ Indexed Array
        $sqlGrid = "SELECT student_id, activity_date, session, status FROM attendance_records WHERE student_id IN ($inQuery)";
        $stmtGrid = $db->prepare($sqlGrid);
        $stmtGrid->execute($studentIds);
        while($row = $stmtGrid->fetch()) {
            $attendanceData[$row['student_id']][$row['activity_date']][$row['session']] = $row['status'];
        }
    }
}

$pageTitle = 'รายงานสรุปผลการเข้าร่วมกิจกรรม';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
    <h3 class="mb-0 text-primary" style="color: var(--primary-purple) !important;">
        <i class="bi bi-file-earmark-bar-graph"></i> รายงานสรุปผล
    </h3>
    
    <?php if (!empty($students)): ?>
        <div class="d-flex gap-2">
            <button onclick="window.print()" class="btn btn-outline-primary fw-bold shadow-sm rounded-pill px-4">
                <i class="bi bi-printer"></i> พิมพ์รายงาน
            </button>
            <a href="export_excel?term_id=<?= urlencode($filterTermId) ?>&group=<?= urlencode($filterGroup) ?>&advisor_id=<?= urlencode($filterAdvisorId) ?>" class="btn btn-success fw-bold shadow-sm rounded-pill px-4">
                <i class="bi bi-file-earmark-excel"></i> ดาวน์โหลด Excel
            </a>
        </div>
    <?php endif; ?>
</div>

<!-- ── Filter Card ── -->
<div class="card-custom mb-4 p-3 bg-light border">
    <form method="GET" class="row g-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label small fw-bold mb-1">ช่วงกิจกรรม</label>
            <select name="term_id" class="form-select form-select-sm" onchange="this.form.submit()">
                <?php if(empty($terms)): ?>
                    <option value="">-- ไม่มีข้อมูล --</option>
                <?php endif; ?>
                <?php foreach($terms as $t): ?>
                    <option value="<?= $t['term_id'] ?>" <?= $filterTermId == $t['term_id'] ? 'selected' : '' ?>>
                        <?= sanitize($t['term_name']) ?> <?= $t['is_active'] ? '(Active)' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        
        <?php if ($canCheckAll): ?>
        <div class="col-md-3">
            <label class="form-label small fw-bold mb-1">ครูที่ปรึกษา</label>
            <select name="advisor_id" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">-- ดูทั้งหมด --</option>
                <?php 
                $advisors = $db->query("SELECT user_id, full_name FROM users WHERE role = 'advisor' ORDER BY full_name")->fetchAll();
                foreach($advisors as $a): ?>
                    <option value="<?= $a['user_id'] ?>" <?= $filterAdvisorId == $a['user_id'] ? 'selected' : '' ?>>
                        <?= sanitize($a['full_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>

        <div class="col-md-3">
            <label class="form-label small fw-bold mb-1">กรองระดับชั้น/กลุ่ม</label>
            <input type="text" name="group" class="form-control form-control-sm" placeholder="เช่น ปวช.1/1" value="<?= sanitize($filterGroup) ?>">
        </div>
        
        <div class="col-md-2">
            <button type="submit" class="btn btn-sm btn-outline-primary w-100 mb-0"><i class="bi bi-search"></i> ค้นหา</button>
        </div>
    </form>
</div>

<!-- ── Term Info & Summary Widget ── -->
<?php if ($selectedTerm): 
    $passCount = 0;
    $failCount = 0;
    
    // Pre-calculate summary (ลาป่วย/ลากิจ นับเป็นมาด้วย)
    foreach ($students as $stu) {
        $effectivePresent = $stu['present_count'] + $stu['sick_count'] + $stu['leave_count'];
        $percent = $totalSessions > 0 ? floor(($effectivePresent / $totalSessions) * 100) : 0;
        if ($percent >= $passPercentage) $passCount++; else $failCount++;
    }
?>
<div class="row g-3 mb-4">
    <!-- Info Card -->
    <div class="col-md-6 col-lg-7">
        <div class="card card-custom h-100 border-0 bg-primary bg-opacity-10 position-relative">
            <i class="bi bi-info-circle position-absolute opacity-25" style="font-size: 6rem; right: -15px; bottom: -20px; color: var(--primary-purple);"></i>
            <h5 class="fw-bold text-primary mb-3" style="color: var(--primary-purple) !important;">ข้อมูลเกณฑ์ประเมินกิจกรรม</h5>
            
            <div class="row text-dark small leading-relaxed">
                <div class="col-6">
                    <div class="text-secondary">ระยะเวลาการจัด</div>
                    <div class="fw-bold mb-2"><?= formatThaiDate($selectedTerm['start_date'], true) ?> – <?= formatThaiDate($selectedTerm['end_date'], true) ?></div>
                    
                    <div class="text-secondary">วันจัดกิจกรรมจริง (หักวันหยุด)</div>
                    <div class="fw-bold"><?= $totalWorkingDays ?> วัน (<span class="text-primary"><?= $totalSessions ?> ครั้ง</span>)</div>
                </div>
                <div class="col-6">
                    <div class="text-secondary">เกณฑ์การผ่าน</div>
                    <div class="fw-bold mb-2"><span class="badge bg-success rounded-pill"><?= $passPercentage ?>%</span> ขึ้นไป</div>
                    
                    <div class="text-secondary">จำนวนครั้งที่ต้องมา</div>
                    <div class="fw-bold text-success fs-5"><?= $minRequiredSessions ?> <small class="text-dark fs-6">ครั้ง/รอบ</small></div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Stats Widget -->
    <?php if (count($students) > 0): ?>
    <div class="col-md-6 col-lg-5">
        <div class="card card-custom h-100 border-0 p-3">
            <h6 class="text-secondary fw-bold mb-3">สรุปผลภาพรวม (<?= count($students) ?> คน)</h6>
            
            <div class="d-flex justify-content-between mb-3">
                <div class="text-center px-2 flex-fill border-end">
                    <div class="fs-2 fw-bold text-success"><?= $passCount ?></div>
                    <div class="small text-muted">ผ่านเกณฑ์</div>
                </div>
                <div class="text-center px-2 flex-fill">
                    <div class="fs-2 fw-bold text-danger"><?= $failCount ?></div>
                    <div class="small text-muted">ไม่ผ่าน / รส.</div>
                </div>
            </div>
            
            <!-- Progress Bar -->
            <?php $passRatio = count($students) > 0 ? ($passCount / count($students)) * 100 : 0; ?>
            <div class="progress" style="height: 8px;">
                <div class="progress-bar bg-success" role="progressbar" style="width: <?= $passRatio ?>%"></div>
                <div class="progress-bar bg-danger" role="progressbar" style="width: <?= 100-$passRatio ?>%"></div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- ── Print Styles ── -->
<style>
@media print {
    @page { size: A4 landscape; margin: 10mm; }
    body { background: #fff; font-size: 11pt; color: #000; }
    /* ซ่อนส่วนที่ไม่ต้องการพริ้นต์ */
    nav, .card-custom.bg-light, .row.g-3.mb-4, .btn, .empty-state, title, .print-settings-panel {
        display: none !important;
    }
    .card-custom { box-shadow: none !important; border: none !important; }
    /* ลบ Scrollbar ของ Table Responsive ออกตอน Print ไม่งั้นตารางจะแหว่ง */
    .table-responsive { overflow-x: visible !important; display: block; width: 100%; }
    /* จัดตารางสำหรับการพริ้นต์ */
    .table { border: 1px solid #000 !important; font-size: 10pt; }
    .table th, .table td { border: 1px solid #000 !important; padding: 4px !important; }
    .table-light { background-color: #eee !important; -webkit-print-color-adjust: exact; }
    .badge { border: 1px solid #000; color: #000; background: transparent; padding: 2px 5px; }
    .text-success, .text-danger, .text-primary { color: #000 !important; }
    /* แสดง Header ลับสำหรับพริ้นต์เท่านั้น */
    .print-header { display: block !important; text-align: center; margin-bottom: 15px; }
    .print-signature { display: flex !important; margin-top: 40px; justify-content: flex-end; page-break-inside: avoid; }
}
.print-header { display: none; }
.print-signature { display: none; }
</style>

<!-- ตั้งค่าการแสดงผลก่อนพิมพ์ -->
<?php if ($selectedTerm && !empty($students)): ?>
<div class="card card-custom mb-3 print-settings-panel">
    <div class="d-flex align-items-center flex-wrap gap-3 p-3">
        <span class="fw-bold text-secondary me-1"><i class="bi bi-gear"></i> ตั้งค่าคอลัมน์:</span>
        <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" id="toggleColPresent" checked onchange="toggleCol('present', this.checked)">
            <label class="form-check-label text-success fw-bold" for="toggleColPresent">มา</label>
        </div>
        <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" id="toggleColAbsent" checked onchange="toggleCol('absent', this.checked)">
            <label class="form-check-label text-danger fw-bold" for="toggleColAbsent">ขาด</label>
        </div>

    </div>
</div>
<?php endif; ?>

<!-- ── Main Table (Grid Format) ── -->
<div class="card-custom">
    <?php if (!$selectedTerm): ?>
        <div class="empty-state">
            <i class="bi bi-calendar-x empty-icon text-muted"></i>
            <h5 class="fw-bold">ยังไม่ได้เลือกช่วงกิจกรรม</h5>
    <?php elseif (empty($students)): ?>
        <div class="empty-state">
            <i class="bi bi-people empty-icon text-muted"></i>
            <h5 class="fw-bold">ไม่พบรายชื่อนักศึกษาในตารางการเช็คชื่อนี้</h5>
            <p>ลองเปลี่ยนตัวกรองระดับชั้น หรือตรวจสอบการนำเข้าข้อมูล</p>
        </div>
    <?php else: ?>
        
        <!-- พิมพ์หัวข้อเฉพาะตอน Print -->
        <div class="print-header">
            <h4 class="fw-bold mb-1">ใบเช็คชื่อ นักเรียน นักศึกษา กิจกรรมเข้าแถวเคารพธงชาติ และกิจกรรมจิตอาสา</h4>
            <div class="mb-2">ระหว่างวันที่ <?= formatThaiDate($selectedTerm['start_date']) ?> ถึง <?= formatThaiDate($selectedTerm['end_date']) ?> แผนกวิชา เทคโนโลยีธุรกิจดิจิทัล</div>
            <?php if($filterGroup): ?><div>กลุ่มเรียน: <?= sanitize($filterGroup) ?></div><?php endif; ?>
        </div>

        <div class="table-responsive">
            <table class="table table-hover table-bordered align-middle mb-0 bg-white" style="min-width: 1200px;">
                <thead class="table-light text-center align-middle" style="font-size: 13px;">
                    <tr>
                        <th rowspan="2" width="50">ลำดับ</th>
                        <th rowspan="2" width="200" class="text-start">ชื่อ-นามสกุล</th>
                        <th rowspan="2" width="80">ชั้นปี</th>
                        <th rowspan="2" width="80">ติด/ยื่นปี</th>
                        <th rowspan="2" width="80" style="font-size:11px;">ชั่วโมง<br>จิตอาสา</th>
                        
                        <?php 
                        // สร้าง Header คอลัมน์วันทำการ
                        $dayCount = 1;
                        foreach($workingDays as $date): ?>
                            <th colspan="2" class="p-1" style="font-size:11px;">
                                <?= $dayCount++ ?><br>
                                <span class="fw-normal text-muted"><?= date('d/m', strtotime($date)) ?></span>
                            </th>
                        <?php endforeach; ?>
                        
                        <th rowspan="2" width="50" style="font-size:11px;" data-col="present">มา<br>(ครั้ง)</th>
                        <th rowspan="2" width="50" style="font-size:11px;" data-col="absent">ขาด<br>(ครั้ง)</th>

                        <th rowspan="2" width="50">ผ่าน</th>
                        <th rowspan="2" width="50">ไม่<br>ผ่าน</th>
                        <th rowspan="2" width="100">หมายเหตุ</th>
                    </tr>
                    <tr>
                        <?php foreach($workingDays as $date): ?>
                            <th class="p-1 text-muted" style="font-size:10px; font-weight:normal;">ช.</th>
                            <th class="p-1 text-muted" style="font-size:10px; font-weight:normal;">บ.</th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody style="font-size: 13px;">
                    <?php foreach ($students as $stu): 
                        $effectivePresent = $stu['present_count'] + $stu['sick_count'] + $stu['leave_count'];
                        $percentVal = $totalSessions > 0 ? floor(($effectivePresent / $totalSessions) * 100) : 0;
                        $isPass = $percentVal >= $passPercentage;
                    ?>
                    <tr>
                        <td class="text-center text-muted"><?= $stu['order_number'] ?></td>
                        <td class="fw-bold text-dark text-start">
                            <?= sanitize($stu['full_name']) ?>
                            <?php if ((isAdmin() || ($_SESSION['can_check_all'] ?? 0)) && !$filterAdvisorId): ?>
                                <br><small class="text-secondary fw-normal"><i class="bi bi-person"></i> อ. <?= sanitize($stu['advisor_name']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td class="text-center text-muted"><?= sanitize($stu['level_year']) ?></td>
                        <td class="text-center"><?= sanitize($stu['term_status']) === 'ปกติ' ? '-' : sanitize($stu['term_status']) ?></td>
                        <td class="text-center text-muted"><?= (int)($selectedTerm['volunteer_hours'] ?? 30) ?></td>
                        
                        <?php 
                        // วาดเครื่องหมายเช็คชื่อรายวัน
                        foreach($workingDays as $date): 
                            $statM = $attendanceData[$stu['student_id']][$date]['morning'] ?? null;
                            $statA = $attendanceData[$stu['student_id']][$date]['afternoon'] ?? null;
                            
                            // Icon + สี ตามสถานะ
                            $iconMap = [1 => '✔', 0 => '✘', 2 => 'ป', 3 => 'ล'];
                            $classMap = [1 => 'text-success', 0 => 'text-danger', 2 => 'text-warning', 3 => 'text-info'];
                            $iconM = isset($iconMap[$statM]) ? $iconMap[$statM] : '';
                            $iconA = isset($iconMap[$statA]) ? $iconMap[$statA] : '';
                            $clsM = $classMap[$statM] ?? '';
                            $clsA = $classMap[$statA] ?? '';
                        ?>
                            <td class="text-center p-1 border-end-0 <?= $clsM ?>"><?= $iconM ?></td>
                            <td class="text-center p-1 border-start-0 <?= $clsA ?>"><?= $iconA ?></td>
                        <?php endforeach; ?>
                        
                        <td class="text-center fw-bold text-success bg-light" data-col="present"><?= $stu['present_count'] ?></td>
                        <td class="text-center fw-bold text-danger bg-light" data-col="absent"><?= $stu['absent_count'] ?></td>

                        
                        <td class="text-center bg-light">
                            <?= ($totalSessions > 0 && $isPass) ? '✔' : '' ?>
                        </td>
                        <td class="text-center bg-light">
                            <?= ($totalSessions > 0 && !$isPass) ? '✘' : '' ?>
                        </td>
                        <td class="text-start" style="font-size: 11px;"></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <!-- ลายเซ็นต์ครูที่ปรึกษา (แสดงเฉพาะตอน Print) -->
        <?php 
        $advisorNameForSig = '';
        if ($filterAdvisorId) {
            $stmtAdv = $db->prepare("SELECT full_name FROM users WHERE user_id = ?");
            $stmtAdv->execute([$filterAdvisorId]);
            $advisorNameForSig = $stmtAdv->fetchColumn();
        }
        ?>
        <div class="print-signature">
            <div class="text-center" style="width: 250px;">
                <div style="margin-bottom: 5px;">ลงชื่อ........................................................</div>
                <div>( <?= $advisorNameForSig ? sanitize($advisorNameForSig) : '.........................................................' ?> )</div>
                <?php if ($filterAdvisorId): ?>
                    <div class="mt-1">ครูที่ปรึกษา</div>
                <?php else: ?>
                    <div class="mt-1">ตำแหน่ง................................</div>
                <?php endif; ?>
            </div>
        </div>

    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

<script>
function toggleCol(colName, show) {
    document.querySelectorAll(`[data-col="${colName}"]`).forEach(el => {
        el.style.display = show ? '' : 'none';
    });
}
</script>
