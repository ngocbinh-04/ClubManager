
<?php
/*
 * CLUBMANAGER - CẤU HÌNH SESSION DÙNG CHUNG
 */

if (session_status() === PHP_SESSION_NONE) {

    /* Chống sử dụng Session ID không hợp lệ */

    ini_set('session.use_strict_mode', '1');

    ini_set('session.use_only_cookies', '1');

    ini_set('session.use_trans_sid', '0');

    /* Kiểm tra kết nối HTTPS */

    $isHttps = !empty($_SERVER['HTTPS'])
        && strtolower($_SERVER['HTTPS']) !== 'off'
        && $_SERVER['HTTPS'] !== '0';

    /* Cấu hình bảo mật Session Cookie */

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    /* Khởi tạo Session */

    session_start();
}
