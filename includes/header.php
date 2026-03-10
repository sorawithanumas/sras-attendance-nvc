<?php
/**
 * Header Template — HTML head + Navbar
 * ใช้ include ในทุกหน้า
 */

if (session_status() === PHP_SESSION_NONE) session_start();

require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/functions.php';

$currentUser = currentUser();
$flash = getFlashMessage();
$pageTitle = $pageTitle ?? 'ระบบเช็คชื่อกิจกรรมซ่อมเสริม (ภาคฤดูร้อน)';
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="ระบบเช็คชื่อกิจกรรมซ่อมเสริม (ภาคฤดูร้อน) แผนกวิชาเทคโนโลยีธุรกิจดิจิทัล วิทยาลัยอาชีวศึกษานครศรีธรรมราช">
    <title><?= sanitize($pageTitle) ?> | DBTech</title>

    <!-- Google Font: Sarabun -->
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <!-- Animate.css -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css" rel="stylesheet">

    <!-- Custom CSS -->
    <link href="<?= BASE_URL ?>assets/css/style.css" rel="stylesheet">
    
    <!-- Global JS Config -->
    <script>
        window.BASE_URL = <?= json_encode(BASE_URL) ?>;
        window.CSRF_TOKEN = <?= json_encode($_SESSION['csrf_token'] ?? '') ?>;
    </script>
</head>
<body>

<!-- ═══ Navbar ═══ -->
<nav class="navbar navbar-expand-lg navbar-dark sticky-top" id="mainNavbar">
    <div class="container-fluid">
        <a class="navbar-brand d-flex align-items-center gap-2" href="<?= BASE_URL ?>dashboard">
            <img src="<?= BASE_URL ?>assets/img/DBT-Logo.png" alt="DBTech" height="36" class="me-1" style="background: #fff; border-radius: 8px; padding: 3px;">
        </a>

        <?php if ($currentUser): ?>
        <button class="navbar-toggler border-0 d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileMenu">
            <span class="navbar-toggler-icon"></span>
        </button>

        <!-- Desktop Menu -->
        <div class="collapse navbar-collapse">
            <ul class="navbar-nav me-auto">
                <li class="nav-item">
                    <a class="nav-link" href="<?= BASE_URL ?>dashboard"><i class="bi bi-house-door"></i> หน้าหลัก</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="<?= BASE_URL ?>attendance"><i class="bi bi-check2-square"></i> เช็คชื่อ</a>
                </li>
                <?php if (isAdmin()): ?>
                <li class="nav-item">
                    <a class="nav-link" href="<?= BASE_URL ?>report"><i class="bi bi-bar-chart"></i> รายงาน</a>
                </li>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown"><i class="bi bi-gear"></i> จัดการ</a>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="<?= BASE_URL ?>admin/settings"><i class="bi bi-sliders"></i> ตั้งค่ากิจกรรม</a></li>
                        <li><a class="dropdown-item" href="<?= BASE_URL ?>admin/users"><i class="bi bi-people"></i> บัญชีครู</a></li>
                        <li><a class="dropdown-item" href="<?= BASE_URL ?>admin/import"><i class="bi bi-upload"></i> นำเข้า CSV</a></li>
                        <li><a class="dropdown-item" href="<?= BASE_URL ?>admin/students"><i class="bi bi-person-lines-fill"></i> รายชื่อนักศึกษา</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="<?= BASE_URL ?>admin/audit_log"><i class="bi bi-clock-history"></i> ประวัติแก้ไข</a></li>
                    </ul>
                </li>
                <?php else: ?>
                <li class="nav-item">
                    <a class="nav-link" href="<?= BASE_URL ?>report"><i class="bi bi-bar-chart"></i> รายงาน</a>
                </li>
                <?php endif; ?>
            </ul>
            <div class="navbar-nav">
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown">
                        <i class="bi bi-person-circle"></i> <?= sanitize($currentUser['full_name']) ?>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <?php if (empty($_SESSION['quick_access'])): ?>
                        <li><a class="dropdown-item" href="<?= BASE_URL ?>change_password"><i class="bi bi-key"></i> เปลี่ยนรหัสผ่าน</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <?php endif; ?>
                        <li><a class="dropdown-item text-danger" href="<?= BASE_URL ?>logout"><i class="bi bi-box-arrow-right"></i> ออกจากระบบ</a></li>
                    </ul>
                </li>
            </div>
        </div>

        <?php endif; ?>
    </div>
</nav>

<?php if ($currentUser): ?>
<!-- Mobile Offcanvas Menu (Moved outside nav for proper stacking context) -->
<div class="offcanvas offcanvas-end d-lg-none" tabindex="-1" id="mobileMenu">
    <div class="offcanvas-header" style="background: var(--primary-purple);">
        <h5 class="offcanvas-title text-white"><i class="bi bi-person-circle"></i> <?= sanitize($currentUser['full_name']) ?></h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body">
        <ul class="nav flex-column gap-1">
            <li><a class="nav-link text-dark" href="<?= BASE_URL ?>dashboard"><i class="bi bi-house-door"></i> หน้าหลัก</a></li>
            <li><a class="nav-link text-dark" href="<?= BASE_URL ?>attendance"><i class="bi bi-check2-square"></i> เช็คชื่อ</a></li>
            <li><a class="nav-link text-dark" href="<?= BASE_URL ?>report"><i class="bi bi-bar-chart"></i> รายงาน</a></li>
            <?php if (isAdmin()): ?>
            <li><hr></li>
            <li class="text-muted small px-3">จัดการระบบ</li>
            <li><a class="nav-link text-dark" href="<?= BASE_URL ?>admin/settings"><i class="bi bi-sliders"></i> ตั้งค่ากิจกรรม</a></li>
            <li><a class="nav-link text-dark" href="<?= BASE_URL ?>admin/users"><i class="bi bi-people"></i> บัญชีครู</a></li>
            <li><a class="nav-link text-dark" href="<?= BASE_URL ?>admin/import"><i class="bi bi-upload"></i> นำเข้า CSV</a></li>
            <li><a class="nav-link text-dark" href="<?= BASE_URL ?>admin/students"><i class="bi bi-person-lines-fill"></i> รายชื่อนักศึกษา</a></li>
            <li><a class="nav-link text-dark" href="<?= BASE_URL ?>admin/audit_log"><i class="bi bi-clock-history"></i> ประวัติแก้ไข</a></li>
            <?php endif; ?>
            <li><hr></li>
            <?php if (empty($_SESSION['quick_access'])): ?>
            <li><a class="nav-link text-dark" href="<?= BASE_URL ?>change_password"><i class="bi bi-key"></i> เปลี่ยนรหัสผ่าน</a></li>
            <?php endif; ?>
            <li><a class="nav-link text-danger" href="<?= BASE_URL ?>logout"><i class="bi bi-box-arrow-right"></i> ออกจากระบบ</a></li>
        </ul>
    </div>
</div>
<?php endif; ?>

<!-- ═══ Offline Indicator ═══ -->
<div id="offlineBar" class="offline-bar d-none">
    <i class="bi bi-wifi-off"></i> ไม่มีสัญญาณอินเทอร์เน็ต — ข้อมูลจะบันทึกเมื่อออนไลน์
</div>

<!-- ═══ Flash Message (Toast) ═══ -->
<?php if ($flash): ?>
<div class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 9999;">
    <div class="toast show animate__animated animate__fadeInRight" role="alert">
        <div class="toast-body d-flex align-items-center gap-2 <?= $flash['type'] === 'error' ? 'toast-error' : 'toast-success' ?>">
            <i class="bi <?= $flash['type'] === 'error' ? 'bi-x-circle-fill' : 'bi-check-circle-fill' ?>"></i>
            <?= sanitize($flash['message']) ?>
            <button type="button" class="btn-close btn-close-sm ms-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- ═══ Main Content ═══ -->
<main class="main-content animate__animated animate__fadeIn animate__faster">
