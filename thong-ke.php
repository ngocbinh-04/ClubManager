<?php
require_once __DIR__ . '/includes/quan-ly-auth.php';
require_once __DIR__ . '/config/database.php';

$userId = (int) $_SESSION['user_id'];

$pageTitle = 'Thống kê và báo cáo';
$activePage = 'thong-ke';

/* =====================================================
   1. HÀM HỖ TRỢ
   ===================================================== */

function e($value) {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function tien($value) {
    return number_format(
        (float)$value,
        0,
        ',',
        '.'
    ) . ' đ';
}

function hienThiVaiTroThongKe($role) {

    $roles = [
        'quan_tri' => 'Quản trị',
        'chu_nhiem' => 'Chủ nhiệm',
        'pho_chu_nhiem' => 'Phó chủ nhiệm',
        'thanh_vien' => 'Thành viên'
    ];

    return $roles[$role] ?? 'Không xác định';
}

/* =====================================================
   2. LẤY DANH SÁCH CLB CÓ QUYỀN XEM THỐNG KÊ
   ===================================================== */

$stmtClb = $pdo->prepare("
    SELECT
        clb.id,
        clb.ten_clb,
        tg.vai_tro

    FROM cau_lac_bo clb

    INNER JOIN tham_gia_clb tg
        ON clb.id = tg.cau_lac_bo_id

    WHERE tg.nguoi_dung_id = :user_id
      AND tg.trang_thai = 'hoat_dong'
      AND tg.vai_tro IN (
          'quan_tri',
          'chu_nhiem',
          'pho_chu_nhiem'
      )

    ORDER BY clb.ten_clb ASC
");

$stmtClb->execute([
    'user_id' => $userId
]);

$danhSachClb = $stmtClb->fetchAll();

if (empty($danhSachClb)) {

    http_response_code(403);

    exit('Bạn không có quyền xem thống kê.');
}

/* =====================================================
   3. XÁC ĐỊNH CLB ĐANG CHỌN
   ===================================================== */

if (isset($_GET['clb_id'])) {

    $clbId = filter_input(
        INPUT_GET,
        'clb_id',
        FILTER_VALIDATE_INT
    );

    if (!$clbId || $clbId <= 0) {

        http_response_code(400);

        exit('Mã câu lạc bộ không hợp lệ.');
    }

} else {

    $clbId = (int)$danhSachClb[0]['id'];
}

/* =====================================================
   4. KIỂM TRA QUYỀN TẠI CLB ĐANG CHỌN
   ===================================================== */

$stmtCheck = $pdo->prepare("
    SELECT
        clb.id,
        clb.ten_clb,
        tg.vai_tro

    FROM cau_lac_bo clb

    INNER JOIN tham_gia_clb tg
        ON clb.id = tg.cau_lac_bo_id

    WHERE clb.id = :clb_id
      AND tg.nguoi_dung_id = :user_id
      AND tg.trang_thai = 'hoat_dong'
      AND tg.vai_tro IN (
          'quan_tri',
          'chu_nhiem',
          'pho_chu_nhiem'
      )

    LIMIT 1
");

$stmtCheck->execute([
    'clb_id' => $clbId,
    'user_id' => $userId
]);

$clbHienTai = $stmtCheck->fetch();

if (!$clbHienTai) {

    http_response_code(403);

    exit('Bạn không có quyền xem thống kê câu lạc bộ này.');
}

$vaiTroClb = $clbHienTai['vai_tro'];

/*
 * Quản trị và chủ nhiệm:
 * - Xem toàn bộ thống kê.
 * - Xuất báo cáo CSV.
 *
 * Phó chủ nhiệm:
 * - Xem thống kê.
 * - Không được xuất báo cáo CSV.
 */

$quyenThongKe = [
    'xem_thong_ke' => true,

    'xem_tai_chinh' => in_array(
        $vaiTroClb,
        [
            'quan_tri',
            'chu_nhiem',
            'pho_chu_nhiem'
        ],
        true
    ),

    'xuat_bao_cao' => in_array(
        $vaiTroClb,
        [
            'quan_tri',
            'chu_nhiem'
        ],
        true
    )
];

/* =====================================================
   5. KHỞI TẠO DỮ LIỆU
   ===================================================== */

$tongThanhVien = 0;
$tongSuKien = 0;

$tongThu = 0;
$tongChi = 0;
$soDu = 0;

$tongLuotDiemDanh = 0;
$coMat = 0;
$vang = 0;
$tyLeCoMat = 0;

$thongKeThang = [];

/* =====================================================
   6. THỐNG KÊ THÀNH VIÊN
   ===================================================== */

$stmt = $pdo->prepare("
    SELECT COUNT(*)

    FROM tham_gia_clb

    WHERE cau_lac_bo_id = :clb_id
      AND trang_thai = 'hoat_dong'
");

$stmt->execute([
    'clb_id' => $clbId
]);

$tongThanhVien = (int)$stmt->fetchColumn();

/* =====================================================
   7. THỐNG KÊ SỰ KIỆN
   ===================================================== */

$stmt = $pdo->prepare("
    SELECT COUNT(*)

    FROM su_kien

    WHERE cau_lac_bo_id = :clb_id
");

$stmt->execute([
    'clb_id' => $clbId
]);

$tongSuKien = (int)$stmt->fetchColumn();

/* =====================================================
   8. THỐNG KÊ TÀI CHÍNH
   ===================================================== */

if ($quyenThongKe['xem_tai_chinh']) {

    $stmt = $pdo->prepare("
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
            ) AS tong_chi,

            COALESCE(
                SUM(
                    CASE
                        WHEN loai = 'thu'
                        THEN so_tien

                        WHEN loai = 'chi'
                        THEN -so_tien

                        ELSE 0
                    END
                ),
                0
            ) AS so_du

        FROM thu_chi

        WHERE cau_lac_bo_id = :clb_id
    ");

    $stmt->execute([
        'clb_id' => $clbId
    ]);

    $taiChinh = $stmt->fetch();

    $tongThu = (float)($taiChinh['tong_thu'] ?? 0);

    $tongChi = (float)($taiChinh['tong_chi'] ?? 0);

    $soDu = (float)($taiChinh['so_du'] ?? 0);
}

/* =====================================================
   9. THỐNG KÊ ĐIỂM DANH
   ===================================================== */

$stmt = $pdo->prepare("
    SELECT

        COUNT(dd.id) AS tong,

        COALESCE(
            SUM(
                CASE
                    WHEN dd.trang_thai = 'co_mat'
                    THEN 1
                    ELSE 0
                END
            ),
            0
        ) AS co_mat,

        COALESCE(
            SUM(
                CASE
                    WHEN dd.trang_thai = 'vang'
                    THEN 1
                    ELSE 0
                END
            ),
            0
        ) AS vang

    FROM diem_danh dd

    INNER JOIN su_kien sk
        ON sk.id = dd.su_kien_id

    WHERE sk.cau_lac_bo_id = :clb_id
");

$stmt->execute([
    'clb_id' => $clbId
]);

$diemDanh = $stmt->fetch();

$tongLuotDiemDanh = (int)($diemDanh['tong'] ?? 0);

$coMat = (int)($diemDanh['co_mat'] ?? 0);

$vang = (int)($diemDanh['vang'] ?? 0);

if ($tongLuotDiemDanh > 0) {

    $tyLeCoMat = round(
        $coMat / $tongLuotDiemDanh * 100,
        1
    );
}

/* =====================================================
   10. THỐNG KÊ THU - CHI THEO THÁNG
   ===================================================== */

if ($quyenThongKe['xem_tai_chinh']) {

    $stmt = $pdo->prepare("
        SELECT

            DATE_FORMAT(
                ngay_giao_dich,
                '%Y-%m'
            ) AS thang,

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
            ) AS tong_chi,

            COALESCE(
                SUM(
                    CASE
                        WHEN loai = 'thu'
                        THEN so_tien

                        WHEN loai = 'chi'
                        THEN -so_tien

                        ELSE 0
                    END
                ),
                0
            ) AS chenh_lech

        FROM thu_chi

        WHERE cau_lac_bo_id = :clb_id

        GROUP BY DATE_FORMAT(
            ngay_giao_dich,
            '%Y-%m'
        )

        ORDER BY thang DESC
    ");

    $stmt->execute([
        'clb_id' => $clbId
    ]);

    $thongKeThang = $stmt->fetchAll();
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="app-layout">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <!-- TIÊU ĐỀ TRANG -->

        <section class="page-header">

            <div>

                <h1>Thống kê và báo cáo</h1>

                <p>
                    Theo dõi tình hình hoạt động và tài chính
                    của câu lạc bộ.
                </p>

            </div>

            <?php if ($quyenThongKe['xuat_bao_cao']): ?>

                <a
                    class="btn btn-primary"
                    href="xuat-bao-cao.php?clb_id=<?= $clbId ?>"
                >
                    Xuất báo cáo Excel (.xlsx)
                </a>

            <?php endif; ?>

        </section>

        <!-- CHỌN CÂU LẠC BỘ -->

        <div class="card">

            <form
                method="GET"
                action="thong-ke.php"
            >

                <div class="form-group">

                    <label for="clb_id">
                        Chọn câu lạc bộ
                    </label>

                    <select
                        name="clb_id"
                        id="clb_id"
                    >

                        <?php foreach ($danhSachClb as $clb): ?>

                            <option

                                value="<?= (int)$clb['id'] ?>"

                                <?= $clbId === (int)$clb['id']
                                    ? 'selected'
                                    : '' ?>

                            >

                                <?= e($clb['ten_clb']) ?>

                                -

                                <?= e(
                                    hienThiVaiTroThongKe(
                                        $clb['vai_tro']
                                    )
                                ) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <button
                    type="submit"
                    class="btn btn-primary"
                >
                    Xem thống kê
                </button>

            </form>

        </div>

        <!-- TỔNG QUAN -->

        <section class="content-section">

            <div class="section-header">

                <div>

                    <h2>

                        <?= e($clbHienTai['ten_clb']) ?>

                    </h2>

                    <p>
                        Thống kê toàn bộ dữ liệu hiện có.
                    </p>

                    <p>
                        Vai trò của bạn:

                        <span class="badge">

                            <?= e(
                                hienThiVaiTroThongKe(
                                    $vaiTroClb
                                )
                            ) ?>

                        </span>
                    </p>

                    <?php if (
                        !$quyenThongKe['xuat_bao_cao']
                    ): ?>

                        <p style="color:#6d7f79;">
                            Bạn có quyền xem thống kê
                            nhưng không có quyền xuất báo cáo.
                        </p>

                    <?php endif; ?>

                </div>

            </div>

            <div class="dashboard-cards">

                <div class="stat-card">

                    <h3><?= $tongThanhVien ?></h3>

                    <p>Thành viên hoạt động</p>

                </div>

                <div class="stat-card">

                    <h3><?= $tongSuKien ?></h3>

                    <p>Tổng sự kiện</p>

                </div>

                <div class="stat-card">

                    <h3><?= $tyLeCoMat ?>%</h3>

                    <p>
                        Tỷ lệ có mặt trong lượt đã điểm danh
                    </p>

                </div>

                <?php if (
                    $quyenThongKe['xem_tai_chinh']
                ): ?>

                    <div class="stat-card">

                        <h3><?= tien($soDu) ?></h3>

                        <p>Số dư quỹ</p>

                    </div>

                <?php endif; ?>

            </div>

        </section>

        <!-- THỐNG KÊ TÀI CHÍNH -->

        <?php if (
            $quyenThongKe['xem_tai_chinh']
        ): ?>

            <section class="content-section">

                <div class="section-header">

                    <h2>Thống kê tài chính</h2>

                </div>

                <div class="dashboard-cards">

                    <div class="stat-card">

                        <h3><?= tien($tongThu) ?></h3>

                        <p>Tổng thu</p>

                    </div>

                    <div class="stat-card">

                        <h3><?= tien($tongChi) ?></h3>

                        <p>Tổng chi</p>

                    </div>

                    <div class="stat-card">

                        <h3><?= tien($soDu) ?></h3>

                        <p>Số dư còn lại</p>

                    </div>

                </div>

            </section>

        <?php endif; ?>

        <!-- THỐNG KÊ ĐIỂM DANH -->

        <section class="content-section">

            <div class="section-header">

                <h2>Thống kê điểm danh</h2>

            </div>

            <div class="dashboard-cards">

                <div class="stat-card">

                    <h3><?= $tongLuotDiemDanh ?></h3>

                    <p>Tổng lượt đã điểm danh</p>

                </div>

                <div class="stat-card">

                    <h3><?= $coMat ?></h3>

                    <p>Lượt có mặt</p>

                </div>

                <div class="stat-card">

                    <h3><?= $vang ?></h3>

                    <p>Lượt vắng</p>

                </div>

            </div>

            <p style="color:#6d7f79;">

                Tỷ lệ có mặt được tính trên các lượt đã
                được điểm danh; không bao gồm những người
                chưa được ghi nhận trạng thái.

            </p>

        </section>

        <!-- THỐNG KÊ THU - CHI THEO THÁNG -->

        <?php if (
            $quyenThongKe['xem_tai_chinh']
        ): ?>

            <section class="content-section">

                <div class="section-header">

                    <h2>Thu – Chi theo tháng</h2>

                </div>

                <?php if ($thongKeThang): ?>

                    <div class="table-wrapper">

                        <table>

                            <thead>

                                <tr>

                                    <th>Tháng</th>

                                    <th>Tổng thu</th>

                                    <th>Tổng chi</th>

                                    <th>Chênh lệch tháng</th>

                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach (
                                    $thongKeThang as $thang
                                ): ?>

                                    <tr>

                                        <td>

                                            <?= e(
                                                $thang['thang']
                                            ) ?>

                                        </td>

                                        <td>

                                            <?= tien(
                                                $thang['tong_thu']
                                            ) ?>

                                        </td>

                                        <td>

                                            <?= tien(
                                                $thang['tong_chi']
                                            ) ?>

                                        </td>

                                        <td>

                                            <?= tien(
                                                $thang['chenh_lech']
                                            ) ?>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php else: ?>

                    <div class="empty-state">

                        <p>
                            Chưa có giao dịch để thống kê.
                        </p>

                    </div>

                <?php endif; ?>

            </section>

        <?php endif; ?>

        <!-- XUẤT BÁO CÁO -->

        <?php if (
            $quyenThongKe['xuat_bao_cao']
        ): ?>

            <section class="content-section">

                <div class="card">

                    <h2>Xuất báo cáo</h2>

                    <p>

                        Báo cáo CSV gồm thông tin tổng quan,
                        kết quả điểm danh, thu chi theo tháng
                        và danh sách các giao dịch.

                    </p>

                    <a
                        href="xuat-bao-cao.php?clb_id=<?= $clbId ?>"
                        class="btn btn-primary"
                    >
                        Tải báo cáo CSV
                    </a>

                </div>

            </section>

        <?php endif; ?>

    </main>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
