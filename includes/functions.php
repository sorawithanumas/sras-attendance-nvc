<?php
/**
 * Helper Functions — ฟังก์ชันช่วยเหลือทั่วไป
 */

/**
 * Sanitize ข้อมูล input
 */
function sanitize(string $input): string {
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

/**
 * แปลง Encoding จาก TIS-620/Windows-874 เป็น UTF-8
 */
function convertToUtf8(string $content): string {
    $encoding = mb_detect_encoding($content, ['UTF-8', 'TIS-620', 'Windows-874', 'ISO-8859-11'], true);
    if ($encoding && $encoding !== 'UTF-8') {
        $content = iconv($encoding, 'UTF-8//IGNORE', $content);
    }
    // ลบ BOM ถ้ามี
    $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
    return $content;
}

/**
 * Format วันที่เป็นภาษาไทย
 */
function formatThaiDate(string $date, bool $short = false): string {
    $months = [
        1 => 'มกราคม', 2 => 'กุมภาพันธ์', 3 => 'มีนาคม', 4 => 'เมษายน',
        5 => 'พฤษภาคม', 6 => 'มิถุนายน', 7 => 'กรกฎาคม', 8 => 'สิงหาคม',
        9 => 'กันยายน', 10 => 'ตุลาคม', 11 => 'พฤศจิกายน', 12 => 'ธันวาคม',
    ];
    $shortMonths = [
        1 => 'ม.ค.', 2 => 'ก.พ.', 3 => 'มี.ค.', 4 => 'เม.ย.',
        5 => 'พ.ค.', 6 => 'มิ.ย.', 7 => 'ก.ค.', 8 => 'ส.ค.',
        9 => 'ก.ย.', 10 => 'ต.ค.', 11 => 'พ.ย.', 12 => 'ธ.ค.',
    ];

    $ts = strtotime($date);
    $day = date('j', $ts);
    $month = (int)date('n', $ts);
    $yearBase = (int)date('Y', $ts);
    
    // ป้องกันปัญหาการบวกปี พ.ศ. ซ้ำซ้อน 
    // ถ้าผู้ใช้กรอก ค.ศ. (เช่น 2026) -> บวก 543 กลายเป็น 2569
    // ถ้าผู้ใช้เผลอกรอก พ.ศ. มาตรงๆ (เช่น 2569) -> ไม่ต้องบวกเพิ่ม (ไม่งั้นจะเป็น 3112)
    $year = $yearBase >= 2500 ? $yearBase : $yearBase + 543;

    $monthName = $short ? $shortMonths[$month] : $months[$month];
    return "$day $monthName $year";
}

/**
 * คำนวณวันทำการจริง (ตัดวันหยุดออก)
 */
function getWorkingDays(string $startDate, string $endDate, array $excludedDates = []): array {
    $days = [];
    $current = strtotime($startDate);
    $end = strtotime($endDate);

    while ($current <= $end) {
        $dateStr = date('Y-m-d', $current);
        $dayOfWeek = date('N', $current); // 1=จันทร์, 7=อาทิตย์

        // ข้ามเสาร์-อาทิตย์ และวันที่ excluded
        if ($dayOfWeek < 6 && !in_array($dateStr, $excludedDates)) {
            $days[] = $dateStr;
        }
        $current = strtotime('+1 day', $current);
    }

    return $days;
}

/**
 * สร้าง Quick Access Token
 */
function generateQuickToken(): string {
    return bin2hex(random_bytes(16)); // 32 characters
}

/**
 * ส่ง JSON Response (สำหรับ AJAX)
 */
function jsonResponse(array $data, int $statusCode = 200): void {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Redirect พร้อม Flash message
 */
function redirect(string $url, string $message = '', string $type = 'success'): void {
    if ($message) {
        $_SESSION['flash_message'] = $message;
        $_SESSION['flash_type'] = $type;
    }
    header('Location: ' . $url);
    exit;
}

/**
 * ดึง Flash message (แล้วลบทิ้ง)
 */
function getFlashMessage(): ?array {
    if (isset($_SESSION['flash_message'])) {
        $msg = [
            'message' => $_SESSION['flash_message'],
            'type'    => $_SESSION['flash_type'] ?? 'success',
        ];
        unset($_SESSION['flash_message'], $_SESSION['flash_type']);
        return $msg;
    }
    return null;
}
