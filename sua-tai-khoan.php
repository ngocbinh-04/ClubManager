
<?php
/*
 * CLUBMANAGER - CHỈNH SỬA HỒ SƠ CÁ NHÂN
 *
 * - Chỉ chỉnh sửa hồ sơ của chính mình.
 * - Kiểm tra dữ liệu đầu vào.
 * - Kiểm tra email trùng lặp.
 * - Bảo vệ CSRF, SQL Injection và XSS.
 * - Đồng bộ thông tin Session sau khi cập nhật.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

$userId = (int) $_SESSION['user_id'];

$pageTitle = 'Chỉnh sửa hồ sơ - ClubManager';
$activePage = 'tai-khoan';


/* =====================================================
   1. HÀM HỖ TRỢ
   ===================================================== */

function e($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function giaTriRongThanhNull($value)
{
    return $value === '' ? null : $value;
}


/* =====================================================
   2. KHỞI TẠO TOKEN CSRF
   ===================================================== */

if (
    empty($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token'])
) {

    $_SESSION['csrf_token'] =
        bin2hex(random_bytes(32));
}


/* =====================================================
   3. LẤY THÔNG TIN TÀI KHOẢN HIỆN TẠI
   ===================================================== */

$stmt = $pdo->prepare("
    SELECT
        id,
        ho_ten,
        ma_sinh_vien,
        gioi_tinh,
        ngay_sinh,
        khoa,
        nganh_hoc,
        lop,
        nam_hoc,
        ten_dang_nhap,
        email,
        so_dien_thoai

    FROM nguoi_dung

    WHERE id = :user_id
      AND trang_thai = 'hoat_dong'

    LIMIT 1
");

$stmt->execute([
    'user_id' => $userId
]);

$taiKhoan = $stmt->fetch();

if (!$taiKhoan) {

    http_response_code(403);

    exit('Tài khoản không còn hoạt động.');
}


/* =====================================================
   4. KHỞI TẠO DỮ LIỆU BIỂU MẪU
   ===================================================== */

$errors = [];

$hoTen = (string) ($taiKhoan['ho_ten'] ?? '');

$maSinhVien = (string) ($taiKhoan['ma_sinh_vien'] ?? '');

$gioiTinh = (string) ($taiKhoan['gioi_tinh'] ?? '');

$ngaySinh = (string) ($taiKhoan['ngay_sinh'] ?? '');

$khoa = (string) ($taiKhoan['khoa'] ?? '');

$nganhHoc = (string) ($taiKhoan['nganh_hoc'] ?? '');

$lop = (string) ($taiKhoan['lop'] ?? '');

$namHoc = (string) ($taiKhoan['nam_hoc'] ?? '');

$email = (string) ($taiKhoan['email'] ?? '');

$soDienThoai = (string) ($taiKhoan['so_dien_thoai'] ?? '');

$gioiTinhHopLe = [
    '' => 'Chưa cập nhật',
    'nam' => 'Nam',
    'nu' => 'Nữ',
    'khac' => 'Khác',
    'khong_tiet_lo' => 'Không tiết lộ'
];


/* =====================================================
   5. XỬ LÝ KHI NGƯỜI DÙNG LƯU HỒ SƠ
   ===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $fields = [
        'ho_ten',
        'ma_sinh_vien',
        'gioi_tinh',
        'ngay_sinh',
        'khoa',
        'nganh_hoc',
        'lop',
        'nam_hoc',
        'email',
        'so_dien_thoai',
        'mat_khau_hien_tai',
        'csrf_token'
    ];

    $data = [];

    /* Kiểm tra kiểu dữ liệu */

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

    $maSinhVien = trim($data['ma_sinh_vien']);

    $gioiTinh = trim($data['gioi_tinh']);

    $ngaySinh = trim($data['ngay_sinh']);

    $khoa = trim($data['khoa']);

    $nganhHoc = trim($data['nganh_hoc']);

    $lop = trim($data['lop']);

    $namHoc = trim($data['nam_hoc']);

    $email = strtolower(trim($data['email']));

    $soDienThoai = trim($data['so_dien_thoai']);

    $matKhauHienTai = $data['mat_khau_hien_tai'];


    /* =================================================
       6. KIỂM TRA CSRF
       ================================================= */

    if (!hash_equals(
        $_SESSION['csrf_token'],
        $data['csrf_token']
    )) {

        $errors[] =
            'Phiên biểu mẫu không hợp lệ. ' .
            'Vui lòng tải lại trang.';
    }


    /* =================================================
       7. KIỂM TRA THÔNG TIN CÁ NHÂN
       ================================================= */

    /* Họ và tên */

    if (
        !mb_check_encoding($hoTen, 'UTF-8') ||
        mb_strlen($hoTen) < 2 ||
        mb_strlen($hoTen) > 100
    ) {

        $errors[] =
            'Họ tên phải có từ 2 đến 100 ký tự.';
    }

    /* Mã sinh viên */

    if (
        $maSinhVien !== '' &&
        !preg_match(
            '/^[a-zA-Z0-9._-]{1,30}$/D',
            $maSinhVien
        )
    ) {

        $errors[] =
            'Mã sinh viên không hợp lệ. ' .
            'Tối đa 30 ký tự.';
    }

    /* Giới tính */

    if (!array_key_exists(
        $gioiTinh,
        $gioiTinhHopLe
    )) {

        $errors[] = 'Giới tính không hợp lệ.';
    }

    /* Ngày sinh */

    if ($ngaySinh !== '') {

        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $ngaySinh
        );

        if (
            !$date ||
            $date->format('Y-m-d') !== $ngaySinh ||
            $ngaySinh < '1900-01-01' ||
            $ngaySinh > date('Y-m-d')
        ) {

            $errors[] = 'Ngày sinh không hợp lệ.';
        }
    }

    /* Email */

    if (
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($email) > 100
    ) {

        $errors[] = 'Email không hợp lệ.';
    }

    /* Số điện thoại */

    if (
        $soDienThoai !== '' &&
        !preg_match(
            '/^\+?[0-9]{9,15}$/D',
            $soDienThoai
        )
    ) {

        $errors[] = 'Số điện thoại không hợp lệ.';
    }


    /* =================================================
       8. KIỂM TRA THÔNG TIN HỌC TẬP
       ================================================= */

    if (
        !mb_check_encoding($khoa, 'UTF-8') ||
        mb_strlen($khoa) > 150
    ) {

        $errors[] =
            'Tên khoa không được vượt quá 150 ký tự.';
    }

    if (
        !mb_check_encoding($nganhHoc, 'UTF-8') ||
        mb_strlen($nganhHoc) > 150
    ) {

        $errors[] =
            'Tên ngành học không được vượt quá 150 ký tự.';
    }

    if (
        !mb_check_encoding($lop, 'UTF-8') ||
        mb_strlen($lop) > 50
    ) {

        $errors[] =
            'Tên lớp không được vượt quá 50 ký tự.';
    }

    if (
        $namHoc !== '' &&
        !in_array(
            $namHoc,
            ['1', '2', '3', '4', '5', '6'],
            true
        )
    ) {

        $errors[] = 'Năm học không hợp lệ.';
    }


    /* =================================================
       9. CẬP NHẬT DATABASE
       ================================================= */

    if (empty($errors)) {

        try {

            $pdo->beginTransaction();

            /* Kiểm tra và khóa dòng tài khoản */

            $stmt = $pdo->prepare("
                SELECT
                    id,
                    email,
                    mat_khau,
                    trang_thai

                FROM nguoi_dung

                WHERE id = :user_id

                FOR UPDATE
            ");

            $stmt->execute([
                'user_id' => $userId
            ]);

            $userHienTai = $stmt->fetch();

            if (
                !$userHienTai ||
                $userHienTai['trang_thai']
                    !== 'hoat_dong'
            ) {

                $pdo->rollBack();

                http_response_code(403);

                exit('Tài khoản không còn hoạt động.');
            }


            /* =========================================
               10. XÁC THỰC KHI THAY ĐỔI EMAIL
               ========================================= */

            $emailThayDoi = strcasecmp(
                (string) $userHienTai['email'],
                $email
            ) !== 0;

            if ($emailThayDoi) {

                if (
                    $matKhauHienTai === '' ||
                    strlen($matKhauHienTai) > 4096 ||
                    strpos($matKhauHienTai, "\0")
                        !== false ||
                    !password_verify(
                        $matKhauHienTai,
                        $userHienTai['mat_khau']
                    )
                ) {

                    $errors[] =
                        'Vui lòng nhập đúng mật khẩu ' .
                        'hiện tại để thay đổi email.';
                }
            }


            /* =========================================
               11. KIỂM TRA EMAIL TRÙNG LẶP
               ========================================= */

            if (empty($errors)) {

                $stmt = $pdo->prepare("
                    SELECT id

                    FROM nguoi_dung

                    WHERE email = :email
                      AND id <> :user_id

                    LIMIT 1
                ");

                $stmt->execute([
                    'email' => $email,
                    'user_id' => $userId
                ]);

                if ($stmt->fetch()) {

                    $errors[] =
                        'Email này đã được sử dụng ' .
                        'bởi tài khoản khác.';
                }
            }


            /* =========================================
               12. LƯU THÔNG TIN HỒ SƠ
               ========================================= */

            if (empty($errors)) {

                $stmt = $pdo->prepare("
                    UPDATE nguoi_dung

                    SET
                        ho_ten = :ho_ten,

                        ma_sinh_vien = :ma_sinh_vien,

                        gioi_tinh = :gioi_tinh,

                        ngay_sinh = :ngay_sinh,

                        khoa = :khoa,

                        nganh_hoc = :nganh_hoc,

                        lop = :lop,

                        nam_hoc = :nam_hoc,

                        email = :email,

                        so_dien_thoai = :so_dien_thoai

                    WHERE id = :user_id
                      AND trang_thai = 'hoat_dong'
                ");

                $stmt->execute([

                    'ho_ten' => $hoTen,

                    'ma_sinh_vien' =>
                        giaTriRongThanhNull($maSinhVien),

                    'gioi_tinh' =>
                        giaTriRongThanhNull($gioiTinh),

                    'ngay_sinh' =>
                        giaTriRongThanhNull($ngaySinh),

                    'khoa' =>
                        giaTriRongThanhNull($khoa),

                    'nganh_hoc' =>
                        giaTriRongThanhNull($nganhHoc),

                    'lop' =>
                        giaTriRongThanhNull($lop),

                    'nam_hoc' =>
                        $namHoc !== ''
                            ? (int) $namHoc
                            : null,

                    'email' => $email,

                    'so_dien_thoai' =>
                        giaTriRongThanhNull($soDienThoai),

                    'user_id' => $userId
                ]);

                $pdo->commit();


                /* =====================================
                   13. ĐỒNG BỘ SESSION
                   ===================================== */

                $_SESSION['ho_ten'] = $hoTen;

                $_SESSION['email'] = $email;


                /* QUAY VỀ TRANG TÀI KHOẢN */

                header(
                    'Location: tai-khoan.php?success=cap-nhat'
                );

                exit;

            } else {

                $pdo->rollBack();
            }

        } catch (PDOException $ex) {

            if ($pdo->inTransaction()) {

                $pdo->rollBack();
            }

            error_log(
                'ClubManager Profile: ' .
                $ex->getMessage()
            );

            if ((string) $ex->getCode() === '23000') {

                $errors[] =
                    'Email đã được sử dụng ' .
                    'bởi tài khoản khác.';

            } else {

                $errors[] =
                    'Không thể cập nhật hồ sơ. ' .
                    'Vui lòng thử lại.';
            }

        } catch (Throwable $ex) {

            if ($pdo->inTransaction()) {

                $pdo->rollBack();
            }

            error_log(
                'ClubManager Profile: ' .
                $ex->getMessage()
            );

            $errors[] =
                'Đã xảy ra lỗi hệ thống.';
        }
    }
}


/* =====================================================
   14. HEADER
   ===================================================== */

require_once __DIR__ . '/includes/header.php';

?>

<div class="app-layout">

    <?php
    require_once __DIR__ . '/includes/sidebar.php';
    ?>

    <main class="main-content">

        <!-- TIÊU ĐỀ TRANG -->

        <section class="page-header">

            <div>

                <h1>Chỉnh sửa hồ sơ</h1>

                <p>
                    Cập nhật thông tin cá nhân
                    và thông tin học tập của bạn.
                </p>

            </div>

            <a
                href="tai-khoan.php"
                class="btn btn-secondary"
            >
                Quay lại
            </a>

        </section>


        <!-- THÔNG BÁO LỖI -->

        <?php if (!empty($errors)): ?>

            <div class="alert-error" role="alert">

                <?php foreach ($errors as $error): ?>

                    <p><?= e($error) ?></p>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>


        <!-- BIỂU MẪU CHỈNH SỬA -->

        <form
            action="sua-tai-khoan.php"
            method="POST"
            class="profile-edit-form"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION['csrf_token']) ?>"
            >


            <!-- THÔNG TIN CÁ NHÂN -->

            <section class="card profile-form-section">

                <h3>Thông tin cá nhân</h3>

                <p class="profile-form-description">

                    Cập nhật thông tin cá nhân
                    của bạn.

                </p>

                <div class="profile-form-grid">

                    <!-- HỌ VÀ TÊN -->

                    <div class="form-group">

                        <label for="ho_ten">

                            Họ và tên *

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


                    <!-- MÃ SINH VIÊN -->

                    <div class="form-group">

                        <label for="ma_sinh_vien">

                            Mã sinh viên

                        </label>

                        <input
                            type="text"
                            id="ma_sinh_vien"
                            name="ma_sinh_vien"
                            value="<?= e($maSinhVien) ?>"
                            maxlength="30"
                            placeholder="Nhập mã sinh viên"
                        >

                    </div>


                    <!-- GIỚI TÍNH -->

                    <div class="form-group">

                        <label for="gioi_tinh">

                            Giới tính

                        </label>

                        <select
                            id="gioi_tinh"
                            name="gioi_tinh"
                        >

                            <?php foreach (
                                $gioiTinhHopLe
                                as $value => $label
                            ): ?>

                                <option
                                    value="<?= e($value) ?>"
                                    <?= $gioiTinh === $value
                                        ? 'selected'
                                        : '' ?>
                                >

                                    <?= e($label) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <!-- NGÀY SINH -->

                    <div class="form-group">

                        <label for="ngay_sinh">

                            Ngày sinh

                        </label>

                        <input
                            type="date"
                            id="ngay_sinh"
                            name="ngay_sinh"
                            value="<?= e($ngaySinh) ?>"
                            min="1900-01-01"
                            max="<?= date('Y-m-d') ?>"
                        >

                    </div>


                    <!-- EMAIL -->

                    <div class="form-group">

                        <label for="email">

                            Email *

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

                        <small>

                            Email được sử dụng
                            để đăng nhập hệ thống.

                        </small>

                    </div>


                    <!-- SỐ ĐIỆN THOẠI -->

                    <div class="form-group">

                        <label for="so_dien_thoai">

                            Số điện thoại

                        </label>

                        <input
                            type="tel"
                            id="so_dien_thoai"
                            name="so_dien_thoai"
                            value="<?= e($soDienThoai) ?>"
                            maxlength="16"
                            autocomplete="tel"
                            placeholder="Nhập số điện thoại"
                        >

                    </div>

                </div>

            </section>


            <!-- THÔNG TIN HỌC TẬP -->

            <section class="card profile-form-section">

                <h3>Thông tin học tập</h3>

                <p class="profile-form-description">

                    Bổ sung thông tin về khoa,
                    ngành học, lớp và năm học.

                </p>

                <div class="profile-form-grid">

                    <!-- KHOA -->

                    <div class="form-group">

                        <label for="khoa">

                            Khoa

                        </label>

                        <input
                            type="text"
                            id="khoa"
                            name="khoa"
                            value="<?= e($khoa) ?>"
                            maxlength="150"
                            placeholder="Nhập tên khoa"
                        >

                    </div>


                    <!-- NGÀNH HỌC -->

                    <div class="form-group">

                        <label for="nganh_hoc">

                            Ngành học

                        </label>

                        <input
                            type="text"
                            id="nganh_hoc"
                            name="nganh_hoc"
                            value="<?= e($nganhHoc) ?>"
                            maxlength="150"
                            placeholder="Nhập ngành học"
                        >

                    </div>


                    <!-- LỚP -->

                    <div class="form-group">

                        <label for="lop">

                            Lớp

                        </label>

                        <input
                            type="text"
                            id="lop"
                            name="lop"
                            value="<?= e($lop) ?>"
                            maxlength="50"
                            placeholder="Nhập tên lớp"
                        >

                    </div>


                    <!-- NĂM HỌC -->

                    <div class="form-group">

                        <label for="nam_hoc">

                            Năm học

                        </label>

                        <select
                            id="nam_hoc"
                            name="nam_hoc"
                        >

                            <option value="">

                                Chưa cập nhật

                            </option>

                            <?php for (
                                $i = 1;
                                $i <= 6;
                                $i++
                            ): ?>

                                <option
                                    value="<?= $i ?>"
                                    <?= $namHoc === (string) $i
                                        ? 'selected'
                                        : '' ?>
                                >

                                    Sinh viên năm <?= $i ?>

                                </option>

                            <?php endfor; ?>

                        </select>

                    </div>

                </div>

            </section>


            <!-- THÔNG TIN TÀI KHOẢN -->

            <section class="card profile-form-section">

                <h3>Thông tin tài khoản</h3>

                <div class="profile-form-grid">

                    <div class="form-group">

                        <label for="ten_dang_nhap">

                            Tên đăng nhập

                        </label>

                        <input
                            type="text"
                            id="ten_dang_nhap"
                            value="<?= e(
                                $taiKhoan['ten_dang_nhap']
                            ) ?>"
                            readonly
                        >

                        <small>

                            Không thể thay đổi
                            tên đăng nhập tại đây.

                        </small>

                    </div>

                    <div class="form-group">

                        <label for="mat_khau_hien_tai">

                            Mật khẩu hiện tại

                        </label>

                        <input
                            type="password"
                            id="mat_khau_hien_tai"
                            name="mat_khau_hien_tai"
                            autocomplete="current-password"
                            placeholder="Nhập khi thay đổi email"
                        >

                        <small>

                            Chỉ cần nhập mật khẩu
                            khi bạn thay đổi email.

                        </small>

                    </div>

                </div>

            </section>


            <!-- LƯU THÔNG TIN -->

            <section class="card profile-form-section">

                <p class="profile-form-description">

                    Các trường có dấu (*) là bắt buộc.
                    Bạn có thể để trống những thông tin
                    cá nhân không muốn cung cấp.

                </p>

                <div class="profile-form-actions">

                    <button
                        type="submit"
                        class="btn btn-primary"
                    >

                        Lưu thay đổi

                    </button>

                    <a
                        href="tai-khoan.php"
                        class="btn btn-secondary"
                    >

                        Hủy bỏ

                    </a>

                </div>

            </section>

        </form>

    </main>

</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
