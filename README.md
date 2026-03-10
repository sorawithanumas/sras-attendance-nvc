# ระบบเช็คชื่อกิจกรรมซ่อมเสริม (Summer Remedial Activity System — SRAS)

> 📌 **Description:** ระบบ Web Application สำหรับเช็คชื่อนักเรียน/นักศึกษาเข้าร่วมกิจกรรมซ่อมเสริมช่วงซัมเมอร์ (เข้าแถว/จิตอาสา) ผ่านสมาร์ทโฟน พร้อมระบบคัดแยกรายชื่อตามครูที่ปรึกษาอัตโนมัติ

[![PHP Version](https://img.shields.io/badge/PHP-7.4.33-7A86B8.svg)](https://php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-Supported-4479A1.svg)](https://mysql.com/)
[![Bootstrap](https://img.shields.io/badge/Bootstrap-5.3-7952B3.svg)](https://getbootstrap.com/)

**ระบบเช็คชื่อกิจกรรมซ่อมเสริม (SRAS)** เป็น Web Application ที่พัฒนาขึ้นสำหรับแผนกวิชาเทคโนโลยีธุรกิจดิจิทัล วิทยาลัยอาชีวศึกษานครศรีธรรมราช เพื่ออำนวยความสะดวกแก่ครูที่ปรึกษาในการเช็คชื่อเข้าแถวเคารพธงชาติและกิจกรรมจิตอาสาในช่วงภาคฤดูร้อนผ่านสมาร์ทโฟน 

ระบบถูกออกแบบมาให้คัดกรองรายชื่อนักศึกษาตามครูที่ปรึกษาโดยอัตโนมัติ ช่วยลดความยุ่งยากในการค้นหารายชื่อจากเอกสารแบบรวม และสามารถประมวลผล สรุปการเข้าร่วมกิจกรรม พร้อมทั้งส่งออกรายงานให้อยู่ในรูปแบบเดียวกับฟอร์มของฝ่ายวิชาการได้อย่างรวดเร็ว

## ✨ ฟีเจอร์หลัก (Key Features)

- **📱 Mobile-First Design:** ออกแบบหน้าจอให้เหมาะสมกับการเช็คชื่อผ่านมือถือหน้าแถว ボタンใหญ่แตะง่าย (Touch-friendly)
- **⚡ Quick Access Link:** ระบบสร้าง Token ให้ครูที่ปรึกษาสามารถเข้าถึงหน้าเช็คชื่อของตนเองได้ทันทีโดยไม่ต้อง Login
- **📂 Auto-Assign Advisor:** ระบบจับคู่รายชื่อนักศึกษาจากไฟล์ Excel (CSV) เข้ากับครูที่ปรึกษาแต่ละท่านให้อัตโนมัติในตอน Import
- **📊 Real-time Dashboard:** ผู้ดูแลระบบสามารถดูสถิติการมาเข้าร่วมกิจกรรมภาพรวมของทั้งแผนกได้ทันที
- **⏱️ Auto-Save:** บันทึกข้อมูลการเช็คชื่อทันทีที่กดติ๊ก ด้วยเทคโนโลยี AJAX พร้อมแสดง Toast Notification
- **🖨️ Easy Export:** ส่งออกรายงานเข้าเกณฑ์/ไม่เข้าเกณฑ์ เป็นไฟล์ Excel หรือพิมพ์เป็น PDF ตรงตามฟอร์มเป๊ะ

## 💻 เทคโนโลยีที่ใช้ (Tech Stack)

- **Backend:** Native PHP 7.4.33 (ไม่ใช้ Framework เพื่อให้ประมวลผลเร็วที่สุดในการรองรับ Concurrent Requests)
- **Database:** MySQL / MariaDB (รองรับ `utf8mb4` สำหรับภาษาไทยเต็มรูปแบบ)
- **Frontend:** Bootstrap 5, Custom CSS (Glassmorphism), Vanilla JS (Fetch API)
- **Font:** Google Fonts (Sarabun)

## 🚀 วิธีการติดตั้ง (Installation)

เนื่องจากระบบนี้พัฒนาสำหรับ Shared Hosting แบบมาตรฐานที่มี PHP และ MySQL (เช่น xAMPP หรือ DirectAdmin):

1. **Clone Repository (หรือ Download ZIP)**
   ```bash
   git clone https://github.com/your-username/sras-attendance-nvc.git
   ```
2. **นำเข้าฐานข้อมูล (Import Database)**
   - สร้าง Database ใหม่ใน `phpMyAdmin` โดยกำหนด Collation เป็น `utf8mb4_unicode_ci` หรือ `utf8mb4_thai_ci`
   - Import ไฟล์ `sql/install.sql` ไปยัง Database ที่เพิ่งสร้าง 
   - *หมายเหตุ: การรันไฟล์นี้จะสร้างผู้ใช้งานแอดมินเริ่มต้นให้โดยอัตโนมัติ*

3. **ตั้งค่าการเชื่อมต่อ (Configuration)**
   - สร้าง (หรือเปลี่ยนชื่อ) ไฟล์ `config/database.example.php` ให้กลายเป็น `config/database.php`
   - เปิดไฟล์และแก้ไข User/Password/Database Name ให้ตรงกับฐานข้อมูลของคุณ
   ```php
   define('DB_HOST', 'localhost');
   define('DB_NAME', 'your_database_name');  // ชื่อฐานข้อมูล
   define('DB_USER', 'your_database_user');  // ชื่อผู้ใช้ฐานข้อมูล
   define('DB_PASS', 'your_password');       // รหัสผ่าน
   ```

4. **เข้าใช้งานครั้งแรก**
   - เปิดบราวเซอร์ไปที่ URL ของระบบ (เช่น `http://localhost/sras-attendance/login.php`)
   - **Username เริ่มต้น:** `admin`
   - **Password เริ่มต้น:** `admin1234`
   - *(แนะนำให้เปลี่ยนรหัสผ่านทันทีหลังล็อกอินครั้งแรก)*

## 🔐 สิทธิ์การใช้งาน (User Roles)

1. **ผู้ดูแลระบบ (Admin)**
   - นำเข้า (Import) รายชื่อแบบรวม
   - จัดการครูที่ปรึกษาและนักศึกษา
   - ตั้งค่าช่วงวันกิจกรรม (Term) และเกณฑ์การผ่าน
   - ตรวจสอบ Audit Log การแก้ไขการเช็คชื่อ

2. **ครูที่ปรึกษา (Advisor)**
   - เห็นเฉพาะนักศึกษาในความดูแลของตนเอง
   - เช็คชื่อรอบเช้าและบ่าย
   - ดูรายงานและส่งออก (Export) ข้อมูลของตนเอง

## 🛡️ ความปลอดภัย (Security Features)

- **Password Hashing:** เข้ารหัสรหัสผ่านทั้งหมดด้วยฟังก์ชัน `password_hash()` แบบ bcrypt
- **CSRF Protection:** ป้องกันการโจมตีข้ามเว็บไซต์สำหรับทุกฟอร์มเปลี่ยนข้อมูลและการเรียก AJAX
- **Rate Limiting:** ป้องกันการโจมตีแบบ Brute-force ทั้งในหน้า Login (จำกัด 5 ครั้ง/15 นาที) และ Quick Access Link
- **Audit Trails:** จัดเก็บทุกการกระทำเกี่ยวกับการเปลี่ยนสถานะการเช็คชื่อลงตาราง Log ไว้ตรวจสอบย้อนหลัง

## 📜 ข้อกำหนดทางลิขสิทธิ์ (License)

This software was developed for educational and internal use by the Digital Business Technology Department, Nakhon Si Thammarat Vocational College. All rights reserved.
