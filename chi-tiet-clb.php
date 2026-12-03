
<?php

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

$userId = (int) $_SESSION['user_id'];
$clbId = (int) ($_GET['id'] ?? 0);

if ($clbId <= 0) {
    header('Location: index.php');
    exit;
}

/* =====================================================
   1. LẤY THÔNG TIN CLB VÀ VAI TRÒ NGƯỜI DÙNG
   ===================================================== */

$sqlClb = "
    SELECT
        clb.*,
        tg.vai_tro AS vai_tro_tham_gia
    FROM cau_lac_bo clb

    INNER JOIN tham_gia_clb tg
        ON clb.id = tg.cau_lac_bo_id

    WHERE clb.id = :clb_id
      AND tg.nguoi_dung_id = :user_id
      AND tg.trang_thai = 'hoat_dong'

    LIMIT 1
";

$stmtClb = $pdo->prepare($sqlClb);

$stmtClb->execute([
    'clb_id' => $clbId,
    'user_id' => $userId
]);

$clb = $stmtClb->fetch();

if (!$clb) {
    header('Location: index.php');
    exit;
}

/* =====================================================
   2. PHÂN QUYỀN TRONG CÂU LẠC BỘ
   ===================================================== */

$vaiTro = $clb['vai_tro_tham_gia'];

$laQuanTri = $vaiTro === 'quan_tri';
$laChuNhiem = $vaiTro === 'chu_nhiem';
$laPhoChuNhiem = $vaiTro === 'pho_chu_nhiem';

$laQuanLy =
    $laQuanTri || $laChuNhiem || $laPhoChuNhiem;

$coQuyenSuaClb =
    $laQuanTri || $laChuNhiem;

$coQuyenQuanLyThanhVien =
    $laQuanTri || $laChuNhiem;

$coQuyenQuanLySuKien =
    $laQuanTri || $laChuNhiem || $laPhoChuNhiem;

$coQuyenDiemDanh =
    $laQuanTri || $laChuNhiem || $laPhoChuNhiem;

$coQuyenThuChi =
    $laQuanTri || $laChuNhiem;

$coQuyenThongKe =
    $laQuanTri || $laChuNhiem || $laPhoChuNhiem;

/* Lưu quyền riêng của CLB hiện tại */
$quyenClb = [
    'sua_clb' => $coQuyenSuaClb,
    'thanh_vien' => $coQuyenQuanLyThanhVien,
    'su_kien' => $coQuyenQuanLySuKien,
    'diem_danh' => $coQuyenDiemDanh,
    'thu_chi' => $coQuyenThuChi,
    'thong_ke' => $coQuyenThongKe
];

$danhSachVaiTro = [
    'quan_tri' => 'Quản trị',
    'chu_nhiem' => 'Chủ nhiệm',
    'pho_chu_nhiem' => 'Phó chủ nhiệm',
    'thanh_vien' => 'Thành viên'
];

$tenVaiTro = $danhSachVaiTro[$vaiTro] ?? 'Thành viên';

function e($value) {
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

/* =====================================================
   3. ĐẾM THÀNH VIÊN HOẠT ĐỘNG
   ===================================================== */

$sqlThanhVien = "
    SELECT COUNT(*)
    FROM tham_gia_clb
    WHERE cau_lac_bo_id = :clb_id
      AND trang_thai = 'hoat_dong'
";

$stmtThanhVien = $pdo->prepare($sqlThanhVien);

$stmtThanhVien->execute([
    'clb_id' => $clbId
]);

$tongThanhVien = (int) $stmtThanhVien->fetchColumn();

/* =====================================================
   4. ĐẾM SỰ KIỆN
   ===================================================== */

$sqlSuKienCount = "
    SELECT COUNT(*)
    FROM su_kien
    WHERE cau_lac_bo_id = :clb_id
";

$stmtSuKienCount = $pdo->prepare($sqlSuKienCount);

$stmtSuKienCount->execute([
    'clb_id' => $clbId
]);

$tongSuKien = (int) $stmtSuKienCount->fetchColumn();

/* =====================================================
   5. THỐNG KÊ THU - CHI
   ===================================================== */

$tongThu = 0;
$tongChi = 0;
$soDu = 0;

if ($quyenClb['thong_ke']) {

    $sqlTaiChinh = "
        SELECT
            COALESCE(
                SUM(
                    CASE
                        WHEN loai = 'thu'
                        THEN so_tien
                        ELSE 0
                    END
                ),
                0
            ) AS tong_thu,

            COALESCE(
                SUM(
                    CASE
                        WHEN loai = 'chi'
                        THEN so_tien
                        ELSE 0
                    END
                ),
                0
            ) AS tong_chi

        FROM thu_chi

        WHERE cau_lac_bo_id = :clb_id
    ";

    $stmtTaiChinh = $pdo->prepare($sqlTaiChinh);

    $stmtTaiChinh->execute([
        'clb_id' => $clbId
    ]);

    $taiChinh = $stmtTaiChinh->fetch();

    $tongThu = (float) ($taiChinh['tong_thu'] ?? 0);
    $tongChi = (float) ($taiChinh['tong_chi'] ?? 0);

    $soDu = $tongThu - $tongChi;
}

/* =====================================================
   6. LẤY 5 SỰ KIỆN GẦN NHẤT
   ===================================================== */

$sqlSuKien = "
    SELECT *
    FROM su_kien

    WHERE cau_lac_bo_id = :clb_id

    ORDER BY
        ngay_to_chuc DESC,
        gio_bat_dau DESC

    LIMIT 5
";

$stmtSuKien = $pdo->prepare($sqlSuKien);

$stmtSuKien->execute([
    'clb_id' => $clbId
]);

$danhSachSuKien = $stmtSuKien->fetchAll();

/* =====================================================
   7. THÔNG TIN TRANG
   ===================================================== */

$pageTitle = 'Chi tiết câu lạc bộ';
$activePage = $laQuanLy ? 'clb-quan-tri' : '';

?>

<?php require_once __DIR__ . '/includes/header.php'; ?>

<div class="app-layout">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <!-- HEADER -->

        <section class="page-header">

            <div>

                <h1>
                    <?= e($clb['ten_clb']) ?>
                </h1>

                <p>
                    <?= e($clb['linh_vuc']) ?>
                </p>

            </div>

            <?php if ($quyenClb['sua_clb']): ?>

                <a
                    href="sua-clb.php?id=<?= $clbId ?>"
                    class="btn btn-primary"
                >
                    Sửa câu lạc bộ
                </a>

            <?php endif; ?>

        </section>

        <!-- THÔNG TIN CLB -->

        <section class="content-section">

            <div class="card">

                <h2>Thông tin câu lạc bộ</h2>

                <p>
                    <strong>Mô tả:</strong>
                    <?= e($clb['mo_ta']) ?>
                </p>

                <p>
                    <strong>Lĩnh vực:</strong>
                    <?= e($clb['linh_vuc']) ?>
                </p>

                <p>
                    <strong>Ngày thành lập:</strong>

                    <?php if (!empty($clb['ngay_thanh_lap'])): ?>

                        <?= e($clb['ngay_thanh_lap']) ?>

                    <?php else: ?>

                        Chưa cập nhật

                    <?php endif; ?>

                </p>

                <p>
                    <strong>Trạng thái:</strong>

                    <?php if ($clb['trang_thai'] === 'hoat_dong'): ?>

                        <span class="badge badge-success">
                            Hoạt động
                        </span>

                    <?php else: ?>

                        <span class="badge badge-warning">
                            Tạm dừng
                        </span>

                    <?php endif; ?>

                </p>

                <p>
                    <strong>Vai trò của bạn:</strong>

                    <span class="badge">
                        <?= e($tenVaiTro) ?>
                    </span>
                </p>

            </div>

        </section>

        <!-- THỐNG KÊ NHANH -->

        <section class="content-section">

            <div class="section-header">
                <h2>Tổng quan</h2>
            </div>

            <div class="dashboard-cards">

                <div class="stat-card">

                    <h3><?= $tongThanhVien ?></h3>

                    <p>Thành viên hoạt động</p>

                </div>

                <div class="stat-card">

                    <h3><?= $tongSuKien ?></h3>

                    <p>Sự kiện</p>

                </div>

                <?php if ($quyenClb['thong_ke']): ?>

                    <div class="stat-card">

                        <h3>
                            <?= number_format(
                                $tongThu,
                                0,
                                ',',
                                '.'
                            ) ?> đ
                        </h3>

                        <p>Tổng thu</p>

                    </div>

                    <div class="stat-card">

                        <h3>
                            <?= number_format(
                                $soDu,
                                0,
                                ',',
                                '.'
                            ) ?> đ
                        </h3>

                        <p>Số dư</p>

                    </div>

                <?php endif; ?>

            </div>

        </section>

        <!-- CHỨC NĂNG QUẢN LÝ -->

        <?php if ($laQuanLy): ?>

            <section class="content-section">

                <div class="section-header">

                    <h2>Quản lý câu lạc bộ</h2>

                </div>

                <div class="card-grid">

                    <?php if ($quyenClb['thanh_vien']): ?>

                        <div class="card">

                            <h3>Thành viên</h3>

                            <p>
                                Quản lý thành viên và vai trò
                                trong câu lạc bộ.
                            </p>

                            <a
                                href="thanh-vien.php?clb_id=<?= $clbId ?>"
                                class="btn btn-primary"
                            >
                                Quản lý thành viên
                            </a>

                        </div>

                    <?php endif; ?>

                    <?php if ($quyenClb['su_kien']): ?>

                        <div class="card">

                            <h3>Sự kiện</h3>

                            <p>
                                Thêm, sửa và quản lý các sự kiện.
                            </p>

                            <a
                                href="su-kien.php?clb_id=<?= $clbId ?>"
                                class="btn btn-primary"
                            >
                                Quản lý sự kiện
                            </a>

                        </div>

                    <?php endif; ?>

                    <?php if ($quyenClb['diem_danh']): ?>

                        <div class="card">

                            <h3>Điểm danh</h3>

                            <p>
                                Điểm danh thành viên theo từng sự kiện.
                            </p>

                            <a
                                href="diem-danh.php?clb_id=<?= $clbId ?>"
                                class="btn btn-primary"
                            >
                                Điểm danh
                            </a>

                        </div>

                    <?php endif; ?>

                    <?php if ($quyenClb['thu_chi']): ?>

                        <div class="card">

                            <h3>Thu - Chi</h3>

                            <p>
                                Quản lý tài chính của câu lạc bộ.
                            </p>

                            <a
                                href="thu-chi.php?clb_id=<?= $clbId ?>"
                                class="btn btn-primary"
                            >
                                Quản lý Thu - Chi
                            </a>

                        </div>

                    <?php endif; ?>

                    <?php if ($quyenClb['thong_ke']): ?>

                        <div class="card">

                            <h3>Thống kê</h3>

                            <p>
                                Xem số liệu tổng hợp của câu lạc bộ.
                            </p>

                            <a
                                href="thong-ke.php?clb_id=<?= $clbId ?>"
                                class="btn btn-primary"
                            >
                                Xem thống kê
                            </a>

                        </div>

                    <?php endif; ?>

                </div>

            </section>

        <?php endif; ?>

        <!-- SỰ KIỆN GẦN ĐÂY -->

        <section class="content-section">

            <div class="section-header">

                <div>

                    <h2>Sự kiện gần đây</h2>

                    <p>
                        Các hoạt động của câu lạc bộ.
                    </p>

                </div>

                <a
                    href="su-kien.php?clb_id=<?= $clbId ?>"
                    class="btn"
                >
                    Xem tất cả
                </a>

            </div>

            <?php if (!empty($danhSachSuKien)): ?>

                <div class="table-wrapper">

                    <table>

                        <thead>

                            <tr>

                                <th>Tên sự kiện</th>
                                <th>Ngày tổ chức</th>
                                <th>Địa điểm</th>
                                <th>Trạng thái</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($danhSachSuKien as $sk): ?>

                                <tr>

                                    <td>
                                        <?= e($sk['ten_su_kien']) ?>
                                    </td>

                                    <td>
                                        <?= e($sk['ngay_to_chuc']) ?>
                                    </td>

                                    <td>
                                        <?= e($sk['dia_diem']) ?>
                                    </td>

                                    <td>

                                        <?php if ($sk['trang_thai'] === 'sap_dien_ra'): ?>

                                            <span class="badge badge-warning">
                                                Sắp diễn ra
                                            </span>

                                        <?php elseif ($sk['trang_thai'] === 'dang_dien_ra'): ?>

                                            <span class="badge badge-success">
                                                Đang diễn ra
                                            </span>

                                        <?php elseif ($sk['trang_thai'] === 'da_ket_thuc'): ?>

                                            <span class="badge">
                                                Đã kết thúc
                                            </span>

                                        <?php elseif ($sk['trang_thai'] === 'da_huy'): ?>

                                            <span class="badge badge-warning">
                                                Đã hủy
                                            </span>

                                        <?php else: ?>

                                            <span class="badge">
                                                Chưa xác định
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <div class="empty-state">

                    <p>
                        Câu lạc bộ chưa có sự kiện nào.
                    </p>

                </div>

            <?php endif; ?>

        </section>

        <!-- TÀI CHÍNH -->

        <?php if ($quyenClb['thong_ke']): ?>

            <section class="content-section">

                <div class="section-header">

                    <h2>Tài chính</h2>

                </div>

                <div class="dashboard-cards">

                    <div class="stat-card">

                        <h3>
                            <?= number_format(
                                $tongThu,
                                0,
                                ',',
                                '.'
                            ) ?> đ
                        </h3>

                        <p>Tổng thu</p>

                    </div>

                    <div class="stat-card">

                        <h3>
                            <?= number_format(
                                $tongChi,
                                0,
                                ',',
                                '.'
                            ) ?> đ
                        </h3>

                        <p>Tổng chi</p>

                    </div>

                    <div class="stat-card">

                        <h3>
                            <?= number_format(
                                $soDu,
                                0,
                                ',',
                                '.'
                            ) ?> đ
                        </h3>

                        <p>Số dư</p>

                    </div>

                </div>

            </section>

        <?php endif; ?>

        <!-- QUAY LẠI -->

        <section class="content-section">

            <a
                href="index.php"
                class="btn"
            >
                ← Quay lại trang chủ
            </a>

        </section>

    </main>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
