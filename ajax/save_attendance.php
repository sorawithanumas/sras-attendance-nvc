<?php
/**
 * บันทึกข้อมูลการเช็คชื่อผ่าน AJAX
 * รองรับ Insert On Duplicate Key Update (UPSERT) และ Audit Trail
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/csrf.php';

// เปิดโหมด JSON
header('Content-Type: application/json');

try {
    // 1. ตรวจสอบสิทธิ์และ CSRF
    requireLogin();
    
    // Check request method
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception("Method Not Allowed");
    }

    // ตัวแปร request
    $inputDate = $_POST['activity_date'] ?? '';
    $session = $_POST['session'] ?? '';
    
    // ข้อมูล radio buttons: attendance[student_id] = status (0=ขาด, 1=มา, 2=ป่วย, 3=ลากิจ)
    $attendanceData = $_POST['attendance'] ?? [];

    $user = currentUser();
    $markedBy = $user['user_id']; // ไอดีคนกดบันทึก

    if (empty($inputDate) || !in_array($session, ['morning', 'afternoon'])) {
        throw new Exception("ข้อมูลวันที่หรือช่วงเวลาไม่ถูกต้อง");
    }

    $db = getDB();

    // 2. ตรวจสอบ Active Term ว่าตรงกับวันที่รับมาหรือไม่
    $stmtActive = $db->query("SELECT * FROM activity_terms WHERE is_active = 1 LIMIT 1");
    $activeTerm = $stmtActive->fetch();

    if (!$activeTerm) {
        throw new Exception("ไม่มีกิจกรรมที่เปิดใช้งานขณะนี้");
    }

    if ($inputDate < $activeTerm['start_date'] || $inputDate > $activeTerm['end_date']) {
        throw new Exception("วันที่ระบุอยู่นอกระยะเวลาของกิจกรรม (เปิดระบบรับเฉพาะในช่วงเวลาที่กำหนด)");
    }

    $excludedDates = json_decode($activeTerm['excluded_dates'] ?: '[]', true);
    if (in_array($inputDate, $excludedDates)) {
        throw new Exception("ไม่สามารถบันทึกในวันที่ถูกกำหนดให้เป็นวันหยุด/วันยกเลิกกิจกรรม");
    }

    // 3. เริ่ม Transaction และรวบรวมข้อมูล
    $db->beginTransaction();

    // Data structure: [student_id => status(0,1,2,3)]
    $allUpdates = [];
    foreach ($attendanceData as $stuId => $statusVal) {
        $statusInt = (int)$statusVal;
        if ($statusInt < 0 || $statusInt > 3) $statusInt = 0; // ป้องกันค่าผิดปกติ
        $allUpdates[(int)$stuId] = $statusInt;
    }

    // ป้องกันไม่มีการส่งข้อมูล
    if (empty($allUpdates)) {
        throw new Exception("ไม่มีข้อมูลนักศึกษาให้บันทึก");
    }

    $successCount = 0;
    $auditLogsCount = 0;

    // เตรียม SQL (UPSERT แบบมาราธอน)
    // สำหรับ MySQL ใช้ INSERT ... ON DUPLICATE KEY UPDATE
    // สำหรับ MariaDB บางเวอร์ชันเก่าอาจจะต้องเขียนอีกแบบ สคริปต์นี้ใช้มาตรฐานทั่วไป
    $sqlInsertStr = "
        INSERT INTO attendance_records (student_id, activity_date, session, status, marked_by) 
        VALUES (:sid, :date, :sess, :stat, :by)
        ON DUPLICATE KEY UPDATE 
            status = VALUES(status), 
            marked_by = VALUES(marked_by), 
            marked_at = CURRENT_TIMESTAMP
    ";
    $stmtUpsert = $db->prepare($sqlInsertStr);
    
    // สำหรับ Audit Trail
    $stmtFindOld = $db->prepare("SELECT record_id, status FROM attendance_records WHERE student_id = :sid AND activity_date = :date AND session = :sess");
    $stmtInsertLog = $db->prepare("INSERT INTO attendance_logs (record_id, old_status, new_status, changed_by) VALUES (:rid, :old, :new, :by)");

    foreach ($allUpdates as $studentId => $newStatus) {
        // 1. หาข้อมูลเก่าก่อนอัปเดต (ถ้ามี) สำหรับ Audit Trail
        $stmtFindOld->execute([
            ':sid' => $studentId,
            ':date' => $inputDate,
            ':sess' => $session
        ]);
        $oldRecord = $stmtFindOld->fetch();
        
        $oldStatus = $oldRecord ? (int)$oldRecord['status'] : null;
        $recordId = $oldRecord ? $oldRecord['record_id'] : null;

        // 2. ทำการ UPSERT เช็คชื่อ
        // ต้องมั่นใจว่า record นี้ไม่เปลี่ยนไปจากเดิมก่อนจะเสียเวลา Update แต่ Upsert อาจจะไวพอกัน
        // ถ้าค่าเดิมเหมือนค่าใหม่ ข้ามไปโลด ประหยัด DB
        if ($oldStatus !== null && $oldStatus === $newStatus) {
            continue; // ไม่เปลี่ยนแปลงอะไร
        }

        $stmtUpsert->execute([
            ':sid' => $studentId, 
            ':date' => $inputDate, 
            ':sess' => $session, 
            ':stat' => $newStatus, 
            ':by' => $markedBy
        ]);
        $successCount++;
        
        // 3. ถ้าของเดิมมีอยู่แล้ว และสเตตัสเปลี่ยน ต้องบันทึก Audit Log (SRS แจ้งให้เก็บประวัติการ *แก้ไข*)
        // ถ้า insert ใหม่ครั้งแรก ไม่ต้องเก็บ Audit ก็ได้ เพราะรู้ marked_by อยู่ใน record ทันที
        if ($oldRecord && $oldStatus !== $newStatus) {
            $stmtInsertLog->execute([
                ':rid' => $recordId,
                ':old' => $oldStatus,
                ':new' => $newStatus,
                ':by'  => $markedBy
            ]);
            $auditLogsCount++;
        }
    }

    $db->commit();

    jsonResponse([
        'success' => true,
        'message' => "บันทึกข้อมูลสำเร็จ! (อัปเดต $successCount รายการ" . ($auditLogsCount > 0 ? " / แก้ไข $auditLogsCount รายการ" : "") . ")",
        'data' => [
            'updates' => $successCount,
            'audits' => $auditLogsCount
        ]
    ]);

} catch (Exception $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    jsonResponse([
        'success' => false,
        'message' => $e->getMessage()
    ], 400);
}
