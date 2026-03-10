</main><!-- /main-content -->

<?php if (isLoggedIn()): 
    $currentPage = basename($_SERVER['PHP_SELF'], '.php');
    if ($currentPage === 'index') $currentPage = 'dashboard'; // fallback for root
?>
<!-- ═══ Mobile Bottom Navigation ═══ -->
<nav class="bottom-nav">
    <a href="<?= BASE_URL ?>dashboard" class="bottom-nav-item <?= in_array($currentPage, ['dashboard', 'index']) ? 'active' : '' ?>">
        <i class="bi <?= in_array($currentPage, ['dashboard', 'index']) ? 'bi-house-fill' : 'bi-house-door' ?>"></i>
        หน้าหลัก
    </a>
    <a href="<?= BASE_URL ?>attendance" class="bottom-nav-item <?= $currentPage === 'attendance' ? 'active' : '' ?>">
        <i class="bi <?= $currentPage === 'attendance' ? 'bi-check-square-fill' : 'bi-check-square' ?>"></i>
        เช็คชื่อ
    </a>
    <a href="<?= BASE_URL ?>report" class="bottom-nav-item <?= $currentPage === 'report' ? 'active' : '' ?>">
        <i class="bi <?= $currentPage === 'report' ? 'bi-bar-chart-fill' : 'bi-bar-chart' ?>"></i>
        รายงาน
    </a>
    <a href="#" class="bottom-nav-item" data-bs-toggle="offcanvas" data-bs-target="#mobileMenu">
        <i class="bi bi-list"></i>
        เมนู
    </a>
</nav>
<?php endif; ?>

<!-- Bootstrap 5 JS Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<!-- Custom JS -->
<script src="<?= BASE_URL ?>assets/js/app.js"></script>

<!-- Auto-hide Toast -->
<script>
    document.querySelectorAll('.toast.show').forEach(function(toast) {
        setTimeout(function() {
            toast.classList.add('animate__fadeOutRight');
            setTimeout(function() { toast.remove(); }, 500);
        }, 3000);
    });

    // วิธีแก้ปัญหาจอดำคลุม Modal ที่ดีที่สุด: ลบคลาสแอนิเมชันทิ้งหลังมันเล่นจบ (เพื่อทำลาย Stacking Context)
    const mainContent = document.querySelector('.main-content');
    if (mainContent) {
        mainContent.addEventListener('animationend', function() {
            this.classList.remove('animate__animated', 'animate__fadeIn', 'animate__faster');
        });
    }
</script>

</body>
</html>
