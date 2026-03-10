<?php
/**
 * ดาวน์โหลดรายงานเป็น Excel CSV
 * บังคับ Encoding เป็น UTF-8 with BOM เพื่อให้เปิดใน Microsoft Excel ได้ภาษาไทยตรงเป๊ะ (SRS NFR Duplicate/Export)
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

requireLogin();
$db = getDB();

$filterTermId = $_GET['term_id'] ?? '';
$filterGroup = trim($_GET['group'] ?? '');
$filterAdvisorId = $_GET['advisor_id'] ?? '';

// ล็อคการดูรายงาน
$user = currentUser();
if ($user['role'] === 'advisor') {
    $filterAdvisorId = $user['user_id'];
}

if (empty($filterTermId)) {
    die("ไม่พบรหัสกิจกรรม");
}

// ข้อมูล Term
$stmtTerm = $db->prepare("SELECT * FROM activity_terms WHERE term_id = :id");
$stmtTerm->execute([':id' => $filterTermId]);
$term = $stmtTerm->fetch();

if (!$term) {
    die("ไม่พบกิจกรรม");
}

// 1. คำนวณวันทำการ
$excludedDates = json_decode($term['excluded_dates'] ?: '[]', true);
$workingDays = getWorkingDays($term['start_date'], $term['end_date'], $excludedDates);
$totalSessions = count($workingDays) * 2;
$passPercentage = (int)$term['pass_percentage'];

// 2. Query ดึงรายชื่อเด็ก
$sql = "
    SELECT s.*, 
           u.full_name as advisor_name,
           u.username as advisor_user,
           COALESCE(SUM(CASE WHEN ar.status = 1 THEN 1 ELSE 0 END), 0) as present_count,
           COALESCE(SUM(CASE WHEN ar.status = 0 THEN 1 ELSE 0 END), 0) as absent_count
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

// 3. Query ข้อมูลรายวันเพื่อลงตาราง Grid
$studentIds = array_column($students, 'student_id');
$attendanceData = []; 
if (!empty($studentIds)) {
    $inQuery = implode(',', array_fill(0, count($studentIds), '?'));
    $sqlGrid = "SELECT student_id, activity_date, session, status FROM attendance_records WHERE student_id IN ($inQuery)";
    $stmtGrid = $db->prepare($sqlGrid);
    $stmtGrid->execute($studentIds);
    while($row = $stmtGrid->fetch()) {
        $attendanceData[$row['student_id']][$row['activity_date']][$row['session']] = $row['status'];
    }
}

// ─── Export Logic ───
$filename = "attendance_report_" . date('Y-m-d') . ".xls";

// แจ้ง Browser ให้โหลดหน้าเว็บนี้เป็นไฟล์ Excel (.xls)
header("Content-Type: application/vnd.ms-excel; charset=utf-8");
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Pragma: no-cache");
header("Expires: 0");

$advisorNameForSig = '';
if ($filterAdvisorId) {
    $stmtAdv = $db->prepare("SELECT full_name FROM users WHERE user_id = ?");
    $stmtAdv->execute([$filterAdvisorId]);
    $advisorNameForSig = $stmtAdv->fetchColumn();
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: 'Sarabun', 'Tahoma', sans-serif; font-size: 11pt; }
        table { border-collapse: collapse; width: 100%; border: 1px solid #000; }
        th, td { border: 1px solid #000; padding: 5px; }
        th { background-color: #f2f2f2; text-align: center; font-weight: bold; }
        .text-center { text-align: center; }
        .text-start { text-align: left; }
        .header-title { text-align: center; font-size: 14pt; font-weight: bold; margin-bottom: 5px; }
        .header-subtitle { text-align: center; font-size: 12pt; margin-bottom: 15px; }
    </style>
</head>
<body>

    <div class="header-title">ใบเช็คชื่อ นักเรียน นักศึกษา กิจกรรมเข้าแถวเคารพธงชาติ และกิจกรรมจิตอาสา</div>
    <div class="header-subtitle">ระหว่างวันที่ <?= formatThaiDate($term['start_date']) ?> ถึง <?= formatThaiDate($term['end_date']) ?> แผนกวิชา เทคโนโลยีธุรกิจดิจิทัล</div>
    
    <?php if($filterGroup): ?>
        <div style="margin-bottom: 15px;">กลุ่มเรียน: <?= sanitize($filterGroup) ?></div>
    <?php endif; ?>

    <table>
        <thead>
            <tr>
                <th rowspan="2" width="50">ลำดับ</th>
                <th rowspan="2" width="200">ชื่อ-นามสกุล</th>
                <th rowspan="2" width="80">ชั้นปี</th>
                <th rowspan="2" width="80">ติด/ยื่นปี</th>
                <th rowspan="2" width="90">ชั่วโมง<br>จิตอาสา</th>
                
                <?php 
                $dayCount = 1;
                foreach($workingDays as $date): ?>
                    <th colspan="2"><?= $dayCount++ ?><br><span style="font-weight:normal; font-size:9pt;"><?= date('d/m', strtotime($date)) ?></span></th>
                <?php endforeach; ?>
                
                <th rowspan="2" width="60">มา<br>(ครั้ง)</th>
                <th rowspan="2" width="60">ขาด<br>(ครั้ง)</th>
                <th rowspan="2" width="60">ผ่าน</th>
                <th rowspan="2" width="60">ไม่<br>ผ่าน</th>
                <th rowspan="2" width="150">หมายเหตุ</th>
            </tr>
            <tr>
                <?php foreach($workingDays as $date): ?>
                    <th style="font-weight:normal; font-size: 10pt;">ช.</th>
                    <th style="font-weight:normal; font-size: 10pt;">บ.</th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($students as $stu): 
                $percentVal = $totalSessions > 0 ? floor(($stu['present_count'] / $totalSessions) * 100) : 0;
                $isPass = $percentVal >= $passPercentage;
            ?>
            <tr>
                <td class="text-center"><?= $stu['order_number'] ?></td>
                <td class="text-start"><?= sanitize($stu['full_name']) ?></td>
                <td class="text-center"><?= sanitize($stu['level_year']) ?></td>
                <td class="text-center"><?= sanitize($stu['term_status']) === 'ปกติ' ? '-' : sanitize($stu['term_status']) ?></td>
                <td class="text-center"><?= (int)($term['volunteer_hours'] ?? 30) ?></td>
                
                <?php foreach($workingDays as $date): 
                    $statM = $attendanceData[$stu['student_id']][$date]['morning'] ?? null;
                    $statA = $attendanceData[$stu['student_id']][$date]['afternoon'] ?? null;
                    $iconM = $statM === 1 ? '/' : ($statM === 0 ? 'X' : '');
                    $iconA = $statA === 1 ? '/' : ($statA === 0 ? 'X' : '');
                ?>
                    <td class="text-center"><?= $iconM ?></td>
                    <td class="text-center"><?= $iconA ?></td>
                <?php endforeach; ?>
                
                <td class="text-center" style="font-weight:bold;"><?= $stu['present_count'] ?></td>
                <td class="text-center"><?= $stu['absent_count'] ?></td>
                <td class="text-center"><?= ($totalSessions > 0 && $isPass) ? '/' : '' ?></td>
                <td class="text-center"><?= ($totalSessions > 0 && !$isPass) ? 'X' : '' ?></td>
                <td class="text-start"></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <br><br><br>
    
    <table style="border: none !important;">
        <tr>
            <td style="border: none !important; text-align: right;" width="70%"></td>
            <td style="border: none !important; text-align: center;" width="30%">
                <div>ลงชื่อ.........................................................</div>
                <div style="margin-top: 5px;">( <?= $advisorNameForSig ? sanitize($advisorNameForSig) : '.........................................................' ?> )</div>
                <div style="margin-top: 5px;">ครูที่ปรึกษา</div>
            </td>
        </tr>
    </table>

</body>
</html>
<?php exit; ?>
