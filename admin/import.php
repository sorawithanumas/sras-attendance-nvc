<?php
/**
 * นำเข้ารายชื่อนักศึกษา (Import CSV)
 * อ้างอิงจาก SRS 8.10 (Import Loading/State) และ NFR Duplicate Handling
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/csrf.php';

requireAdmin();
$db = getDB();

$pageTitle = 'นำเข้ารายชื่อนักศึกษา';
$error = '';
$previewData = null;
$importStats = null;

// ดึง Term ปัจจุบันที่ Active
$stmtActive = $db->query("SELECT term_id, term_name FROM activity_terms WHERE is_active = 1 LIMIT 1");
$activeTerm = $stmtActive->fetch();

if (!$activeTerm) {
    $error = "คุณต้องมีช่วงกิจกรรมที่เปิดใช้งาน (Active Term) ก่อนจึงจะนำเข้ารายชื่อได้";
}

// โหลดรายชื่อครูทั้งหมดที่มีในระบบ เพื่อใช้อ้างอิง (Match จากชื่อ)
$advisors = [];
if ($activeTerm) {
    $stmtAdv = $db->query("SELECT user_id, full_name, username FROM users WHERE role = 'advisor'");
    while ($row = $stmtAdv->fetch()) {
        $advisors[$row['full_name']] = $row;
    }
}

// ─── 1. อัปโหลด & สร้าง Preview ───
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['csv_file']) && $activeTerm) {
    requireCsrfToken();
    $file = $_FILES['csv_file'];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = "เกิดข้อผิดพลาดในการอัปโหลดไฟล์ (Error Code: " . $file['error'] . ")";
    } else {
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if ($ext !== 'csv') {
            $error = "รองรับเฉพาะไฟล์ .csv เท่านั้น";
        } else {
            // อ่านเนื้อหาไฟล์
            $content = file_get_contents($file['tmp_name']);
            // แปลง Encoding เป็น UTF-8
            $content = convertToUtf8($content);
            
            // ใช้ temp file เพื่อให้ fgetcsv ทำงานได้ง่ายๆ
            $tmpHtmlDecoded = tmpfile();
            fwrite($tmpHtmlDecoded, $content);
            rewind($tmpHtmlDecoded);

            $rows = [];
            $header = null;
            $rowNum = 0;

            while (($data = fgetcsv($tmpHtmlDecoded, 1000, ",")) !== FALSE) {
                $rowNum++;
                // ข้ามแถวว่าง
                if (empty(implode('', $data))) continue;

                if ($rowNum === 1) {
                    $header = $data; // แถวแรกเป็น Header
                    continue;
                }
                
                // โครงสร้าง (ตามฟอร์มทั่วไป): [0]ลำดับที่, [1]ชื่อ-สกุล, [2]ระดับชั้น/กลุ่ม, [3]สถานะ(1=ปกติ), [4]ครูที่ปรึกษา
                $orderNumber = (int)($data[0] ?? 0);
                $fullName = trim($data[1] ?? '');
                $levelYear = trim($data[2] ?? '');
                $termStatus = trim($data[3] ?? '');
                $advisorNameRaw = trim($data[4] ?? '');

                if (empty($fullName)) continue;

                // ตรวจสอบว่ามีครูนี้ในระบบหรือไม่
                // (ตัดคำนำหน้าออกคร่าวๆ หรือ แมตช์ตรงๆ)
                $advisorId = null;
                $advisorStatusText = 'ไม่พบในระบบ';
                
                // ลองแมตช์ชื่อตรงๆ หรือค้นหาที่มีคำเดียวกัน
                foreach ($advisors as $dbAdvName => $advData) {
                    if (strpos($advisorNameRaw, $dbAdvName) !== false || strpos($dbAdvName, $advisorNameRaw) !== false) {
                        $advisorId = $advData['user_id'];
                        $advisorStatusText = $dbAdvName;
                        break;
                    }
                }

                // ตรวจสอบว่าเด็กคนนี้ (ชื่อ + Term) มีในฐานข้อมูลแล้วหรือไม่ (Duplicate Check)
                $isDuplicate = false;
                $stmtCheck = $db->prepare("SELECT student_id, is_deleted FROM students WHERE full_name = :n AND activity_term_id = :tid");
                $stmtCheck->execute([':n' => $fullName, ':tid' => $activeTerm['term_id']]);
                $existing = $stmtCheck->fetch();

                if ($existing) {
                    $isDuplicate = true;
                }

                $rows[] = [
                    'order' => $orderNumber,
                    'full_name' => $fullName,
                    'level_year' => $levelYear,
                    'term_status' => $termStatus,
                    'advisor_raw' => $advisorNameRaw,
                    'advisor_id' => $advisorId,
                    'advisor_match' => $advisorStatusText,
                    'is_duplicate' => $isDuplicate,
                    'existing_id' => $existing ? $existing['student_id'] : null,
                    'is_deleted_in_db' => $existing ? $existing['is_deleted'] : 0
                ];
            }
            fclose($tmpHtmlDecoded);

            if (empty($rows)) {
                $error = "ไม่พบข้อมูลในไฟล์ CSV (หรือรูปแบบไม่ถูกต้อง)";
            } else {
                $previewData = $rows;
                // เก็บลง Session ไว้ตอนกดยืนยันจะได้ไม่ต้องอัปโหลดใหม่
                $_SESSION['import_preview'] = $previewData;
            }
        }
    }
}

// ─── 2. ยืนยันการนำเข้า (Confirm Import) ───
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_import']) && $activeTerm) {
    requireCsrfToken();
    $previewData = $_SESSION['import_preview'] ?? null;
    $duplicatePolicy = $_POST['duplicate_policy'] ?? 'skip'; // skip, update, add
    
    if (!$previewData) {
        $error = "ไม่พบข้อมูลสำหรับนำเข้า กรุณาอัปโหลดไฟล์ใหม่";
    } else {
        $stats = ['added' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => 0];
        
        try {
            $db->beginTransaction();
            
            $stmtInsert = $db->prepare("
                INSERT INTO students (order_number, full_name, level_year, term_status, advisor_id, activity_term_id, volunteer_hours)
                VALUES (:ord, :name, :lvl, :stat, :adv, :tid, 30)
            ");
            
            $stmtUpdate = $db->prepare("
                UPDATE students 
                SET order_number = :ord, level_year = :lvl, term_status = :stat, advisor_id = :adv, is_deleted = 0
                WHERE student_id = :id
            ");

            foreach ($previewData as $row) {
                // ข้ามถ้าไม่พบครูที่ปรึกษาในระบบ
                if (!$row['advisor_id']) {
                    $stats['errors']++;
                    continue;
                }

                if ($row['is_duplicate']) {
                    if ($duplicatePolicy === 'skip') {
                        $stats['skipped']++;
                        continue;
                    } elseif ($duplicatePolicy === 'update') {
                        $stmtUpdate->execute([
                            ':ord' => $row['order'],
                            ':lvl' => $row['level_year'],
                            ':stat' => $row['term_status'],
                            ':adv' => $row['advisor_id'],
                            ':id' => $row['existing_id']
                        ]);
                        $stats['updated']++;
                        continue;
                    }
                    // ถ้า add (Add Anyway) ก็จะรัน insert ปกติ (ซึ่งอาจทำให้ชื่อซ้ำกันได้)
                }

                // Insert กรณีปกติ และ Add Anyway
                $stmtInsert->execute([
                    ':ord' => $row['order'],
                    ':name' => $row['full_name'],
                    ':lvl' => $row['level_year'],
                    ':stat' => $row['term_status'],
                    ':adv' => $row['advisor_id'],
                    ':tid' => $activeTerm['term_id']
                ]);
                $stats['added']++;
            }
            
            $db->commit();
            unset($_SESSION['import_preview']);
            $importStats = $stats;
            $msg = "นำเข้าสำเร็จ: เพิ่ม {$stats['added']} รายการ, อัปเดต {$stats['updated']} รายการ, ข้าม {$stats['skipped']} รายการ (ตกหล่น {$stats['errors']} รายการ)";
            redirect(BASE_URL . 'admin/students', $msg, 'success');
            
        } catch (Exception $e) {
            $db->rollBack();
            $error = "ข้อผิดพลาดฐานข้อมูล: " . $e->getMessage();
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h3 class="mb-0 text-primary" style="color: var(--primary-purple) !important;">
        <i class="bi bi-upload"></i> นำเข้ารายชื่อนักศึกษา (CSV)
    </h3>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger d-flex align-items-center gap-2 mb-4">
        <i class="bi bi-exclamation-triangle-fill"></i> <?= sanitize($error) ?>
    </div>
<?php endif; ?>

<?php if (!$previewData): ?>
    <!-- ── Upload Form ── -->
    <div class="row">
        <div class="col-md-8 col-lg-6">
            <div class="card-custom">
                <!-- ข้อมูลปัจจุบัน -->
                <div class="alert alert-success bg-success bg-opacity-10 border-0 mb-4">
                    <div class="mb-1"><i class="bi bi-calendar-check text-success"></i> <strong>ช่วงกิจกรรมเป้าหมาย:</strong></div>
                    <div class="text-dark fw-bold ms-4">
                        <?= $activeTerm ? sanitize($activeTerm['term_name']) : '<span class="text-danger">ยังไม่มี Active Term</span>' ?>
                    </div>
                </div>

                <form method="POST" enctype="multipart/form-data" id="uploadForm" <?= !$activeTerm ? 'style="opacity: 0.5; pointer-events: none;"' : '' ?>>
                    <?= csrfField() ?>
                    <div class="mb-4">
                        <label for="csv_file" class="form-label fw-bold">เลือกไฟล์ CSV (Encoding: UTF-8 หรือ TIS-620)</label>
                        <input class="form-control form-control-custom" type="file" id="csv_file" name="csv_file" accept=".csv" required>
                        <div class="form-text mt-2 text-secondary">
                            <strong>รูปแบบคอลัมน์ (เรียงตามลำดับ):</strong><br>
                            1. ลำดับที่<br>
                            2. ชื่อ-นามสกุล<br>
                            3. ระดับชั้น / ห้อง (เช่น ปวช.1/1)<br>
                            4. สถานะภาพ (เช่น ปกติ/พักการเรียน)<br>
                            5. ชื่อครูที่ปรึกษา (ต้องตรงหรือไม่ก็คล้ายกับในระบบ)
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-primary-custom w-100" id="btnUpload" onclick="this.innerHTML='<span class=\'spinner-border spinner-border-sm\'></span> กำลังอ่านไฟล์...'">
                        <i class="bi bi-file-earmark-spreadsheet"></i> ตรวจสอบและดูตัวอย่างก่อนนำเข้า
                    </button>
                    
                    <div class="text-center mt-3">
                        <a href="<?= BASE_URL ?>assets/templates/template_students.csv" class="text-decoration-none small text-secondary">
                            <i class="bi bi-download"></i> ดาวน์โหลดไฟล์ต้นแบบ (Template)
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php else: ?>
    <!-- ── Preview Data & Confirm Form ── -->
    <div class="card-custom">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="fw-bold mb-0">ตัวอย่างข้อมูลก่อนนำเข้า (พบบันทึกทั้งหมด <?= count($previewData) ?> แถว)</h5>
            <a href="import" class="btn btn-sm btn-outline-secondary">ยกเลิก / อัปโหลดใหม่</a>
        </div>
        
        <form method="POST" action="">
            <?= csrfField() ?>
            <input type="hidden" name="confirm_import" value="1">
            
            <div class="row mb-3 bg-light p-3 rounded-3 g-3 align-items-center border">
                <div class="col-md-auto">
                    <strong>นโยบายข้อมูลซ้ำ:</strong>
                </div>
                <div class="col-md">
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="duplicate_policy" id="dup_skip" value="skip" checked>
                        <label class="form-check-label" for="dup_skip">ข้าม (ไม่นำเข้าคนซ้ำ)</label>
                    </div>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="duplicate_policy" id="dup_update" value="update">
                        <label class="form-check-label" for="dup_update">อัปเดตข้อมูล</label>
                    </div>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="duplicate_policy" id="dup_add" value="add">
                        <label class="form-check-label text-danger" for="dup_add">นำเข้าทั้งหมด (ชื่อซ้ำกันได้)</label>
                    </div>
                </div>
                <div class="col-md-auto text-end">
                    <button type="submit" class="btn btn-success fw-bold px-4" id="btnConfirmImport" onclick="this.innerHTML='<span class=\'spinner-border spinner-border-sm\'></span> กำลังนำเข้าบัญชี...'; this.classList.add('disabled');">
                        <i class="bi bi-cloud-arrow-up-fill"></i> ยืนยันการนำเข้า
                    </button>
                </div>
            </div>

            <div class="table-responsive" style="max-height: 500px; overflow-y: auto;">
                <table class="table table-sm table-bordered align-middle table-hover">
                    <thead class="table-light position-sticky top-0 shadow-sm">
                        <tr>
                            <th class="text-center" style="width: 50px;">ลำดับ</th>
                            <th>ชื่อ-นามสกุล</th>
                            <th>ระดับชั้น</th>
                            <th>สถานะ</th>
                            <th>ครูที่ปรึกษา (อิงในไฟล์)</th>
                            <th>จับคู่ระบบ (User ID)</th>
                            <th class="text-center">สถานะ</th>
                        </tr>
                    </thead>
                    <tbody style="font-size: 14px;">
                        <?php 
                        $hasError = false;
                        $hasDup = false;
                        foreach ($previewData as $row): 
                            $bgClass = '';
                            $badge = '';
                            if (!$row['advisor_id']) {
                                $bgClass = 'table-danger';
                                $badge = '<span class="badge bg-danger">ไม่พบครู</span>';
                                $hasError = true;
                            } elseif ($row['is_duplicate']) {
                                $bgClass = 'table-warning';
                                $badge = '<span class="badge bg-warning text-dark">ซ้ำในระบบ</span>';
                                $hasDup = true;
                            } else {
                                $badge = '<span class="badge bg-success">ปกติ</span>';
                            }
                        ?>
                        <tr class="<?= $bgClass ?>">
                            <td class="text-center"><?= $row['order'] ?></td>
                            <td class="fw-bold"><?= sanitize($row['full_name']) ?></td>
                            <td><?= sanitize($row['level_year']) ?></td>
                            <td><?= sanitize($row['term_status']) ?></td>
                            <td class="text-muted"><?= sanitize($row['advisor_raw']) ?></td>
                            <td>
                                <?php if ($row['advisor_id']): ?>
                                    <span class="text-success"><i class="bi bi-check-circle-fill"></i> <?= sanitize($row['advisor_match']) ?></span>
                                <?php else: ?>
                                    <span class="text-danger"><i class="bi bi-x-circle-fill"></i> ไม่พบในฐานข้อมูล</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center"><?= $badge ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($hasError || $hasDup): ?>
                <div class="mt-3 small text-secondary">
                    <?php if ($hasError): ?><i class="bi bi-circle-fill text-danger"></i> <strong>สีแดง:</strong> แถวที่ไม่พบข้อมูลครูที่ปรึกษาในระบบ (ระบบจะข้ามแถวเหล่านี้)<br><?php endif; ?>
                    <?php if ($hasDup): ?><i class="bi bi-circle-fill text-warning"></i> <strong>สีเหลือง:</strong> เด็กคนนี้มีชื่อในระบบแล้วในกิจกรรมนี้ (พิจารณานโยบายข้อมูลซ้ำด้านบน)<?php endif; ?>
                </div>
            <?php endif; ?>
        </form>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
