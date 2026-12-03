
<?php
/*
 * CLUBMANAGER - ĐĂNG XUẤT
 *
 * - Sử dụng cấu hình Session dùng chung
 * - Xóa toàn bộ dữ liệu Session
 * - Xóa Session Cookie
 * - Hủy phiên đăng nhập
 */

require_once __DIR__ . '/includes/session.php';

/* =====================================================
   1. XÓA TOÀN BỘ DỮ LIỆU SESSION
   ===================================================== */

$_SESSION = [];

/* =====================================================
   2. XÓA SESSION COOKIE
   ===================================================== */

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
            'samesite' => $params['samesite'] ?: 'Lax'
        ]
    );
}

/* =====================================================
   3. HỦY SESSION
   ===================================================== */

if (session_status() === PHP_SESSION_ACTIVE) {

    session_destroy();
}

/* =====================================================
   4. NGĂN LƯU CACHE
   ===================================================== */

header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

/* =====================================================
   5. QUAY VỀ TRANG ĐĂNG NHẬP
   ===================================================== */

header('Location: dang-nhap.php');

exit;
