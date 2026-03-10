<?php
/**
 * นำเข้าบัญชีครูที่ปรึกษา (Import Users CSV)
 * อ้างอิงจากโครงสร้าง admin/import.php
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/csrf.php';

requireAdmin();
$db = getDB();

$pageTitle = 'นำเข้าบัญชีครูที่ปรึกษา';
$error = '';
$previewData = null;
$importStats = null;

// โหลดรายชื่อ Username และชื่อ-สกุล ที่มีอยู่แล้วเพื่อกันซ้ำ
$existingUsers = [];
$stmtAdv = $db->query("SELECT user_id, username, full_name FROM users WHERE role = 'advisor'");
while ($row = $stmtAdv->fetch()) {
    $existingUsers[strtolower($row['username'])] = $row['full_name'];
}

// ─── 1. อัปโหลด & สร้าง Preview ───
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['csv_file'])) {
    requireCsrfToken();
    $file = $_FILES['csv_file'];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = "เกิดข้อผิดพลาดในการอัปโหลดไฟล์ (Error Code: " . $file['error'] . ")";
    } else {
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if ($ext !== 'csv') {
            $error = "รองรับเฉพาะไฟล์ .csv เท่านั้น";
        } else {
            $content = file_get_contents($file['tmp_name']);
            $content = convertToUtf8($content);
            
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
                
                // โครงสร้างไฟล์: [0]ลำดับที่, [1]ชื่อ-สกุล, [2]Username, [3]Password
                $orderNumber = (int)($data[0] ?? 0);
                $fullName = trim($data[1] ?? '');
                $username = trim($data[2] ?? '');
                $password = trim($data[3] ?? '');

                if (empty($fullName) || empty($username)) continue;

                $isDuplicate = false;
                $duplicateReason = '';

                // เช็คว่า Username ซ้ำในฐานข้อมูลดั้งเดิมหรือไม่
                if (isset($existingUsers[strtolower($username)])) {
                    $isDuplicate = true;
                    $duplicateReason = 'Username นี้มีในระบบแล้ว';
                }

                // หรือตรวจสอบว่ามีคนชื่อเหมือนกันเป๊ะๆ ในระบบหรือไม่
                if (!$isDuplicate) {
                    $stmtCheckName = $db->prepare("SELECT COUNT(*) FROM users WHERE full_name = :n");
                    $stmtCheckName->execute([':n' => $fullName]);
                    if ($stmtCheckName->fetchColumn() > 0) {
                        $isDuplicate = true;
                        $duplicateReason = 'ชื่อ-นามสกุลซ้ำกับคนในระบบ';
                    }
                }

                // หรือตรวจสอบว่า Username ซ้ำกับแถวก่อนหน้าในไฟล์ CSV เองหรือไม่
                if (!$isDuplicate) {
                    foreach ($rows as $prevRow) {
                        if (strtolower($prevRow['username']) === strtolower($username)) {
                            $isDuplicate = true;
                            $duplicateReason = 'Username ซ้ำกันเองในไฟล์ CSV';
                            break;
                        }
                    }
                }

                // ถ้ารหัสผ่านว่าง -> ใช้ 123456
                $suggestedPassword = empty($password) ? '123456' : $password;

                $rows[] = [
                    'order' => $orderNumber,
                    'full_name' => $fullName,
                    'username' => $username,
                    'password_raw' => $suggestedPassword,
                    'is_duplicate' => $isDuplicate,
                    'duplicate_reason' => $duplicateReason
                ];
            }
            fclose($tmpHtmlDecoded);

            if (empty($rows)) {
                $error = "ไม่พบข้อมูลในไฟล์ CSV (หรือรูปแบบไม่ถูกต้อง)";
            } else {
                $previewData = $rows;
                $_SESSION['import_users_preview'] = $previewData;
            }
        }
    }
}

// ─── 2. ยืนยันการนำเข้า (Confirm Import) ───
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_import'])) {
    requireCsrfToken();
    $previewData = $_SESSION['import_users_preview'] ?? null;
    $duplicatePolicy = $_POST['duplicate_policy'] ?? 'skip'; // skip, add
    
    if (!$previewData) {
        $error = "ไม่พบข้อมูลสำหรับนำเข้า กรุณาอัปโหลดไฟล์ใหม่";
    } else {
        $stats = ['added' => 0, 'skipped' => 0, 'errors' => 0];
        
        try {
            $db->beginTransaction();
            
            $stmtInsert = $db->prepare("
                INSERT INTO users (username, password_hash, full_name, role, quick_token, token_expiry_mode)
                VALUES (:usr, :pwd, :nam, 'advisor', :tok, 'term')
            ");

            foreach ($previewData as $row) {
                if ($row['is_duplicate']) {
                    if ($duplicatePolicy === 'skip') {
                        $stats['skipped']++;
                        continue;
                    }
                    // ถ้า add (Add Anyway) ก็จะรัน insert ต่อ (อาจจะทำให้ชื่อซ้ำได้ ถ้าไม่ได้ error constrain ของ MySQL)
                }

                $hash = password_hash($row['password_raw'], PASSWORD_BCRYPT);
                $quickToken = generateQuickToken();

                try {
                    $stmtInsert->execute([
                        ':usr' => $row['username'],
                        ':pwd' => $hash,
                        ':nam' => $row['full_name'],
                        ':tok' => $quickToken
                    ]);
                    $stats['added']++;
                } catch (PDOException $e) {
                    // ดัก error กรณีที่ insert จริงๆ แล้ว duplicate key (unique index username)
                    $stats['skipped']++;
                }
            }
            
            $db->commit();
            unset($_SESSION['import_users_preview']);
            $importStats = $stats;
            $msg = "นำเข้าสำเร็จ: เพิ่ม {$stats['added']} บัญชี, ข้าม/ซ้ำ {$stats['skipped']} รายการ";
            redirect(BASE_URL . 'admin/users', $msg, 'success');
            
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
        <i class="bi bi-people"></i> นำเข้าบัญชีครูที่ปรึกษา (CSV)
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
                <form method="POST" enctype="multipart/form-data" id="uploadForm">
                    <?= csrfField() ?>
                    <div class="mb-4">
                        <label for="csv_file" class="form-label fw-bold">เลือกไฟล์ CSV (Encoding: UTF-8 หรือ TIS-620)</label>
                        <input class="form-control form-control-custom" type="file" id="csv_file" name="csv_file" accept=".csv" required>
                        <div class="form-text mt-2 text-secondary">
                            <strong>รูปแบบคอลัมน์ (เรียงตามลำดับ):</strong><br>
                            1. ลำดับที่<br>
                            2. ชื่อ-นามสกุล<br>
                            3. Username (สำหรับ Login)<br>
                            4. Password (เว้นว่างได้ ระบบจะตั้งเป็น 123456 ให้)
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-primary-custom w-100" id="btnUpload" onclick="this.innerHTML='<span class=\'spinner-border spinner-border-sm\'></span> กำลังอ่านไฟล์...'">
                        <i class="bi bi-file-earmark-spreadsheet"></i> ตรวจสอบและดูตัวอย่างก่อนนำเข้า
                    </button>
                    
                    <div class="text-center mt-3">
                        <a href="<?= BASE_URL ?>assets/templates/template_users.csv" class="text-decoration-none small text-secondary">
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
            <h5 class="fw-bold mb-0">ตัวอย่างข้อมูลก่อนนำเข้า (พบทั้งหมด <?= count($previewData) ?> แถว)</h5>
            <a href="import_users" class="btn btn-sm btn-outline-secondary">ยกเลิก / อัปโหลดใหม่</a>
        </div>
        
        <form method="POST" action="">
            <?= csrfField() ?>
            <input type="hidden" name="confirm_import" value="1">
            
            <div class="row mb-3 bg-light p-3 rounded-3 g-3 align-items-center border">
                <div class="col-md-auto">
                    <strong>นโยบายข้อมูลที่ซ้ำกัน:</strong>
                </div>
                <div class="col-md">
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="duplicate_policy" id="dup_skip" value="skip" checked>
                        <label class="form-check-label" for="dup_skip">ข้ามคนนี้ (Skip)</label>
                    </div>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="duplicate_policy" id="dup_add" value="add">
                        <label class="form-check-label text-danger" for="dup_add">นำเข้าทั้งหมด (บังคับเพิ่ม)</label>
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
                            <th>Username</th>
                            <th>Password ประเมินผล</th>
                            <th class="text-center">ตรวจสอบ</th>
                        </tr>
                    </thead>
                    <tbody style="font-size: 14px;">
                        <?php 
                        $hasDup = false;
                        foreach ($previewData as $row): 
                            $bgClass = '';
                            $badge = '';
                            if ($row['is_duplicate']) {
                                $bgClass = 'table-warning';
                                $badge = '<span class="badge bg-warning text-dark"><i class="bi bi-exclamation-triangle"></i> ' . sanitize($row['duplicate_reason']) . '</span>';
                                $hasDup = true;
                            } else {
                                $badge = '<span class="badge bg-success"><i class="bi bi-check-circle"></i> ปกติ</span>';
                            }
                        ?>
                        <tr class="<?= $bgClass ?>">
                            <td class="text-center"><?= $row['order'] ?></td>
                            <td class="fw-bold"><?= sanitize($row['full_name']) ?></td>
                            <td><?= sanitize($row['username']) ?></td>
                            <td class="text-muted"><?= $row['password_raw'] === '123456' ? '<span class="text-warning">ค่าเริ่มต้น (123456)</span>' : 'ตามไฟล์ CSV' ?></td>
                            <td class="text-center"><?= $badge ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($hasDup): ?>
                <div class="mt-3 small text-secondary">
                    <i class="bi bi-circle-fill text-warning"></i> <strong>สีเหลือง:</strong> บัญชีที่พยายามนำเข้ามีข้อมูลใกล้เคียงคนในระบบ หรือ Username ซ้ำกับระบบเดิม โปรดตรวจสอบนโยบายการนำเข้าด้านบน
                </div>
            <?php endif; ?>
        </form>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
