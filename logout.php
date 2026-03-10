<?php
/**
 * ออกจากระบบ (Logout)
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

logout();
redirect(BASE_URL . 'login', 'ออกจากระบบเรียบร้อยแล้ว');
