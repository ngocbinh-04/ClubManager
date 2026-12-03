
<?php
/*
 * CLUBMANAGER - KẾT NỐI DATABASE
 * Cấu hình dành cho XAMPP trên máy cá nhân.
 */

/* =====================================================
   1. THIẾT LẬP MÚI GIỜ VIỆT NAM
   ===================================================== */

date_default_timezone_set('Asia/Ho_Chi_Minh');

/* =====================================================
   2. THÔNG TIN KẾT NỐI DATABASE
   ===================================================== */

$host = '127.0.0.1';
$dbname = 'clubmanager';
$username = 'root';
$password = '';

/* =====================================================
   3. KẾT NỐI MYSQL BẰNG PDO
   ===================================================== */

try {

    $pdo = new PDO(
        "mysql:host={$host};dbname={$dbname};charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );

    /* Đồng bộ múi giờ MySQL với PHP */

    $pdo->exec("SET time_zone = '+07:00'");

} catch (PDOException $e) {

    error_log(
        'ClubManager DB: ' . $e->getMessage()
    );

    http_response_code(503);

    exit(
        'Không thể kết nối cơ sở dữ liệu. ' .
        'Vui lòng kiểm tra MySQL và thử lại.'
    );
}
