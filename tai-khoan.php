<?php
/*
 * CLUBMANAGER - TÀI KHOẢN CỦA TÔI
 *
 * - Hiển thị thông tin tài khoản.
 * - Hiển thị thông tin cá nhân và học tập.
 * - Hiển thị danh sách CLB đang tham gia.
 * - Chỉ xem được hồ sơ của chính mình.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

$userId = (int) $_SESSION['user_id'];

$pageTitle = 'Tài khoản của tôi - ClubManager';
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

function hienThiThongTin($value)
{
    if (
        $value === null ||
        trim((string) $value) === ''
    ) {
        return 'Chưa cập nhật';
    }

    return (string) $value;
}

function hienThiNgay($value)
{
    if (
        empty($value) ||
        $value === '0000-00-00'
    ) {
        return 'Chưa cập nhật';
    }

    $timestamp = strtotime($value);

    return $timestamp !== false
        ? date('d/m/Y', $timestamp)
        : 'Chưa cập nhật';
}

function hienThiGioiTinh($value)
{
    $danhSach = [
        'nam' => 'Nam',
        'nu' => 'Nữ',
        'khac' => 'Khác',
        'khong_tiet_lo' => 'Không tiết lộ'
    ];

    return $danhSach[$value]
        ?? 'Chưa cập nhật';
}

function hienThiVaiTro($value)
{
    $danhSach = [
        'quan_tri' => 'Quản trị',
        'chu_nhiem' => 'Chủ nhiệm',
        'pho_chu_nhiem' => 'Phó chủ nhiệm',
        'thanh_vien' => 'Thành viên'
    ];

    return $danhSach[$value]
        ?? 'Không xác định';
}

function lopVaiTro($value)
{
    $danhSach = [
        'quan_tri' => 'profile-role-admin',
        'chu_nhiem' => 'profile-role-leader',
        'pho_chu_nhiem' => 'profile-role-deputy',
        'thanh_vien' => 'profile-role-member'
    ];

    return $danhSach[$value]
        ?? 'profile-role-member';
}


/* =====================================================
   2. LẤY THÔNG TIN TÀI KHOẢN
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
        so_dien_thoai,
        trang_thai,
        ngay_tao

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

    $_SESSION = [];
    session_destroy();
    header('Location: dang-nhap.php', true, 303);

    exit;
}


/* =====================================================
   3. LẤY DANH SÁCH CLB ĐANG THAM GIA
   ===================================================== */

$stmt = $pdo->prepare("
    SELECT
        clb.id,
        clb.ten_clb,
        clb.linh_vuc,
        clb.trang_thai,
        tg.vai_tro,
        tg.ngay_tham_gia

    FROM tham_gia_clb tg

    INNER JOIN cau_lac_bo clb
        ON clb.id = tg.cau_lac_bo_id

    WHERE tg.nguoi_dung_id = :user_id
      AND tg.trang_thai = 'hoat_dong'

    ORDER BY
        FIELD(
            tg.vai_tro,
            'quan_tri',
            'chu_nhiem',
            'pho_chu_nhiem',
            'thanh_vien'
        ),
        clb.ten_clb ASC
");

$stmt->execute([
    'user_id' => $userId
]);

$danhSachClb = $stmt->fetchAll();


/* =====================================================
   4. THỐNG KÊ CÂU LẠC BỘ
   ===================================================== */

$tongClb = count($danhSachClb);

$tongClbQuanLy = 0;

$tongClbThanhVien = 0;

foreach ($danhSachClb as $clb) {

    if (in_array(
        $clb['vai_tro'],
        [
            'quan_tri',
            'chu_nhiem',
            'pho_chu_nhiem'
        ],
        true
    )) {

        $tongClbQuanLy++;

    } else {

        $tongClbThanhVien++;
    }
}


/* =====================================================
   5. TẠO AVATAR BẰNG CHỮ CÁI
   ===================================================== */

$hoTen = trim($taiKhoan['ho_ten']);

$avatar = $hoTen !== ''
    ? mb_strtoupper(
        mb_substr($hoTen, 0, 1, 'UTF-8'),
        'UTF-8'
    )
    : 'U';


/* =====================================================
   6. KIỂM TRA MỨC ĐỘ HOÀN THIỆN HỒ SƠ
   ===================================================== */

$cacTruongHoSo = [
    'ho_ten',
    'ma_sinh_vien',
    'gioi_tinh',
    'ngay_sinh',
    'khoa',
    'nganh_hoc',
    'lop',
    'nam_hoc',
    'email',
    'so_dien_thoai'
];

$soTruongDaCapNhat = 0;

foreach ($cacTruongHoSo as $truong) {

    if (
        isset($taiKhoan[$truong]) &&
        trim((string) $taiKhoan[$truong]) !== ''
    ) {

        $soTruongDaCapNhat++;
    }
}

$phanTramHoSo = (int) round(
    $soTruongDaCapNhat
    / count($cacTruongHoSo)
    * 100
);


/* =====================================================
   7. THÔNG BÁO
   ===================================================== */

$successMessages = [
    'cap-nhat' =>
        'Cập nhật thông tin cá nhân thành công.',

    'doi-mat-khau' =>
        'Đổi mật khẩu thành công.'
];

$successKey = $_GET['success'] ?? '';

$success = is_string($successKey)
    ? ($successMessages[$successKey] ?? '')
    : '';


/* =====================================================
   8. HEADER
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

                <h1>Tài khoản của tôi</h1>

                <p>
                    Quản lý thông tin cá nhân,
                    học tập và tài khoản của bạn.
                </p>

            </div>

            <a
                href="index.php"
                class="btn btn-secondary"
            >
                Quay lại trang chủ
            </a>

        </section>


        <!-- THÔNG BÁO THÀNH CÔNG -->

        <?php if ($success !== ''): ?>

            <div class="alert-success" role="status">

                <?= e($success) ?>

            </div>

        <?php endif; ?>


        <!-- TỔNG QUAN HỒ SƠ -->

        <section class="card profile-overview">

            <div class="profile-identity">

                <div class="profile-avatar">

                    <?= e($avatar) ?>

                </div>

                <div class="profile-identity-info">

                    <h2>

                        <?= e($taiKhoan['ho_ten']) ?>

                    </h2>

                    <p>

                        @<?= e(
                            $taiKhoan['ten_dang_nhap']
                        ) ?>

                    </p>

                    <p>

                        <?= e(
                            hienThiThongTin(
                                $taiKhoan['email']
                            )
                        ) ?>

                    </p>

                    <span class="profile-status">

                        Tài khoản đang hoạt động

                    </span>

                </div>

            </div>

            <div class="profile-actions">

                <a
                    href="sua-tai-khoan.php"
                    class="btn btn-primary"
                >
                    Chỉnh sửa hồ sơ
                </a>

                <a
                    href="doi-mat-khau.php"
                    class="btn btn-secondary"
                >
                    Đổi mật khẩu
                </a>

            </div>

        </section>


        <!-- THÔNG TIN HỒ SƠ ĐÃ CẬP NHẬT -->

        <section class="card profile-completion">

            <div class="profile-section-heading">

                <h3>Thông tin hồ sơ đã cập nhật</h3>

                <strong>

                    <?= $phanTramHoSo ?>%

                </strong>

            </div>

            <div
                class="profile-progress"
                role="progressbar"
                aria-label="Thông tin hồ sơ đã cập nhật"
                aria-valuemin="0"
                aria-valuemax="100"
                aria-valuenow="<?= $phanTramHoSo ?>"
            >

                <div
                    class="profile-progress-bar"
                    style="width:<?= $phanTramHoSo ?>%;"
                ></div>

            </div>

            <p>

                Đã cập nhật

                <?= $soTruongDaCapNhat ?>

                / <?= count($cacTruongHoSo) ?>

                trường thông tin cá nhân.

                Bạn có thể để trống thông tin
                không muốn cung cấp.

            </p>

        </section>


        <!-- THỐNG KÊ CÂU LẠC BỘ -->

        <section class="profile-stats">

            <div class="card profile-stat-card">

                <p>Câu lạc bộ đang tham gia</p>

                <h2><?= $tongClb ?></h2>

            </div>

            <div class="card profile-stat-card">

                <p>Câu lạc bộ quản lý</p>

                <h2><?= $tongClbQuanLy ?></h2>

            </div>

            <div class="card profile-stat-card">

                <p>CLB với vai trò thành viên</p>

                <h2><?= $tongClbThanhVien ?></h2>

            </div>

        </section>


        <!-- THÔNG TIN CÁ NHÂN VÀ HỌC TẬP -->

        <div class="profile-information-grid">

            <!-- THÔNG TIN CÁ NHÂN -->

            <section class="card profile-information">

                <h3>Thông tin cá nhân</h3>

                <div class="profile-detail">

                    <span>Họ và tên</span>

                    <strong>

                        <?= e($taiKhoan['ho_ten']) ?>

                    </strong>

                </div>

                <div class="profile-detail">

                    <span>Mã sinh viên</span>

                    <strong>

                        <?= e(hienThiThongTin(
                            $taiKhoan['ma_sinh_vien']
                        )) ?>

                    </strong>

                </div>

                <div class="profile-detail">

                    <span>Giới tính</span>

                    <strong>

                        <?= e(hienThiGioiTinh(
                            $taiKhoan['gioi_tinh']
                        )) ?>

                    </strong>

                </div>

                <div class="profile-detail">

                    <span>Ngày sinh</span>

                    <strong>

                        <?= e(hienThiNgay(
                            $taiKhoan['ngay_sinh']
                        )) ?>

                    </strong>

                </div>

                <div class="profile-detail">

                    <span>Email</span>

                    <strong>

                        <?= e(hienThiThongTin(
                            $taiKhoan['email']
                        )) ?>

                    </strong>

                </div>

                <div class="profile-detail">

                    <span>Số điện thoại</span>

                    <strong>

                        <?= e(hienThiThongTin(
                            $taiKhoan['so_dien_thoai']
                        )) ?>

                    </strong>

                </div>

            </section>


            <!-- THÔNG TIN HỌC TẬP -->

            <section class="card profile-information">

                <h3>Thông tin học tập</h3>

                <div class="profile-detail">

                    <span>Khoa</span>

                    <strong>

                        <?= e(hienThiThongTin(
                            $taiKhoan['khoa']
                        )) ?>

                    </strong>

                </div>

                <div class="profile-detail">

                    <span>Ngành học</span>

                    <strong>

                        <?= e(hienThiThongTin(
                            $taiKhoan['nganh_hoc']
                        )) ?>

                    </strong>

                </div>

                <div class="profile-detail">

                    <span>Lớp</span>

                    <strong>

                        <?= e(hienThiThongTin(
                            $taiKhoan['lop']
                        )) ?>

                    </strong>

                </div>

                <div class="profile-detail">

                    <span>Năm học</span>

                    <strong>

                        <?php
                        if (!empty($taiKhoan['nam_hoc'])):
                        ?>

                            Sinh viên năm
                            <?= (int) $taiKhoan['nam_hoc'] ?>

                        <?php else: ?>

                            Chưa cập nhật

                        <?php endif; ?>

                    </strong>

                </div>

            </section>

        </div>


        <!-- THÔNG TIN TÀI KHOẢN -->

        <section class="card profile-information">

            <h3>Thông tin tài khoản</h3>

            <div class="profile-detail">

                <span>Tên đăng nhập</span>

                <strong>

                    <?= e($taiKhoan['ten_dang_nhap']) ?>

                </strong>

            </div>

            <div class="profile-detail">

                <span>Trạng thái</span>

                <strong class="profile-status">

                    Đang hoạt động

                </strong>

            </div>

            <div class="profile-detail">

                <span>Ngày tạo tài khoản</span>

                <strong>

                    <?= e(hienThiNgay(
                        $taiKhoan['ngay_tao']
                    )) ?>

                </strong>

            </div>

            <div class="profile-detail">

                <span>Mật khẩu</span>

                <a
                    href="doi-mat-khau.php"
                    class="btn btn-secondary"
                >
                    Đổi mật khẩu
                </a>

            </div>

        </section>


        <!-- DANH SÁCH CÂU LẠC BỘ -->

        <section class="card profile-clubs">

            <h3>Câu lạc bộ của tôi</h3>

            <p>

                Danh sách câu lạc bộ và vai trò
                của bạn tại từng câu lạc bộ.

            </p>

            <?php if (empty($danhSachClb)): ?>

                <div class="profile-empty">

                    Bạn chưa tham gia câu lạc bộ nào.

                </div>

            <?php else: ?>

                <div class="profile-table-wrapper">

                    <table class="profile-table">

                        <thead>

                            <tr>

                                <th>STT</th>

                                <th>Tên câu lạc bộ</th>

                                <th>Lĩnh vực</th>

                                <th>Vai trò</th>

                                <th>Ngày tham gia</th>

                                <th>Trạng thái CLB</th>

                                <th>Thao tác</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php
                            foreach (
                                $danhSachClb as $index => $clb
                            ):
                            ?>

                                <tr>

                                    <td>

                                        <?= $index + 1 ?>

                                    </td>

                                    <td>

                                        <strong>

                                            <?= e(
                                                $clb['ten_clb']
                                            ) ?>

                                        </strong>

                                    </td>

                                    <td>

                                        <?= e(hienThiThongTin(
                                            $clb['linh_vuc']
                                        )) ?>

                                    </td>

                                    <td>

                                        <span class="
                                            profile-role
                                            <?= e(lopVaiTro(
                                                $clb['vai_tro']
                                            )) ?>
                                        ">

                                            <?= e(hienThiVaiTro(
                                                $clb['vai_tro']
                                            )) ?>

                                        </span>

                                    </td>

                                    <td>

                                        <?= e(hienThiNgay(
                                            $clb['ngay_tham_gia']
                                        )) ?>

                                    </td>

                                    <td>

                                        <?php if (
                                            $clb['trang_thai']
                                            === 'hoat_dong'
                                        ): ?>

                                            <span
                                                class="profile-status"
                                            >

                                                Hoạt động

                                            </span>

                                        <?php else: ?>

                                            <span
                                                class="profile-inactive"
                                            >

                                                Tạm dừng

                                            </span>

                                        <?php endif; ?>

                                    </td>

                                    <td>

                                        <a
                                            href="chi-tiet-clb.php?id=<?= (int) $clb['id'] ?>"
                                            class="btn btn-secondary"
                                        >

                                            Chi tiết

                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </section>

    </main>

</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
