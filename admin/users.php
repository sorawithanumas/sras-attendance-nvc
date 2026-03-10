<?php
/**
 * จัดการบัญชีครูที่ปรึกษา (Users Management)
 * จัดการ users (role = advisor) และ Quick Access Tokens
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/csrf.php';

requireAdmin();
$db = getDB();

// ─── POST Actions ───
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    requireCsrfToken();
    $action = $_POST['action'];

    try {
        if ($action === 'save_user') {
            $userId = $_POST['user_id'] ?? '';
            $username = trim($_POST['username'] ?? '');
            $fullName = trim($_POST['full_name'] ?? '');
            $password = $_POST['password'] ?? '';
            
            if (empty($username) || empty($fullName)) {
                throw new Exception("กรุณากรอกชื่อผู้ใช้และชื่อ-นามสกุล");
            }

            if (empty($userId)) {
                // สร้างบัญชีใหม่
                if (empty($password)) throw new Exception("กรุณากำหนดรหัสผ่านเริ่มต้น");
                
                // ตรวจสอบ Username ซ้ำ
                $stmtCheck = $db->prepare("SELECT COUNT(*) FROM users WHERE username = :usr");
                $stmtCheck->execute([':usr' => $username]);
                if ($stmtCheck->fetchColumn() > 0) throw new Exception("ชื่อผู้ใช้นี้มีในระบบแล้ว");

                // Generate Quick Token เลยตอนสร้างแรก
                $token = generateQuickToken();
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $canCheckAll = isset($_POST['can_check_all']) ? 1 : 0;
                
                $stmt = $db->prepare("
                    INSERT INTO users (username, password_hash, full_name, role, quick_token, token_expiry_mode, can_check_all)
                    VALUES (:usr, :pass, :name, 'advisor', :token, 'term', :cca)
                ");
                $stmt->execute([
                    ':usr' => $username, ':pass' => $hash, 
                    ':name' => $fullName, ':token' => $token, ':cca' => $canCheckAll
                ]);
                $msg = "สร้างบัญชีครู $fullName เรียบร้อยแล้ว";

            } else {
                // แก้ไขข้อมูล (ไม่รวมรหัสผ่าน ถ้ารหัสผ่านว่าง)
                // ห้ามแก้ Username ป้องกันปัญหา (หรือแก้ได้แต่ต้องเช็คซ้ำ)
                $canCheckAll = isset($_POST['can_check_all']) ? 1 : 0;
                if (!empty($password)) {
                    $hash = password_hash($password, PASSWORD_BCRYPT);
                    $stmt = $db->prepare("UPDATE users SET full_name = :name, password_hash = :pass, can_check_all = :cca WHERE user_id = :id AND role = 'advisor'");
                    $stmt->execute([':name' => $fullName, ':pass' => $hash, ':cca' => $canCheckAll, ':id' => $userId]);
                    $msg = "อัปเดตข้อมูลและรีเซ็ตรหัสผ่านใหม่เรียบร้อยแล้ว";
                } else {
                    $stmt = $db->prepare("UPDATE users SET full_name = :name, can_check_all = :cca WHERE user_id = :id AND role = 'advisor'");
                    $stmt->execute([':name' => $fullName, ':cca' => $canCheckAll, ':id' => $userId]);
                    $msg = "อัปเดตข้อมูลสำเร็จ";
                }
            }
            redirect(BASE_URL . 'admin/users', $msg);

        } elseif ($action === 'regen_token') {
            $userId = $_POST['user_id'] ?? '';
            $mode = $_POST['token_expiry_mode'] ?? 'term';
            $expireDate = null;
            
            if ($mode === 'custom') {
                $expireDate = $_POST['token_expires_at'] ?? '';
                if (empty($expireDate)) throw new Exception("กรุณาระบุวันที่หมดอายุด้วยตัวเอง");
                $expireDate .= ' 23:59:59'; // สิ้นสุดของวันนั้น
            }

            $newToken = generateQuickToken();
            $stmt = $db->prepare("
                UPDATE users 
                SET quick_token = :token, token_expiry_mode = :mode, token_expires_at = :exp
                WHERE user_id = :id AND role = 'advisor'
            ");
            $stmt->execute([
                ':token' => $newToken, ':mode' => $mode, 
                ':exp' => $expireDate, ':id' => $userId
            ]);
            redirect(BASE_URL . 'admin/users', "สร้าง Token ใหม่สำเร็จ", "success");

        } elseif ($action === 'delete') {
            $userId = $_POST['user_id'] ?? '';
            // ตรวจสอบว่ามีข้อมูลอื่นผูกไว้หรือไม่ก่อนลบ (เช่นนักศึกษา หรือ attendance)
            // ตามหลักควรย้ายนักศึกษาไปให้ที่ปรึกษาอื่นก่อน หรือซ่อนบัญชีนี้แทน (Soft Delete)
            // แต่เพื่อความตรงไปตรงมา ถ้าไม่มี FK error จะลบได้เลย
            $stmt = $db->prepare("DELETE FROM users WHERE user_id = :id AND role = 'advisor'");
            $stmt->execute([':id' => $userId]);
            redirect(BASE_URL . 'admin/users', "ลบบัญชีครูเรียบร้อยแล้ว", "success");
        }
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) { // Foreign Key Constraint
            redirect(BASE_URL . 'admin/users', "ไม่สามารถลบบัญชีได้ เนื่องจากมีรายชื่อนักศึกษาหรือประวัติเช็คชื่อผูกอยู่", "error");
        }
        redirect(BASE_URL . 'admin/users', "ข้อผิดพลาดระบบ: " . $e->getMessage(), "error");
    } catch (Exception $e) {
        redirect(BASE_URL . 'admin/users', "เกิดข้อผิดพลาด: " . $e->getMessage(), "error");
    }
}

// ─── ดึงข้อมูลครูทั้งหมด ───
// ดึงพร้อมตรวจสอบสถานะ Active Term เพื่อประเมินว่า Token ที่แบบ 'term' นั้นหมดอายุหรือยัง
$activeTermCount = $db->query("SELECT COUNT(*) FROM activity_terms WHERE is_active = 1")->fetchColumn();

$stmtUsers = $db->query("
    SELECT u.*, 
           (SELECT COUNT(*) FROM students WHERE advisor_id = u.user_id AND is_deleted = 0) as student_count
    FROM users u 
    WHERE u.role = 'advisor'
    ORDER BY u.full_name ASC
");
$advisors = $stmtUsers->fetchAll();

// helper ประเมิน token status
function getTokenStatus($user, $hasActiveTerm) {
    if (empty($user['quick_token'])) return ['text' => 'ไม่มี Token', 'cls' => 'badge bg-secondary'];
    
    switch ($user['token_expiry_mode']) {
        case 'never':
            return ['text' => 'ถาวร (ไม่หมดอายุ)', 'cls' => 'badge bg-warning text-dark'];
        case 'custom':
            if ($user['token_expires_at'] && strtotime($user['token_expires_at']) < time()) {
                return ['text' => 'หมดอายุแล้ว', 'cls' => 'badge bg-danger'];
            }
            return ['text' => 'กำหนดเอง ('.formatThaiDate(substr($user['token_expires_at'], 0, 10), true).')', 'cls' => 'badge bg-success'];
        case 'term':
        default:
            if ($hasActiveTerm) return ['text' => 'ผูกกับกิจกรรม (Active)', 'cls' => 'badge bg-success'];
            else return ['text' => 'ไม่มีกิจกรรม (Inactive)', 'cls' => 'badge bg-danger'];
    }
}

$pageTitle = 'จัดการบัญชีครูที่ปรึกษา';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h3 class="mb-0 text-primary" style="color: var(--primary-purple) !important;"><i class="bi bi-people"></i> บัญชีครูที่ปรึกษา</h3>
    <div>
        <a href="<?= BASE_URL ?>admin/import_users" class="btn btn-outline-primary me-2">
            <i class="bi bi-upload"></i> นำเข้าบัญชีครู (CSV)
        </a>
        <button type="button" class="btn btn-primary-custom" data-bs-toggle="modal" data-bs-target="#userModal" onclick="resetUserForm()">
            <i class="bi bi-person-plus"></i> เพิ่มบัญชีครู
        </button>
    </div>
</div>

<div class="card-custom mb-4">
    <div class="alert alert-info border-0 rounded-3 small">
        <i class="bi bi-info-circle-fill text-info me-1"></i> 
        <strong>เกี่ยวกับ Quick Access Token:</strong> ครูแต่ละคนจะมีลิงก์พิเศษส่วนตัว (Token) สำหรับเปิดหน้าระบบเช็คชื่อผ่านมือถือได้ทันที โดยไม่ต้องกรอก Username / Password สามารถคัดลอกลิงก์ส่งให้ครูผ่าน Line หรือสร้าง QR Code ได้
    </div>

    <!-- ตารางรายชื่อ  -->
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 table-zebra">
            <thead class="table-light">
                <tr>
                    <th>ชื่อ-นามสกุล</th>
                    <th>Username</th>
                    <th class="text-center">เด็ก(คน)</th>
                    <th>สถานะลิงก์เช็คชื่อ (Quick Access)</th>
                    <th class="text-end">จัดการ</th>
                </tr>
            </thead>
            <tbody>
                <?php if(empty($advisors)): ?>
                    <tr><td colspan="5" class="text-center py-4 text-muted">ยงไม่มีบัญชีรายชื่อครูในระบบ</td></tr>
                <?php endif; ?>
                <?php foreach ($advisors as $user): 
                    $tstat = getTokenStatus($user, $activeTermCount > 0);
                    // สร้าง Quick Link แบบเต็ม (host จะเปลี่ยนเองตาม $_SERVER ขอใช้ดึงจาก URL ปัจจุบันง่ายๆ)
                    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http";
                    $host = $_SERVER['HTTP_HOST'];
                    $quickUrl = $protocol . "://" . $host . BASE_URL . "quick?t=" . $user['quick_token'];
                ?>
                <tr>
                    <td class="fw-bold"><?= sanitize($user['full_name']) ?></td>
                    <td><?= sanitize($user['username']) ?></td>
                    <td class="text-center text-secondary fw-bold" style="font-size: 14px;"><?= $user['student_count'] ?></td>
                    <td>
                        <div class="<?= $tstat['cls'] ?> mb-1" style="font-size: 13px;"><?= $tstat['text'] ?></div>
                        <?php if ($user['quick_token']): ?>
                            <div class="d-flex gap-2 align-items-center mt-1">
                                <span class="text-muted" style="font-size: 11px;">(Token ลงท้าย: ...<?= substr($user['quick_token'], -6) ?>)</span>
                                <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 btn-copy-token" data-link="<?= $quickUrl ?>" title="คัดลอกลิงก์ส่งให้ครู" style="font-size: 12px; height: 26px;">
                                    <i class="bi bi-link-45deg"></i> ก๊อปปี้ลิงก์
                                </button>
                            </div>
                        <?php else: ?>
                            <small class="text-danger">ยังไม่ถูกสร้าง</small>
                        <?php endif; ?>
                    </td>
                    <td class="text-end">
                        <button type="button" class="btn btn-sm btn-outline-dark" 
                                onclick='openTokenModal(<?= json_encode($user, JSON_UNESCAPED_UNICODE) ?>)'
                                data-bs-toggle="modal" data-bs-target="#tokenModal" title="ตั้งค่า Token">
                            <i class="bi bi-qr-code"></i> Auth
                        </button>
                        
                        <button type="button" class="btn btn-sm btn-outline-primary ms-1" 
                                onclick='editUser(<?= json_encode($user, JSON_UNESCAPED_UNICODE) ?>)'
                                data-bs-toggle="modal" data-bs-target="#userModal" title="แก้ไข">
                            <i class="bi bi-pencil-square"></i>
                        </button>

                        <form method="POST" class="d-inline ms-1" onsubmit="return confirm('🚨 ยืนยันการลบบัญชีครูคนนี้หรือไม่?\n(จะไม่สามารถลบได้หากมีประวัติเช็คชื่อผูกอยู่)')">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="user_id" value="<?= $user['user_id'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger" title="ลบ"><i class="bi bi-trash"></i></button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal ── Add/Edit User -->
<div class="modal fade" id="userModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" action="" class="modal-content">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="save_user">
            <input type="hidden" name="user_id" id="modal_user_id" value="">
            
            <div class="modal-header border-bottom-0 pb-0">
                <h5 class="modal-title fw-bold text-primary" id="modalUserTitle" style="color: var(--primary-purple) !important;">
                    <i class="bi bi-person-plus"></i> เพิ่มบัญชีครู
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-bold">ชื่อ-นามสกุลครูที่ปรึกษา <span class="text-danger">*</span></label>
                    <input type="text" class="form-control form-control-custom" name="full_name" id="modal_full_name" required>
                </div>
                
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Username <span class="text-danger">*</span></label>
                        <input type="text" class="form-control form-control-custom" name="username" id="modal_username" required>
                        <small class="text-muted d-block mt-1" id="usernameHelp">ใช้สำหรับ Login ระบบเต็ม</small>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Password (<span id="passReq">บังคับ</span>)</label>
                        <input type="text" class="form-control form-control-custom" name="password" id="modal_password">
                        <small class="text-warning d-none" id="passEmptyWarn" style="font-size: 11px;">ปลอยว่างหากไม่ต้องการเปลี่ยนรหัส</small>
                    </div>
                </div>
                
                <div class="form-check form-switch mt-3 ms-1">
                    <input class="form-check-input" type="checkbox" role="switch" id="modal_can_check_all" name="can_check_all" style="transform: scale(1.3); margin-right: 10px;">
                    <label class="form-check-label fw-bold" for="modal_can_check_all">
                        <i class="bi bi-people-fill text-primary"></i> ครูเวร (เช็คชื่อได้ทุกกลุ่ม)
                    </label>
                    <div class="text-muted small mt-1" style="margin-left: 36px;">เปิดให้ครูคนนี้เห็นเด็กทุกคนในหน้าเช็คชื่อ สำหรับครูที่ยืนหน้าเสาธงแทนเพื่อน</div>
                </div>
            </div>
            
            <div class="modal-footer border-top-0 pt-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">ยกเลิก</button>
                <button type="submit" class="btn btn-primary-custom" onclick="this.innerHTML='<span class=\'spinner-border spinner-border-sm\'></span>'; this.form.submit();">บันทึกข้อมูล</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal ── Token Management -->
<div class="modal fade" id="tokenModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" action="" class="modal-content border-warning border-2">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="regen_token">
            <input type="hidden" name="user_id" id="token_user_id" value="">
            
            <div class="modal-header bg-warning bg-opacity-10 rounded-top pb-0">
                <h5 class="modal-title fw-bold text-dark mb-3">
                    <i class="bi bi-qr-code text-warning"></i> จัดการ Quick Access Link
                </h5>
                <button type="button" class="btn-close mb-3 align-self-start" data-bs-dismiss="modal"></button>
            </div>
            
            <div class="modal-body">
                <p class="small text-secondary mb-3">
                    กำลังแก้ไขสิทธิ์ของ: <strong class="text-dark fs-6" id="token_full_name"></strong>
                </p>
                
                <div class="alert alert-danger bg-danger bg-opacity-10 border-0 flex-row d-flex py-2 px-3 align-items-center mb-3">
                    <i class="bi bi-exclamation-triangle fs-3 text-danger me-3"></i>
                    <div class="small text-danger">การสร้าง Token ใหม่ (Regenerate) จะทำให้ <strong>ลิงก์หรือ QR Code เดิมใช้งานไม่ได้ทันที</strong></div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-secondary">โหมดการหมดอายุของลิงก์ <span class="text-danger">*</span></label>
                    <div class="d-flex flex-column gap-2 mt-1">
                        <label class="p-2 border rounded cursor-pointer d-flex align-items-center bg-light">
                            <input type="radio" name="token_expiry_mode" value="term" id="rdTerm" class="form-check-input mt-0 me-2" checked>
                            <div>
                                <div class="fw-bold">ผูกกับช่วงกิจกรรม (แนะนำ)</div>
                                <div class="text-muted" style="font-size: 12px;">ใช้งานได้เมื่อมีกิจกรรมเปิดอยู่เท่านั้น หมดอายุทันทีที่จบกิจกรรม</div>
                            </div>
                        </label>
                        
                        <label class="p-2 border rounded cursor-pointer d-flex align-items-center">
                            <input type="radio" name="token_expiry_mode" value="custom" id="rdCustom" class="form-check-input mt-0 me-2">
                            <div>
                                <div class="fw-bold">กำหนดวันหมดอายุเอง</div>
                                <div class="text-muted" style="font-size: 12px;">จะใช้งานไม่ได้หลังวันที่กำหนดเวลา 23:59 น.</div>
                            </div>
                        </label>

                        <div class="collapse" id="customDateWrap">
                            <div class="ps-4 mb-2">
                                <input type="date" name="token_expires_at" id="token_expires_at" class="form-control form-control-sm border-warning">
                            </div>
                        </div>

                        <label class="p-2 border rounded cursor-pointer d-flex align-items-center">
                            <input type="radio" name="token_expiry_mode" value="never" id="rdNever" class="form-check-input mt-0 me-2">
                            <div>
                                <div class="fw-bold text-danger">ถาวร (ไม่มีวันหมดอายุ)</div>
                                <div class="text-muted" style="font-size: 12px;">ไม่จำกัดระยะเวลา (มีความเสี่ยงด้านความปลอดภัยสูง)</div>
                            </div>
                        </label>
                    </div>
                </div>
            </div>
            
            <div class="modal-footer border-top-0 pt-0 bg-light rounded-bottom">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                <button type="submit" class="btn btn-warning text-dark fw-bold" onclick="return confirm('⚠️ ยืนยันการสร้างลิงก์ใหม่? ลิงก์เก่าของครูท่านนี้จะเข้าไม่ได้อีกเลย')">
                    <i class="bi bi-arrow-clockwise"></i> สร้าง Token ใหม่
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function resetUserForm() {
    document.getElementById('modalUserTitle').innerHTML = '<i class="bi bi-person-plus"></i> เพิ่มบัญชีครู';
    document.getElementById('modal_user_id').value = '';
    document.getElementById('modal_username').value = '';
    document.getElementById('modal_username').readOnly = false;
    document.getElementById('modal_full_name').value = '';
    
    document.getElementById('modal_password').value = '';
    document.getElementById('modal_password').required = true;
    document.getElementById('passReq').innerText = 'บังคับใส่สำหรับผู้ใช้ใหม่';
    document.getElementById('passEmptyWarn').classList.add('d-none');
}

function editUser(user) {
    document.getElementById('modalUserTitle').innerHTML = '<i class="bi bi-pencil-square"></i> แก้ไขข้อมูลครู';
    document.getElementById('modal_user_id').value = user.user_id;
    document.getElementById('modal_username').value = user.username;
    document.getElementById('modal_username').readOnly = true; // ล็อค username แก้ไม่ได้
    document.getElementById('modal_full_name').value = user.full_name;
    document.getElementById('modal_can_check_all').checked = parseInt(user.can_check_all) === 1;
    
    document.getElementById('modal_password').value = '';
    document.getElementById('modal_password').required = false;
    document.getElementById('passReq').innerText = 'ตั้งรหัสใหม่';
    document.getElementById('passEmptyWarn').classList.remove('d-none');
}

// Token Modal Toggle visibility of date input
document.querySelectorAll('input[name="token_expiry_mode"]').forEach(r => {
    r.addEventListener('change', function() {
        if(this.value === 'custom') {
            document.getElementById('customDateWrap').classList.add('show');
            document.getElementById('token_expires_at').required = true;
        } else {
            document.getElementById('customDateWrap').classList.remove('show');
            document.getElementById('token_expires_at').required = false;
        }
    });
});

function openTokenModal(user) {
    document.getElementById('token_user_id').value = user.user_id;
    document.getElementById('token_full_name').innerText = user.full_name;
    
    // Set default mode from current user
    let mode = user.token_expiry_mode || 'term';
    document.querySelector(`input[name="token_expiry_mode"][value="${mode}"]`).checked = true;
    
    if(mode === 'custom') {
        document.getElementById('customDateWrap').classList.add('show');
        if(user.token_expires_at) {
            document.getElementById('token_expires_at').value = user.token_expires_at.split(' ')[0];
        }
    } else {
        document.getElementById('customDateWrap').classList.remove('show');
    }
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
