
<?php
/*
 * CLUBMANAGER - ĐỔI MẬT KHẨU
 *
 * - Chỉ đổi mật khẩu của chính mình.
 * - Xác thực mật khẩu hiện tại.
 * - Kiểm tra mật khẩu mới.
 * - Giới hạn số lần xác thực sai.
 * - Băm mật khẩu trước khi lưu.
 * - Bảo vệ CSRF và SQL Injection.
 * - Tạo lại Session ID.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/gioi-han-dang-nhap.php';

$userId = (int) $_SESSION['user_id'];

$pageTitle = 'Đổi mật khẩu - ClubManager';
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
   3. KHỞI TẠO DỮ LIỆU
   ===================================================== */

$errors = [];

$khoaDoiMatKhau = taoKhoaDangNhap(
    'doi-mat-khau:user:' . $userId
);


/* =====================================================
   4. XỬ LÝ BIỂU MẪU
   ===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $fields = [
        'mat_khau_hien_tai',
        'mat_khau_moi',
        'xac_nhan_mat_khau',
        'csrf_token'
    ];

    $data = [];

    foreach ($fields as $field) {

        $value = $_POST[$field] ?? '';

        if (!is_string($value)) {

            $errors[] =
                'Dữ liệu gửi lên không hợp lệ.';

            $value = '';
        }

        $data[$field] = $value;
    }

    $matKhauHienTai =
        $data['mat_khau_hien_tai'];

    $matKhauMoi =
        $data['mat_khau_moi'];

    $xacNhanMatKhau =
        $data['xac_nhan_mat_khau'];


/* =====================================================
   5. KIỂM TRA CSRF
   ===================================================== */

    if (!hash_equals(
        $_SESSION['csrf_token'],
        $data['csrf_token']
    )) {

        $errors[] =
            'Phiên biểu mẫu không hợp lệ. ' .
            'Vui lòng tải lại trang.';
    }


/* =====================================================
   6. KIỂM TRA DỮ LIỆU MẬT KHẨU
   ===================================================== */

    if (
        $matKhauHienTai === '' ||
        strlen($matKhauHienTai) > 4096 ||
        strpos($matKhauHienTai, "\0") !== false
    ) {

        $errors[] =
            'Mật khẩu hiện tại không hợp lệ.';
    }

    if (
        !mb_check_encoding($matKhauMoi, 'UTF-8') ||
        mb_strlen($matKhauMoi) < 8 ||
        strlen($matKhauMoi) > 72 ||
        strpos($matKhauMoi, "\0") !== false
    ) {

        $errors[] =
            'Mật khẩu mới phải có ít nhất 8 ký tự ' .
            'và không vượt quá 72 byte.';
    }

    if ($matKhauMoi !== $xacNhanMatKhau) {

        $errors[] =
            'Mật khẩu xác nhận không khớp.';
    }


/* =====================================================
   7. KIỂM TRA GIỚI HẠN XÁC THỰC
   ===================================================== */

    if (empty($errors)) {

        try {

            $thoiGianConLai =
                kiemTraGioiHanDangNhap(
                    $pdo,
                    $khoaDoiMatKhau
                );

            if ($thoiGianConLai > 0) {

                $soPhut = max(
                    1,
                    (int) ceil(
                        $thoiGianConLai / 60
                    )
                );

                $errors[] =
                    'Bạn đã nhập sai mật khẩu hiện tại ' .
                    'quá nhiều lần. Vui lòng thử lại sau ' .
                    $soPhut . ' phút.';

            } else {

                $pdo->beginTransaction();


/* =====================================================
   8. LẤY VÀ KHÓA DÒNG TÀI KHOẢN
   ===================================================== */

                $stmt = $pdo->prepare("
                    SELECT
                        id,
                        mat_khau,
                        trang_thai

                    FROM nguoi_dung

                    WHERE id = :user_id

                    FOR UPDATE
                ");

                $stmt->execute([
                    'user_id' => $userId
                ]);

                $taiKhoan = $stmt->fetch();

                if (
                    !$taiKhoan ||
                    $taiKhoan['trang_thai']
                        !== 'hoat_dong'
                ) {

                    $pdo->rollBack();

                    http_response_code(403);

                    exit(
                        'Tài khoản không còn hoạt động.'
                    );
                }

                /* Kiểm tra lại sau khi khóa tài khoản */

                $thoiGianConLai =
                    kiemTraGioiHanDangNhap(
                        $pdo,
                        $khoaDoiMatKhau
                    );

                if ($thoiGianConLai > 0) {

                    $pdo->rollBack();

                    $errors[] =
                        'Chức năng đổi mật khẩu đang ' .
                        'bị giới hạn. Vui lòng thử lại sau.';


/* =====================================================
   9. XÁC THỰC MẬT KHẨU HIỆN TẠI
   ===================================================== */

                } elseif (!password_verify(
                    $matKhauHienTai,
                    $taiKhoan['mat_khau']
                )) {

                    $pdo->rollBack();

                    $thoiGianConLai =
                        ghiNhanDangNhapSai(
                            $pdo,
                            $khoaDoiMatKhau
                        );

                    if ($thoiGianConLai > 0) {

                        $soPhut = max(
                            1,
                            (int) ceil(
                                $thoiGianConLai / 60
                            )
                        );

                        $errors[] =
                            'Bạn đã nhập sai mật khẩu ' .
                            'quá nhiều lần. ' .
                            'Vui lòng thử lại sau ' .
                            $soPhut . ' phút.';

                    } else {

                        $errors[] =
                            'Mật khẩu hiện tại không đúng.';
                    }


/* =====================================================
   10. KIỂM TRA MẬT KHẨU MỚI
   ===================================================== */

                } elseif (password_verify(
                    $matKhauMoi,
                    $taiKhoan['mat_khau']
                )) {

                    $pdo->rollBack();

                    $errors[] =
                        'Mật khẩu mới phải khác ' .
                        'mật khẩu hiện tại.';

                } else {


/* =====================================================
   11. BĂM MẬT KHẨU MỚI
   ===================================================== */

                    $matKhauHash = password_hash(
                        $matKhauMoi,
                        PASSWORD_DEFAULT
                    );

                    if ($matKhauHash === false) {

                        throw new RuntimeException(
                            'Không thể tạo mã băm mật khẩu.'
                        );
                    }


/* =====================================================
   12. CẬP NHẬT MẬT KHẨU
   ===================================================== */

                    $stmt = $pdo->prepare("
                        UPDATE nguoi_dung

                        SET mat_khau = :mat_khau

                        WHERE id = :user_id
                          AND trang_thai = 'hoat_dong'
                    ");

                    $stmt->execute([
                        'mat_khau' => $matKhauHash,
                        'user_id' => $userId
                    ]);

                    /* Xóa bộ đếm xác thực sai */

                    datLaiGioiHanDangNhap(
                        $pdo,
                        $khoaDoiMatKhau
                    );

                    /* Tạo lại Session ID */

                    if (!session_regenerate_id(true)) {

                        throw new RuntimeException(
                            'Không thể tạo lại Session ID.'
                        );
                    }

                    /* Tạo lại token CSRF */

                    $_SESSION['csrf_token'] =
                        bin2hex(random_bytes(32));

                    $pdo->commit();


/* =====================================================
   13. QUAY VỀ TRANG TÀI KHOẢN
   ===================================================== */

                    header(
                        'Location: tai-khoan.php' .
                        '?success=doi-mat-khau'
                    );

                    exit;
                }
            }

        } catch (Throwable $ex) {

            if ($pdo->inTransaction()) {

                $pdo->rollBack();
            }

            error_log(
                'ClubManager Change Password: ' .
                $ex->getMessage()
            );

            $errors[] =
                'Không thể đổi mật khẩu lúc này. ' .
                'Vui lòng thử lại.';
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

                <h1>Đổi mật khẩu</h1>

                <p>

                    Cập nhật mật khẩu để bảo vệ
                    tài khoản của bạn.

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


        <div class="profile-password-layout">

            <!-- BIỂU MẪU ĐỔI MẬT KHẨU -->

            <section class="card profile-form-section">

                <h3>Thay đổi mật khẩu</h3>

                <p class="profile-form-description">

                    Vui lòng nhập mật khẩu hiện tại
                    và mật khẩu mới.

                </p>

                <form
                    action="doi-mat-khau.php"
                    method="POST"
                    class="profile-password-form"
                >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e(
                            $_SESSION['csrf_token']
                        ) ?>"
                    >


                    <!-- MẬT KHẨU HIỆN TẠI -->

                    <div class="form-group">

                        <label for="mat_khau_hien_tai">

                            Mật khẩu hiện tại *

                        </label>

                        <div class="password-input-group">

                            <input
                                type="password"
                                id="mat_khau_hien_tai"
                                name="mat_khau_hien_tai"
                                autocomplete="current-password"
                                placeholder="Nhập mật khẩu hiện tại"
                                required
                            >

                            <button
                                type="button"
                                class="password-toggle"
                                data-target="mat_khau_hien_tai"
                                aria-label="Hiện mật khẩu hiện tại"
                                aria-pressed="false"
                            >
                                Hiện
                            </button>

                        </div>

                    </div>


                    <!-- MẬT KHẨU MỚI -->

                    <div class="form-group">

                        <label for="mat_khau_moi">

                            Mật khẩu mới *

                        </label>

                        <div class="password-input-group">

                            <input
                                type="password"
                                id="mat_khau_moi"
                                name="mat_khau_moi"
                                minlength="8"
                                maxlength="72"
                                autocomplete="new-password"
                                placeholder="Nhập mật khẩu mới"
                                required
                            >

                            <button
                                type="button"
                                class="password-toggle"
                                data-target="mat_khau_moi"
                                aria-label="Hiện mật khẩu mới"
                                aria-pressed="false"
                            >
                                Hiện
                            </button>

                        </div>

                        <small>

                            Tối thiểu 8 ký tự,
                            không vượt quá 72 byte.

                        </small>

                    </div>


                    <!-- XÁC NHẬN MẬT KHẨU -->

                    <div class="form-group">

                        <label for="xac_nhan_mat_khau">

                            Xác nhận mật khẩu mới *

                        </label>

                        <div class="password-input-group">

                            <input
                                type="password"
                                id="xac_nhan_mat_khau"
                                name="xac_nhan_mat_khau"
                                minlength="8"
                                maxlength="72"
                                autocomplete="new-password"
                                placeholder="Nhập lại mật khẩu mới"
                                required
                            >

                            <button
                                type="button"
                                class="password-toggle"
                                data-target="xac_nhan_mat_khau"
                                aria-label="Hiện mật khẩu xác nhận"
                                aria-pressed="false"
                            >
                                Hiện
                            </button>

                        </div>

                        <small
                            id="password-match-message"
                            aria-live="polite"
                        ></small>

                    </div>


                    <!-- NÚT THAO TÁC -->

                    <div class="profile-form-actions">

                        <button
                            type="submit"
                            class="btn btn-primary"
                        >
                            Đổi mật khẩu
                        </button>

                        <a
                            href="tai-khoan.php"
                            class="btn btn-secondary"
                        >
                            Hủy bỏ
                        </a>

                    </div>

                </form>

            </section>


            <!-- HƯỚNG DẪN BẢO MẬT -->

            <section class="card profile-security-tips">

                <h3>Bảo mật tài khoản</h3>

                <p>

                    Để bảo vệ tài khoản ClubManager,
                    bạn nên lưu ý:

                </p>

                <ul>

                    <li>

                        Sử dụng mật khẩu dài,
                        khó đoán.

                    </li>

                    <li>

                        Không sử dụng ngày sinh
                        hoặc thông tin dễ đoán.

                    </li>

                    <li>

                        Không dùng lại mật khẩu
                        của các website khác.

                    </li>

                    <li>

                        Không chia sẻ mật khẩu
                        cho người khác.

                    </li>

                    <li>

                        Mật khẩu mới phải khác
                        mật khẩu hiện tại.

                    </li>

                </ul>

                <div class="profile-security-notice">

                    Nhập sai mật khẩu hiện tại
                    5 lần trong vòng 15 phút sẽ
                    tạm giới hạn chức năng đổi
                    mật khẩu trong 15 phút.

                </div>

            </section>

        </div>

    </main>

</div>


<!-- ===================================================
     15. JAVASCRIPT
     =================================================== -->

<script>

document.addEventListener('DOMContentLoaded', function () {

    /* Hiện hoặc ẩn mật khẩu */

    document.querySelectorAll(
        '.password-toggle'
    ).forEach(function (button) {

        button.addEventListener('click', function () {

            const input = document.getElementById(
                button.dataset.target
            );

            if (!input) {
                return;
            }

            const isHidden =
                input.type === 'password';

            input.type =
                isHidden ? 'text' : 'password';

            button.textContent =
                isHidden ? 'Ẩn' : 'Hiện';

            button.setAttribute(
                'aria-pressed',
                isHidden ? 'true' : 'false'
            );

            const label = input.labels &&
                input.labels.length > 0
                ? input.labels[0].textContent.trim()
                : 'mật khẩu';

            button.setAttribute(
                'aria-label',
                (isHidden ? 'Ẩn ' : 'Hiện ') + label
            );

        });

    });


    /* Kiểm tra mật khẩu xác nhận */

    const password = document.getElementById(
        'mat_khau_moi'
    );

    const confirmPassword = document.getElementById(
        'xac_nhan_mat_khau'
    );

    const message = document.getElementById(
        'password-match-message'
    );

    function checkPasswordMatch() {

        if (
            password.value === '' ||
            confirmPassword.value === ''
        ) {

            message.textContent = '';

            confirmPassword.setCustomValidity('');

            return;
        }

        if (
            password.value ===
            confirmPassword.value
        ) {

            message.textContent =
                'Mật khẩu xác nhận đã khớp.';

            message.style.color = '#23836b';

            confirmPassword.setCustomValidity('');

        } else {

            message.textContent =
                'Mật khẩu xác nhận chưa khớp.';

            message.style.color = '#dc2626';

            confirmPassword.setCustomValidity(
                'Mật khẩu xác nhận không khớp.'
            );
        }
    }

    password.addEventListener(
        'input',
        checkPasswordMatch
    );

    confirmPassword.addEventListener(
        'input',
        checkPasswordMatch
    );

});

</script>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
