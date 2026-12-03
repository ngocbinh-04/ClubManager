
<?php
/*
 * CLUBMANAGER - ĐĂNG KÝ TÀI KHOẢN
 *
 * - Sử dụng cấu hình Session dùng chung
 * - Chống CSRF, SQL Injection và XSS
 * - Kiểm tra dữ liệu đầu vào
 * - Băm mật khẩu trước khi lưu
 */

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/config/database.php';

/* =====================================================
   1. NGĂN LƯU CACHE
   ===================================================== */

header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

/* =====================================================
   2. KIỂM TRA TRẠNG THÁI ĐĂNG NHẬP
   ===================================================== */

if (!empty($_SESSION['user_id'])) {

    require_once __DIR__ . '/includes/auth.php';

    header('Location: index.php');

    exit;
}

/* =====================================================
   3. BẢO MẬT CSRF
   ===================================================== */

if (
    empty($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token'])
) {

    $_SESSION['csrf_token'] =
        bin2hex(random_bytes(32));
}

/* =====================================================
   4. HÀM HỖ TRỢ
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
   5. KHỞI TẠO DỮ LIỆU
   ===================================================== */

$errors = [];

$hoTen = '';

$tenDangNhap = '';

$email = '';

$soDienThoai = '';

/* =====================================================
   6. XỬ LÝ ĐĂNG KÝ
   ===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $fields = [
        'ho_ten',
        'ten_dang_nhap',
        'email',
        'so_dien_thoai',
        'mat_khau',
        'xac_nhan_mat_khau',
        'csrf_token'
    ];

    $data = [];

    /* Kiểm tra kiểu dữ liệu đầu vào */

    foreach ($fields as $field) {

        $value = $_POST[$field] ?? '';

        if (!is_string($value)) {

            $errors[] =
                'Dữ liệu gửi lên không hợp lệ.';

            $value = '';
        }

        $data[$field] = $value;
    }

    $hoTen = trim($data['ho_ten']);

    $tenDangNhap = trim($data['ten_dang_nhap']);

    $email = strtolower(trim($data['email']));

    $soDienThoai = trim($data['so_dien_thoai']);

    $matKhau = $data['mat_khau'];

    $xacNhanMatKhau = $data['xac_nhan_mat_khau'];

    /* Kiểm tra CSRF */

    if (
        !hash_equals(
            $_SESSION['csrf_token'],
            $data['csrf_token']
        )
    ) {

        $errors[] =
            'Phiên biểu mẫu không hợp lệ. ' .
            'Vui lòng tải lại trang.';
    }

    /* Kiểm tra họ tên */

    if (
        !mb_check_encoding($hoTen, 'UTF-8') ||
        mb_strlen($hoTen) < 2 ||
        mb_strlen($hoTen) > 100
    ) {

        $errors[] =
            'Họ tên phải có từ 2 đến 100 ký tự.';
    }

    /* Kiểm tra tên đăng nhập */

    if (!preg_match(
        '/^[a-zA-Z0-9_]{4,50}$/D',
        $tenDangNhap
    )) {

        $errors[] =
            'Tên đăng nhập phải có 4–50 ký tự, ' .
            'chỉ gồm chữ không dấu, số và dấu gạch dưới.';
    }

    /* Kiểm tra email */

    if (
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($email) > 100
    ) {

        $errors[] = 'Email không hợp lệ.';
    }

    /* Kiểm tra số điện thoại */

    if (
        $soDienThoai !== '' &&
        !preg_match(
            '/^\+?[0-9]{9,15}$/D',
            $soDienThoai
        )
    ) {

        $errors[] = 'Số điện thoại không hợp lệ.';
    }

    /* Kiểm tra mật khẩu */

    if (
        !mb_check_encoding($matKhau, 'UTF-8') ||
        mb_strlen($matKhau) < 8 ||
        strlen($matKhau) > 72 ||
        strpos($matKhau, "\0") !== false
    ) {

        $errors[] =
            'Mật khẩu phải có ít nhất 8 ký tự ' .
            'và không vượt quá 72 byte.';
    }

    /* Kiểm tra xác nhận mật khẩu */

    if ($matKhau !== $xacNhanMatKhau) {

        $errors[] =
            'Mật khẩu xác nhận không khớp.';
    }

    /* =================================================
       7. KIỂM TRA TRÙNG TÀI KHOẢN
       ================================================= */

    if (empty($errors)) {

        try {

            $stmt = $pdo->prepare("
                SELECT
                    id,
                    ten_dang_nhap,
                    email

                FROM nguoi_dung

                WHERE ten_dang_nhap = :ten_dang_nhap
                   OR email = :email
            ");

            $stmt->execute([
                'ten_dang_nhap' => $tenDangNhap,

                'email' => $email
            ]);

            foreach ($stmt->fetchAll() as $existing) {

                if (
                    strcasecmp(
                        $existing['ten_dang_nhap'],
                        $tenDangNhap
                    ) === 0
                ) {

                    $errors[] =
                        'Tên đăng nhập đã được sử dụng.';
                }

                if (
                    strcasecmp(
                        $existing['email'] ?? '',
                        $email
                    ) === 0
                ) {

                    $errors[] =
                        'Email đã được đăng ký.';
                }
            }

            /* =========================================
               8. TẠO TÀI KHOẢN
               ========================================= */

            if (empty($errors)) {

                /* Băm mật khẩu */

                $matKhauHash = password_hash(
                    $matKhau,
                    PASSWORD_DEFAULT
                );

                if ($matKhauHash === false) {

                    throw new RuntimeException(
                        'Không thể tạo mã băm mật khẩu.'
                    );
                }

                /* Lưu tài khoản vào database */

                $stmt = $pdo->prepare("
                    INSERT INTO nguoi_dung
                    (
                        ho_ten,
                        ten_dang_nhap,
                        mat_khau,
                        email,
                        so_dien_thoai,
                        trang_thai
                    )

                    VALUES
                    (
                        :ho_ten,
                        :ten_dang_nhap,
                        :mat_khau,
                        :email,
                        :so_dien_thoai,
                        'hoat_dong'
                    )
                ");

                $stmt->execute([
                    'ho_ten' => $hoTen,

                    'ten_dang_nhap' => $tenDangNhap,

                    'mat_khau' => $matKhauHash,

                    'email' => $email,

                    'so_dien_thoai' =>
                        $soDienThoai !== ''
                            ? $soDienThoai
                            : null
                ]);

                /* Xóa token đăng ký đã sử dụng */

                unset($_SESSION['csrf_token']);

                /* Chuyển sang trang đăng nhập */

                header(
                    'Location: dang-nhap.php?registered=1'
                );

                exit;
            }

        } catch (PDOException $ex) {

            error_log(
                'ClubManager Register: ' .
                $ex->getMessage()
            );

            if ($ex->getCode() === '23000') {

                $errors[] =
                    'Tên đăng nhập hoặc email đã tồn tại.';

            } else {

                $errors[] =
                    'Không thể tạo tài khoản. ' .
                    'Vui lòng thử lại.';
            }

        } catch (Throwable $ex) {

            error_log(
                'ClubManager Register: ' .
                $ex->getMessage()
            );

            $errors[] =
                'Đã xảy ra lỗi hệ thống. ' .
                'Vui lòng thử lại.';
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

    <title>Đăng ký - ClubManager</title>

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
            Tạo tài khoản để tham gia
            và quản lý câu lạc bộ
        </p>

        <!-- THÔNG BÁO LỖI -->

        <?php if (!empty($errors)): ?>

            <div class="alert-error" role="alert">

                <?php foreach ($errors as $error): ?>

                    <p><?= e($error) ?></p>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

        <!-- BIỂU MẪU ĐĂNG KÝ -->

        <form action="dang-ky.php" method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION['csrf_token']) ?>"
            >

            <!-- HỌ VÀ TÊN -->

            <div class="form-group">

                <label for="ho_ten">
                    Họ và tên
                </label>

                <input
                    type="text"
                    id="ho_ten"
                    name="ho_ten"
                    value="<?= e($hoTen) ?>"
                    minlength="2"
                    maxlength="100"
                    autocomplete="name"
                    required
                >

            </div>

            <!-- TÊN ĐĂNG NHẬP -->

            <div class="form-group">

                <label for="ten_dang_nhap">
                    Tên đăng nhập
                </label>

                <input
                    type="text"
                    id="ten_dang_nhap"
                    name="ten_dang_nhap"
                    value="<?= e($tenDangNhap) ?>"
                    minlength="4"
                    maxlength="50"
                    pattern="[a-zA-Z0-9_]+"
                    autocomplete="username"
                    required
                >

            </div>

            <!-- EMAIL -->

            <div class="form-group">

                <label for="email">
                    Email
                </label>

                <input
                    type="email"
                    id="email"
                    name="email"
                    value="<?= e($email) ?>"
                    maxlength="100"
                    autocomplete="email"
                    required
                >

            </div>

            <!-- SỐ ĐIỆN THOẠI -->

            <div class="form-group">

                <label for="so_dien_thoai">
                    Số điện thoại (không bắt buộc)
                </label>

                <input
                    type="tel"
                    id="so_dien_thoai"
                    name="so_dien_thoai"
                    value="<?= e($soDienThoai) ?>"
                    maxlength="16"
                    autocomplete="tel"
                >

            </div>

            <!-- MẬT KHẨU -->

            <div class="form-group">

                <label for="mat_khau">
                    Mật khẩu
                </label>

                <input
                    type="password"
                    id="mat_khau"
                    name="mat_khau"
                    minlength="8"
                    maxlength="72"
                    autocomplete="new-password"
                    required
                >

                <small style="color:#64748b;">

                    Mật khẩu phải có ít nhất 8 ký tự
                    và không vượt quá 72 byte.

                </small>

            </div>

            <!-- XÁC NHẬN MẬT KHẨU -->

            <div class="form-group">

                <label for="xac_nhan_mat_khau">
                    Xác nhận mật khẩu
                </label>

                <input
                    type="password"
                    id="xac_nhan_mat_khau"
                    name="xac_nhan_mat_khau"
                    minlength="8"
                    maxlength="72"
                    autocomplete="new-password"
                    required
                >

            </div>

            <!-- NÚT ĐĂNG KÝ -->

            <button
                type="submit"
                class="btn btn-primary"
            >
                Đăng ký tài khoản
            </button>

        </form>

        <p style="
            margin-top:20px;
            margin-bottom:0;
        ">

            Đã có tài khoản?

            <a
                href="dang-nhap.php"
                style="color:#23836b;font-weight:700;"
            >
                Đăng nhập
            </a>

        </p>

    </div>

</div>

</body>

</html>
