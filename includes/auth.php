
<?php
/*
 * CLUBMANAGER - KIỂM TRA ĐĂNG NHẬP
 *
 * - Sử dụng cấu hình Session dùng chung
 * - Kiểm tra tài khoản còn tồn tại
 * - Kiểm tra trạng thái hoạt động
 * - Ngăn truy cập trái phép
 * - Đồng bộ thông tin tài khoản
 */

/* =====================================================
   1. KHỞI TẠO SESSION DÙNG CHUNG
   ===================================================== */

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/../config/database.php';

/* =====================================================
   2. NGĂN LƯU CACHE TRANG NỘI BỘ
   ===================================================== */

header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

/* =====================================================
   3. KIỂM TRA SESSION ĐĂNG NHẬP
   ===================================================== */

$userId = $_SESSION['user_id'] ?? null;

if (
    !is_int($userId) ||
    $userId <= 0
) {

    unset($_SESSION['user_id']);

    header('Location: dang-nhap.php');

    exit;
}

/* =====================================================
   4. KIỂM TRA TÀI KHOẢN TRONG DATABASE
   ===================================================== */

try {

    $stmt = $pdo->prepare("
        SELECT
            id,
            ho_ten,
            ten_dang_nhap,
            email,
            trang_thai

        FROM nguoi_dung

        WHERE id = :user_id

        LIMIT 1
    ");

    $stmt->execute([
        'user_id' => $userId
    ]);

    $user = $stmt->fetch();

} catch (PDOException $ex) {

    error_log(
        'ClubManager Auth: ' .
        $ex->getMessage()
    );

    http_response_code(503);

    exit(
        'Không thể xác minh tài khoản. ' .
        'Vui lòng thử lại.'
    );
}

/* =====================================================
   5. XỬ LÝ TÀI KHOẢN BỊ KHÓA HOẶC BỊ XÓA
   ===================================================== */

if (
    !$user ||
    $user['trang_thai'] !== 'hoat_dong'
) {

    /* Xóa toàn bộ dữ liệu Session */

    $_SESSION = [];

    /* Xóa Session Cookie */

    if (ini_get('session.use_cookies')) {

        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            [
                'expires' => time() - 42000,

                'path' => $params['path'],

                'domain' => $params['domain'],

                'secure' => $params['secure'],

                'httponly' => $params['httponly'],

                'samesite' =>
                    $params['samesite'] ?: 'Lax'
            ]
        );
    }

    /* Hủy phiên đăng nhập */

    if (session_status() === PHP_SESSION_ACTIVE) {

        session_destroy();
    }

    header('Location: dang-nhap.php?blocked=1');

    exit;
}

/* =====================================================
   6. ĐỒNG BỘ THÔNG TIN TÀI KHOẢN
   ===================================================== */

$_SESSION['user_id'] = (int)$user['id'];

$_SESSION['ho_ten'] = $user['ho_ten'];

$_SESSION['ten_dang_nhap'] =
    $user['ten_dang_nhap'];

$_SESSION['email'] = $user['email'];

/* =====================================================
   7. KIỂM TRA TOKEN BẢO MẬT CSRF
   ===================================================== */

if (
    empty($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token'])
) {

    $_SESSION['csrf_token'] =
        bin2hex(random_bytes(32));
}
