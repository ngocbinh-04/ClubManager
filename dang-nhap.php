
<?php
/*
 * CLUBMANAGER - ĐĂNG NHẬP
 *
 * - Đăng nhập bằng username hoặc email
 * - Xác thực mật khẩu
 * - Kiểm tra trạng thái tài khoản
 * - Chống CSRF
 * - Chống Session Fixation
 * - Sử dụng Session Cookie dùng chung
 * - Giới hạn số lần đăng nhập sai
 */

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/gioi-han-dang-nhap.php';


/* =====================================================
   1. NGĂN LƯU CACHE
   ===================================================== */

header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');


/* =====================================================
   2. BẢO MẬT CSRF
   ===================================================== */

if (
    empty($_SESSION['csrf_login']) ||
    !is_string($_SESSION['csrf_login'])
) {

    $_SESSION['csrf_login'] =
        bin2hex(random_bytes(32));
}


/* =====================================================
   3. HÀM HỖ TRỢ
   ===================================================== */

function e($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}


/* =====================================================
   4. KIỂM TRA TRẠNG THÁI ĐĂNG NHẬP
   ===================================================== */

if (!empty($_SESSION['user_id'])) {

    require_once __DIR__ . '/includes/auth.php';

    header('Location: index.php');

    exit;
}


/* =====================================================
   5. KHỞI TẠO DỮ LIỆU
   ===================================================== */

$error = '';

$login = '';


/* =====================================================
   6. XỬ LÝ ĐĂNG NHẬP
   ===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $loginInput = $_POST['login'] ?? '';

    $passwordInput = $_POST['mat_khau'] ?? '';

    $tokenInput = $_POST['csrf_token'] ?? '';

    /* Kiểm tra kiểu dữ liệu */

    if (
        !is_string($loginInput) ||
        !is_string($passwordInput) ||
        !is_string($tokenInput)
    ) {

        $error =
            'Dữ liệu đăng nhập không hợp lệ.';

    } elseif (
        !hash_equals(
            $_SESSION['csrf_login'],
            $tokenInput
        )
    ) {

        $error =
            'Phiên biểu mẫu không hợp lệ. ' .
            'Hãy tải lại trang.';

    } else {

        $login = trim($loginInput);

        $matKhau = $passwordInput;

        /* Kiểm tra dữ liệu đầu vào */

        if ($login === '' || $matKhau === '') {

            $error =
                'Vui lòng nhập tài khoản và mật khẩu.';

        } elseif (
            !mb_check_encoding($login, 'UTF-8') ||
            mb_strlen($login) > 100 ||
            strlen($matKhau) > 4096 ||
            strpos($matKhau, "\0") !== false
        ) {

            $error =
                'Thông tin đăng nhập không hợp lệ.';

        } else {

            try {

                /* =====================================
                   7. KIỂM TRA GIỚI HẠN THEO IP
                   ===================================== */

                $ip = $_SERVER['REMOTE_ADDR'] ?? '';

                if (!filter_var($ip, FILTER_VALIDATE_IP)) {

                    $ip = 'unknown';
                }

                $khoaIp = taoKhoaDangNhap(
                    'ip:' . $ip
                );

                $thoiGianKhoaIp =
                    kiemTraGioiHanDangNhap(
                        $pdo,
                        $khoaIp
                    );

                if ($thoiGianKhoaIp > 0) {

                    $error =
                        thongBaoGioiHanDangNhap(
                            $thoiGianKhoaIp
                        );

                } else {

                    /* ================================
                       8. TÌM TÀI KHOẢN
                       ================================ */

                    $stmt = $pdo->prepare("
                        SELECT
                            id,
                            ho_ten,
                            ten_dang_nhap,
                            email,
                            mat_khau,
                            trang_thai

                        FROM nguoi_dung

                        WHERE ten_dang_nhap = :login_name
                           OR email = :login_email

                        LIMIT 1
                    ");

                    $stmt->execute([
                        'login_name' => $login,
                        'login_email' => $login
                    ]);

                    $user = $stmt->fetch();


                    /* ================================
                       9. TẠO KHÓA GIỚI HẠN TÀI KHOẢN
                       ================================ */

                    if ($user) {

                        /*
                         * Username và email của cùng
                         * tài khoản dùng chung bộ đếm.
                         */

                        $khoaTaiKhoan =
                            taoKhoaDangNhap(
                                'user:' . $user['id']
                            );

                    } else {

                        $khoaTaiKhoan =
                            taoKhoaDangNhap(
                                'login:' . $login
                            );
                    }

                    $thoiGianKhoaTaiKhoan =
                        kiemTraGioiHanDangNhap(
                            $pdo,
                            $khoaTaiKhoan
                        );


                    /* ================================
                       10. KIỂM TRA GIỚI HẠN TÀI KHOẢN
                       ================================ */

                    if ($thoiGianKhoaTaiKhoan > 0) {

                        $error =
                            thongBaoGioiHanDangNhap(
                                $thoiGianKhoaTaiKhoan
                            );

                    } else {

                        /* ============================
                           11. XÁC THỰC MẬT KHẨU
                           ============================ */

                        $matKhauHopLe =
                            $user &&
                            password_verify(
                                $matKhau,
                                $user['mat_khau']
                            );

                        if (!$matKhauHopLe) {

                            /* Ghi nhận sai theo tài khoản */

                            $khoaTaiKhoanConLai =
                                ghiNhanDangNhapSai(
                                    $pdo,
                                    $khoaTaiKhoan
                                );

                            /* Ghi nhận sai theo IP */

                            $khoaIpConLai =
                                ghiNhanDangNhapSai(
                                    $pdo,
                                    $khoaIp
                                );

                            $thoiGianConLai = max(
                                $khoaTaiKhoanConLai,
                                $khoaIpConLai
                            );

                            if ($thoiGianConLai > 0) {

                                $error =
                                    thongBaoGioiHanDangNhap(
                                        $thoiGianConLai
                                    );

                            } else {

                                $error =
                                    'Tài khoản hoặc ' .
                                    'mật khẩu không đúng.';
                            }

                        } elseif (
                            $user['trang_thai']
                                !== 'hoat_dong'
                        ) {

                            $error =
                                'Tài khoản đã bị khóa.';

                        } else {

                            /* ========================
                               12. KIỂM TRA LẠI GIỚI HẠN
                               ======================== */

                            $thoiGianConLai = max(

                                kiemTraGioiHanDangNhap(
                                    $pdo,
                                    $khoaTaiKhoan
                                ),

                                kiemTraGioiHanDangNhap(
                                    $pdo,
                                    $khoaIp
                                )
                            );

                            if ($thoiGianConLai > 0) {

                                $error =
                                    thongBaoGioiHanDangNhap(
                                        $thoiGianConLai
                                    );

                            } else {

                                /* ====================
                                   13. ĐĂNG NHẬP THÀNH CÔNG
                                   ==================== */

                                datLaiGioiHanDangNhap(
                                    $pdo,
                                    $khoaTaiKhoan
                                );

                                /*
                                 * Không xóa bộ đếm IP
                                 * để duy trì giới hạn
                                 * đăng nhập chung.
                                 */

                                /* Chống Session Fixation */

                                if (
                                    !session_regenerate_id(
                                        true
                                    )
                                ) {

                                    throw new RuntimeException(
                                        'Không thể tạo lại Session ID.'
                                    );
                                }

                                /* Xóa dữ liệu phiên cũ */

                                $_SESSION = [];

                                /* Lưu thông tin tài khoản */

                                $_SESSION['user_id'] =
                                    (int) $user['id'];

                                $_SESSION['ho_ten'] =
                                    $user['ho_ten'];

                                $_SESSION['ten_dang_nhap'] =
                                    $user['ten_dang_nhap'];

                                $_SESSION['email'] =
                                    $user['email'];

                                /* Tạo token CSRF mới */

                                $_SESSION['csrf_token'] =
                                    bin2hex(
                                        random_bytes(32)
                                    );

                                /* Chuyển đến trang chủ */

                                header(
                                    'Location: index.php'
                                );

                                exit;
                            }
                        }
                    }
                }

            } catch (Throwable $ex) {

                error_log(
                    'ClubManager Login: ' .
                    $ex->getMessage()
                );

                $error =
                    'Không thể đăng nhập lúc này. ' .
                    'Vui lòng thử lại.';
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="vi">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Đăng nhập - ClubManager</title>

    <link
        rel="stylesheet"
        href="css/style.css?v=4"
    >

</head>

<body>

<div class="login-page">

    <div class="login-card">

        <h1>ClubManager</h1>

        <p>
            Đăng nhập để quản lý và tham gia câu lạc bộ
        </p>

        <!-- THÔNG BÁO ĐĂNG KÝ THÀNH CÔNG -->

        <?php if (($_GET['registered'] ?? '') === '1'): ?>

            <div class="alert-success">

                Đăng ký thành công!
                Hãy đăng nhập để tiếp tục.

            </div>

        <?php endif; ?>

        <!-- THÔNG BÁO TÀI KHOẢN BỊ KHÓA -->

        <?php if (($_GET['blocked'] ?? '') === '1'): ?>

            <div class="alert-error" role="alert">

                Phiên đăng nhập đã kết thúc vì tài khoản
                không còn hoạt động hoặc không còn tồn tại.

            </div>

        <?php endif; ?>

        <!-- THÔNG BÁO LỖI -->

        <?php if ($error !== ''): ?>

            <div class="alert-error" role="alert">

                <?= e($error) ?>

            </div>

        <?php endif; ?>

        <!-- BIỂU MẪU ĐĂNG NHẬP -->

        <form
            action="dang-nhap.php"
            method="POST"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION['csrf_login']) ?>"
            >

            <div class="form-group">

                <label for="login">

                    Tên đăng nhập hoặc email

                </label>

                <input
                    type="text"
                    id="login"
                    name="login"
                    value="<?= e($login) ?>"
                    autocomplete="username"
                    maxlength="100"
                    required
                >

            </div>

            <div class="form-group">

                <label for="mat_khau">

                    Mật khẩu

                </label>

                <input
                    type="password"
                    id="mat_khau"
                    name="mat_khau"
                    autocomplete="current-password"
                    required
                >

            </div>

            <button
                type="submit"
                class="btn btn-primary"
            >
                Đăng nhập
            </button>

        </form>

        <p style="
            margin-top:20px;
            margin-bottom:0;
        ">

            Chưa có tài khoản?

            <a
                href="dang-ky.php"
                style="
                    color:#23836b;
                    font-weight:700;
                "
            >
                Đăng ký ngay
            </a>

        </p>

    </div>

</div>

</body>

</html>
