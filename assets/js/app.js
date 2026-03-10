/**
 * app.js — Main JavaScript for Summer Attendance System
 * AJAX Check-in, CSRF, Notifications, Animations
 */

document.addEventListener('DOMContentLoaded', function() {
    
    // ─── 1. Offline Indicator ───
    const offlineBar = document.getElementById('offlineBar');
    
    function updateOnlineStatus() {
        if (navigator.onLine) {
            offlineBar.classList.add('d-none');
            offlineBar.classList.remove('animate__animated', 'animate__slideInDown');
        } else {
            offlineBar.classList.remove('d-none');
            offlineBar.classList.add('animate__animated', 'animate__slideInDown');
        }
    }
    
    window.addEventListener('online', updateOnlineStatus);
    window.addEventListener('offline', updateOnlineStatus);
    updateOnlineStatus(); // Check on load

    // ─── 2. Toast Notification Function ───
    window.showToast = function(message, type = 'success') {
        const toastContainer = document.querySelector('.toast-container');
        if (!toastContainer) return; // Not present on page

        const iconClass = type === 'success' ? 'bi-check-circle-fill' : 'bi-x-circle-fill';
        const colorClass = type === 'success' ? 'toast-success' : 'toast-error';

        const toastHtml = `
            <div class="toast show animate__animated animate__fadeInRight" role="alert">
                <div class="toast-body d-flex align-items-center gap-2 ${colorClass}">
                    <i class="bi ${iconClass}"></i>
                    ${message}
                    <button type="button" class="btn-close btn-close-sm ms-auto" data-bs-dismiss="toast"></button>
                </div>
            </div>
        `;

        toastContainer.insertAdjacentHTML('beforeend', toastHtml);
        const newToast = toastContainer.lastElementChild;

        // Auto-hide after 3s
        setTimeout(() => {
            newToast.classList.replace('animate__fadeInRight', 'animate__fadeOutRight');
            setTimeout(() => newToast.remove(), 500);
        }, 3000);
    };

    // ─── 3. Copy Quick Access Link ───
    const copyButtons = document.querySelectorAll('.btn-copy-token');
    copyButtons.forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            const link = this.dataset.link;
            
            const handleSuccess = () => {
                const originalHtml = this.innerHTML;
                this.innerHTML = '<i class="bi bi-check-lg"></i> คัดลอกแล้ว';
                this.classList.replace('btn-outline-primary', 'btn-success');
                
                setTimeout(() => {
                    this.innerHTML = originalHtml;
                    this.classList.replace('btn-success', 'btn-outline-primary');
                }, 2000);
            };

            // Clipboard API (Requires HTTPS or localhost)
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(link).then(handleSuccess).catch(err => {
                    console.error('Failed to copy text: ', err);
                    if (typeof showToast === 'function') showToast('คัดลอกลิงก์ไม่สำเร็จ', 'error');
                });
            } else {
                // Fallback for HTTP environments
                let textArea = document.createElement("textarea");
                textArea.value = link;
                textArea.style.position = "fixed";
                textArea.style.top = "0";
                textArea.style.left = "0";
                textArea.style.opacity = "0";
                document.body.appendChild(textArea);
                textArea.focus();
                textArea.select();
                try {
                    let successful = document.execCommand('copy');
                    if (successful) handleSuccess();
                    else if (typeof showToast === 'function') showToast('คัดลอกลิงก์ไม่สำเร็จ', 'error');
                } catch (err) {
                    console.error('Fallback copy failed', err);
                    if (typeof showToast === 'function') showToast('เบราว์เซอร์ไม่รองรับกระบวนการนี้', 'error');
                }
                document.body.removeChild(textArea);
            }
        });
    });

    // ─── 4. AJAX Save Attendance (Page Specific) ───
    // ส่วนนี้จะถูกผูกในหน้า attendance.php แยกต่างหาก เพราะต้องพึ่งพาข้อมูล record_id/student_id
    // แต่กำหนด fetch helper ไว้ตรงนี้
});

/**
 * Global AJAX Fetch Helper (with CSRF)
 */
window.apiFetch = async function(url, options = {}) {
    if (!navigator.onLine) {
        showToast('ไม่มีสัญญาณอินเทอร์เน็ต', 'error');
        return { success: false, error: 'Offline' };
    }

    try {
        const headers = options.headers || {};
        headers['X-CSRF-TOKEN'] = window.CSRF_TOKEN || '';

        // Only set Content-Type to JSON if the body is not FormData
        if (options.body && !(options.body instanceof FormData) && typeof options.body !== 'string') {
            headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(options.body);
        }

        const fetchOptions = {
            ...options,
            headers: headers
        };

        const response = await fetch(window.BASE_URL + url, fetchOptions);

        if (!response.ok) {
            if (response.status === 403) throw new Error('CSRF Token หมดอายุ กรุณารีเฟรชหน้า');
            if (response.status === 429) throw new Error('เรียกใช้งานบ่อยเกินไป กรุณารอสักครู่');
            throw new Error('เกิดข้อผิดพลาดจากเซิร์ฟเวอร์');
        }

        return await response.json();
    } catch (error) {
        console.error('AJAX Error:', error);
        showToast(error.message || 'เกิดข้อผิดพลาดในการเชื่อมต่อ', 'error');
        return { success: false, error: error.message };
    }
};
