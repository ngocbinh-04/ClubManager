<?php
/*
 * CLUBMANAGER - KẾT NỐI DATABASE
 *
 * Giai đoạn 4 - Triển khai hosting
 *
 * - Hỗ trợ localhost và hosting.
 * - Tách riêng thông tin kết nối database.
 * - Kết nối MySQL bằng PDO.
 * - Sử dụng UTF-8.
 * - Đồng bộ múi giờ Việt Nam.
 * - Không hiển thị lỗi database chi tiết.
 */


/* =====================================================
   1. THIẾT LẬP MÚI GIỜ
   ===================================================== */

date_default_timezone_set('Asia/Ho_Chi_Minh');


/* =====================================================
   2. CẤU HÌNH DATABASE MẶC ĐỊNH
   Dành cho môi trường XAMPP
   ===================================================== */

$config = [

    'environment' => 'local',

    'host' => '127.0.0.1',

    'port' => 3306,

    'dbname' => 'clubmanager',

    'username' => 'root',

    'password' => ''

];


/* =====================================================
   3. ĐỌC CẤU HÌNH RIÊNG
   ===================================================== */

$configFile = __DIR__ . '/database.local.php';

try {

    if (is_file($configFile)) {

        $privateConfig = require $configFile;

        if (!is_array($privateConfig)) {

            throw new RuntimeException(
                'Cấu hình database không hợp lệ.'
            );
        }

        $config = array_replace(
            $config,
            $privateConfig
        );
    }


    /* =============================================
       4. KIỂM TRA MÔI TRƯỜNG
       ============================================= */

    $environment = $config['environment'];

    if (!in_array(
        $environment,
        ['local', 'production'],
        true
    )) {

        throw new RuntimeException(
            'Môi trường hoạt động không hợp lệ.'
        );
    }


    /* Không hiển thị lỗi chi tiết trên hosting */

    if ($environment === 'production') {

        ini_set('display_errors', '0');

        ini_set('display_startup_errors', '0');

        ini_set('log_errors', '1');

        error_reporting(E_ALL);
    }


    /* =============================================
       5. THÔNG TIN KẾT NỐI DATABASE
       ============================================= */

    $host = (string) $config['host'];

    $port = filter_var(
        $config['port'],
        FILTER_VALIDATE_INT,
        [
            'options' => [
                'min_range' => 1,
                'max_range' => 65535
            ]
        ]
    );

    $dbname = (string) $config['dbname'];

    $username = (string) $config['username'];

    $password = (string) $config['password'];


    /* Kiểm tra cấu hình bắt buộc */

    if (
        $host === '' ||
        $dbname === '' ||
        $username === '' ||
        $port === false
    ) {

        throw new RuntimeException(
            'Thiếu thông tin kết nối database.'
        );
    }


    /* Không dùng tài khoản root hoặc mật khẩu rỗng
       trong môi trường production */

    if (
        $environment === 'production' &&
        (
            strtolower($username) === 'root' ||
            $password === ''
        )
    ) {

        throw new RuntimeException(
            'Cấu hình database production không an toàn.'
        );
    }


    /* =============================================
       6. KẾT NỐI MYSQL BẰNG PDO
       ============================================= */

    $dsn = "mysql:host={$host};"
         . "port={$port};"
         . "dbname={$dbname};"
         . "charset=utf8mb4";

    $pdo = new PDO(

        $dsn,

        $username,

        $password,

        [

            PDO::ATTR_ERRMODE =>
                PDO::ERRMODE_EXCEPTION,

            PDO::ATTR_DEFAULT_FETCH_MODE =>
                PDO::FETCH_ASSOC,

            PDO::ATTR_EMULATE_PREPARES =>
                false

        ]
    );


    /* =============================================
       7. ĐỒNG BỘ MÚI GIỜ MYSQL
       ============================================= */

    $pdo->exec("SET time_zone = '+07:00'");


/* =====================================================
   8. XỬ LÝ LỖI KẾT NỐI
   ===================================================== */

} catch (Throwable $e) {

    error_log(
        'ClubManager DB: ' . get_class($e)
        . ' - Code: ' . $e->getCode()
    );

    http_response_code(503);

    exit(

        'Không thể kết nối cơ sở dữ liệu. ' .

        'Vui lòng thử lại sau.'
    );
}


/* =====================================================
   9. GIẢI PHÓNG THÔNG TIN CẤU HÌNH
   ===================================================== */

unset(
    $config,
    $privateConfig,
    $password,
    $dsn
);
