<?php
/**
 * หน้าแรก (Index Redirector)
 * หากผู้ใช้เข้าถึงผ่าน root folder ให้พุ่งเป้าไปที่ Dashboard เป็นค่าเริ่มต้น
 * (ใน dashboard.php มีระบบ requireLogin() ตรวจสอบ Session อยู่แล้ว)
 */
require_once __DIR__ . '/includes/auth.php';

// นำทางผู้ใช้ไปยังหน้า Dashboard (ซึ่งจะถูก Redirect ไป login.php อัตโนมัติถ้ายังไม่เข้าระบบ)
header("Location: " . BASE_URL . "dashboard");
exit;
