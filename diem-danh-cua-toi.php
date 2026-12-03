
<?php
/*
 * CLUBMANAGER - ĐIỂM DANH CỦA TÔI
 *
 * Người dùng chỉ được xem lịch sử điểm danh
 * của chính mình tại các CLB đang tham gia.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/trang-thai-su-kien.php';

$userId = (int) $_SESSION['user_id'];

$pageTitle = 'Điểm danh của tôi - ClubManager';
$activePage = 'diem-danh-cua-toi';

/* =====================================================
   1. HÀM HỖ TRỢ
   ===================================================== */

function e($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function hienThiNgay($ngay)
{
    if (empty($ngay)) {
        return 'Chưa cập nhật';
    }

    $timestamp = strtotime($ngay);

    return $timestamp !== false
        ? date('d/m/Y', $timestamp)
        : $ngay;
}

function hienThiVaiTroCaNhan($role)
{
    $roles = [
        'quan_tri' => 'Quản trị',
        'chu_nhiem' => 'Chủ nhiệm',
        'pho_chu_nhiem' => 'Phó chủ nhiệm',
        'thanh_vien' => 'Thành viên'
    ];

    return $roles[$role] ?? 'Không xác định';
}

/* =====================================================
   2. DANH SÁCH CLB CỦA NGƯỜI ĐĂNG NHẬP
   ===================================================== */

$stmtClb = $pdo->prepare("
    SELECT
        clb.id,
        clb.ten_clb,
        clb.linh_vuc,
        tg.vai_tro,
        tg.ngay_tham_gia

    FROM cau_lac_bo clb

    INNER JOIN tham_gia_clb tg
        ON clb.id = tg.cau_lac_bo_id

    WHERE tg.nguoi_dung_id = :user_id
      AND tg.trang_thai = 'hoat_dong'

    ORDER BY clb.ten_clb ASC
");

$stmtClb->execute([
    'user_id' => $userId
]);

$danhSachClb = $stmtClb->fetchAll();

/* =====================================================
   3. XÁC ĐỊNH CLB ĐƯỢC CHỌN
   ===================================================== */

$clbId = 0;
$clbHienTai = null;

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

} elseif (!empty($danhSachClb)) {

    $clbId = (int)$danhSachClb[0]['id'];
}

/* =====================================================
   4. KIỂM TRA QUYỀN TẠI CLB ĐANG CHỌN
   ===================================================== */

if ($clbId > 0) {

    $stmtCheck = $pdo->prepare("
        SELECT
            clb.id,
            clb.ten_clb,
            clb.linh_vuc,
            tg.vai_tro,
            tg.ngay_tham_gia

        FROM cau_lac_bo clb

        INNER JOIN tham_gia_clb tg
            ON clb.id = tg.cau_lac_bo_id

        WHERE clb.id = :clb_id
          AND tg.nguoi_dung_id = :user_id
          AND tg.trang_thai = 'hoat_dong'

        LIMIT 1
    ");

    $stmtCheck->execute([
        'clb_id' => $clbId,
        'user_id' => $userId
    ]);

    $clbHienTai = $stmtCheck->fetch();

    if (!$clbHienTai) {

        http_response_code(403);

        exit(
            'Bạn không có quyền xem điểm danh ' .
            'của câu lạc bộ này.'
        );
    }
}

/* =====================================================
   5. TỰ ĐỘNG CẬP NHẬT TRẠNG THÁI SỰ KIỆN
   ===================================================== */

if ($clbHienTai) {

    try {

        capNhatTrangThaiSuKien(
            $pdo,
            $clbId
        );

    } catch (Throwable $ex) {

        error_log($ex->getMessage());

        http_response_code(500);

        exit('Không thể cập nhật trạng thái sự kiện.');
    }
}

/* =====================================================
   6. LẤY LỊCH SỬ ĐIỂM DANH CÁ NHÂN
   ===================================================== */

$danhSachDiemDanh = [];

if ($clbHienTai) {

    /*
     * Chỉ lấy sự kiện tổ chức từ ngày người dùng
     * tham gia CLB trở đi.
     *
     * Chỉ lấy dữ liệu điểm danh của chính
     * tài khoản đang đăng nhập.
     */

    $stmtDiemDanh = $pdo->prepare("
        SELECT
            sk.id AS su_kien_id,
            sk.ten_su_kien,
            sk.ngay_to_chuc,
            sk.gio_bat_dau,
            sk.gio_ket_thuc,
            sk.dia_diem,

            sk.trang_thai AS trang_thai_su_kien,

            dd.trang_thai AS trang_thai_diem_danh,
            dd.ghi_chu,
            dd.thoi_gian_cap_nhat

        FROM su_kien sk

        INNER JOIN tham_gia_clb tg
            ON tg.cau_lac_bo_id = sk.cau_lac_bo_id
           AND tg.nguoi_dung_id = :user_id
           AND tg.trang_thai = 'hoat_dong'

        LEFT JOIN diem_danh dd
            ON dd.su_kien_id = sk.id
           AND dd.nguoi_dung_id = tg.nguoi_dung_id

        WHERE sk.cau_lac_bo_id = :clb_id
          AND sk.ngay_to_chuc >= tg.ngay_tham_gia

        ORDER BY
            sk.ngay_to_chuc DESC,
            sk.id DESC
    ");

    $stmtDiemDanh->execute([
        'user_id' => $userId,
        'clb_id' => $clbId
    ]);

    $danhSachDiemDanh = $stmtDiemDanh->fetchAll();
}

/* =====================================================
   7. THỐNG KÊ KẾT QUẢ ĐIỂM DANH
   ===================================================== */

$tongSuKien = count($danhSachDiemDanh);

$soCoMat = 0;
$soVang = 0;
$soChuaDiemDanh = 0;

$soSapDienRa = 0;
$soDangDienRa = 0;
$soDaKetThuc = 0;
$soDaHuy = 0;

foreach ($danhSachDiemDanh as $item) {

    $trangThaiSuKien =
        $item['trang_thai_su_kien'];

    $trangThaiDiemDanh =
        $item['trang_thai_diem_danh'];

    /*
     * Sự kiện đã hủy không được tính
     * vào kết quả điểm danh.
     */

    if ($trangThaiSuKien === 'da_huy') {

        $soDaHuy++;

        continue;
    }

    /*
     * Sự kiện chưa bắt đầu không được tính
     * là chưa điểm danh hoặc vắng mặt.
     */

    if ($trangThaiSuKien === 'sap_dien_ra') {

        $soSapDienRa++;

        continue;
    }

    if ($trangThaiSuKien === 'dang_dien_ra') {

        $soDangDienRa++;

    } elseif ($trangThaiSuKien === 'da_ket_thuc') {

        $soDaKetThuc++;

    } else {

        continue;
    }

    /* Thống kê các sự kiện đã bắt đầu */

    if ($trangThaiDiemDanh === 'co_mat') {

        $soCoMat++;

    } elseif ($trangThaiDiemDanh === 'vang') {

        $soVang++;

    } else {

        $soChuaDiemDanh++;
    }
}

/* =====================================================
   8. TÍNH TỶ LỆ CÓ MẶT
   ===================================================== */

/*
 * Chỉ tính các lượt đã được ghi nhận
 * Có mặt hoặc Vắng tại sự kiện đã bắt đầu
 * và không bị hủy.
 */

$soDaDiemDanh = $soCoMat + $soVang;

$soSuKienCanDiemDanh =
    $soDangDienRa + $soDaKetThuc;

$tyLeCoMat = $soDaDiemDanh > 0
    ? round(
        ($soCoMat / $soDaDiemDanh) * 100,
        1
    )
    : null;

/*
 * Tỷ lệ hoàn thành điểm danh:
 * Số lượt đã ghi nhận / Số sự kiện đã bắt đầu.
 */

$tyLeHoanThanh = $soSuKienCanDiemDanh > 0
    ? round(
        ($soDaDiemDanh / $soSuKienCanDiemDanh) * 100,
        1
    )
    : null;

/* =====================================================
   9. BỘ LỌC LỊCH SỬ ĐIỂM DANH
   ===================================================== */

$boLoc = $_GET['bo_loc'] ?? 'tat_ca';

$danhSachBoLoc = [
    'tat_ca' => 'Tất cả sự kiện',
    'co_mat' => 'Có mặt',
    'vang' => 'Vắng',
    'chua_diem_danh' => 'Chưa điểm danh',
    'sap_dien_ra' => 'Sắp diễn ra',
    'da_huy' => 'Đã hủy'
];

if (
    !is_string($boLoc) ||
    !array_key_exists($boLoc, $danhSachBoLoc)
) {
    $boLoc = 'tat_ca';
}

$danhSachHienThi = array_values(
    array_filter(
        $danhSachDiemDanh,
        function ($item) use ($boLoc) {

            if ($boLoc === 'tat_ca') {

                return true;
            }

            $ttSuKien =
                $item['trang_thai_su_kien'];

            $ttDiemDanh =
                $item['trang_thai_diem_danh'];

            if ($boLoc === 'sap_dien_ra') {

                return $ttSuKien === 'sap_dien_ra';
            }

            if ($boLoc === 'da_huy') {

                return $ttSuKien === 'da_huy';
            }

            if (!in_array(
                $ttSuKien,
                [
                    'dang_dien_ra',
                    'da_ket_thuc'
                ],
                true
            )) {

                return false;
            }

            if ($boLoc === 'chua_diem_danh') {

                return !in_array(
                    $ttDiemDanh,
                    ['co_mat', 'vang'],
                    true
                );
            }

            return $ttDiemDanh === $boLoc;
        }
    )
);

/* =====================================================
   10. HIỂN THỊ GIAO DIỆN
   ===================================================== */

require_once __DIR__ . '/includes/header.php';
?>

<div class="app-layout">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <section class="page-header">

            <div>

                <h1>Điểm danh của tôi</h1>

                <p>
                    Theo dõi lịch sử tham gia sự kiện
                    và kết quả điểm danh cá nhân.
                </p>

            </div>

        </section>

        <?php if (empty($danhSachClb)): ?>

            <div class="empty-state">

                <h3>
                    Bạn chưa tham gia câu lạc bộ nào
                </h3>

                <p>
                    Khi bạn tham gia câu lạc bộ,
                    lịch sử điểm danh sẽ hiển thị tại đây.
                </p>

                <a
                    href="index.php"
                    class="btn btn-primary"
                >
                    Về trang chủ
                </a>

            </div>

        <?php else: ?>

            <!-- CHỌN CÂU LẠC BỘ -->

            <div class="card">

                <form
                    method="GET"
                    action="diem-danh-cua-toi.php"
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

                                    <?= (int)$clb['id'] === $clbId
                                        ? 'selected'
                                        : '' ?>
                                >

                                    <?= e($clb['ten_clb']) ?>

                                    -

                                    <?= e(
                                        hienThiVaiTroCaNhan(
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
                        Xem điểm danh
                    </button>

                </form>

            </div>

            <?php if ($clbHienTai): ?>

                <!-- THÔNG TIN CLB -->

                <section class="content-section">

                    <div class="section-header">

                        <div>

                            <h2>
                                <?= e($clbHienTai['ten_clb']) ?>
                            </h2>

                            <p>
                                Lịch sử điểm danh cá nhân
                                trong câu lạc bộ này.
                            </p>

                            <p>
                                Vai trò của bạn:

                                <span class="badge">

                                    <?= e(
                                        hienThiVaiTroCaNhan(
                                            $clbHienTai['vai_tro']
                                        )
                                    ) ?>

                                </span>

                            </p>

                            <p>
                                Ngày tham gia:

                                <strong>

                                    <?= e(
                                        hienThiNgay(
                                            $clbHienTai['ngay_tham_gia']
                                        )
                                    ) ?>

                                </strong>

                            </p>

                        </div>

                    </div>

                    <!-- CÁC Ô THỐNG KÊ -->

                    <div class="dashboard-cards">

                        <div class="stat-card">

                            <h3><?= $tongSuKien ?></h3>

                            <p>Tổng sự kiện</p>

                        </div>

                        <div class="stat-card">

                            <h3><?= $soCoMat ?></h3>

                            <p>Số lần có mặt</p>

                        </div>

                        <div class="stat-card">

                            <h3><?= $soVang ?></h3>

                            <p>Số lần vắng</p>

                        </div>

                        <div class="stat-card">

                            <h3><?= $soChuaDiemDanh ?></h3>

                            <p>Chưa điểm danh</p>

                        </div>

                    </div>

                    <!-- THỐNG KÊ TRẠNG THÁI SỰ KIỆN -->

                    <div
                        class="card"
                        style="margin-top:20px;"
                    >

                        <h3>Trạng thái sự kiện</h3>

                        <div style="
                            display:flex;
                            flex-wrap:wrap;
                            gap:12px;
                            margin-top:12px;
                        ">

                            <span class="badge badge-warning">

                                Sắp diễn ra:
                                <?= $soSapDienRa ?>

                            </span>

                            <span class="badge badge-success">

                                Đang diễn ra:
                                <?= $soDangDienRa ?>

                            </span>

                            <span class="badge">

                                Đã kết thúc:
                                <?= $soDaKetThuc ?>

                            </span>

                            <span class="badge badge-danger">

                                Đã hủy:
                                <?= $soDaHuy ?>

                            </span>

                        </div>

                    </div>

                    <!-- TỶ LỆ CÓ MẶT -->

                    <div
                        class="card"
                        style="margin-top:20px;"
                    >

                        <h3>Tỷ lệ có mặt</h3>

                        <p style="
                            font-size:28px;
                            font-weight:700;
                            color:#23836b;
                            margin:10px 0;
                        ">

                            <?= $tyLeCoMat !== null

                                ? number_format(
                                    $tyLeCoMat,
                                    1,
                                    ',',
                                    '.'
                                ) . '%'

                                : 'Chưa có dữ liệu' ?>

                        </p>

                        <?php if ($tyLeCoMat !== null): ?>

                            <div
                                role="progressbar"
                                aria-label="Tỷ lệ có mặt"
                                aria-valuemin="0"
                                aria-valuemax="100"
                                aria-valuenow="<?= $tyLeCoMat ?>"
                                style="
                                    height:12px;
                                    background:#e2e8f0;
                                    border-radius:10px;
                                    overflow:hidden;
                                    margin:12px 0;
                                "
                            >

                                <div style="
                                    width:<?= $tyLeCoMat ?>%;
                                    height:100%;
                                    background:#23836b;
                                    border-radius:10px;
                                "></div>

                            </div>

                        <?php endif; ?>

                        <p>

                            Đã ghi nhận

                            <strong>
                                <?= $soDaDiemDanh ?>
                            </strong>

                            lượt điểm danh, trong đó

                            <strong>
                                <?= $soCoMat ?>
                            </strong>

                            lượt có mặt.

                        </p>

                        <p style="
                            color:#64748b;
                            font-size:13px;
                        ">

                            Tỷ lệ có mặt = Số lần có mặt /
                            (Số lần có mặt + Số lần vắng) × 100%.

                            Không tính sự kiện chưa bắt đầu,
                            sự kiện đã hủy và các lượt
                            chưa được điểm danh.

                        </p>

                    </div>

                    <!-- TỶ LỆ HOÀN THÀNH ĐIỂM DANH -->

                    <div
                        class="card"
                        style="margin-top:20px;"
                    >

                        <h3>Tỷ lệ hoàn thành điểm danh</h3>

                        <p style="
                            font-size:28px;
                            font-weight:700;
                            color:#2563eb;
                            margin:10px 0;
                        ">

                            <?= $tyLeHoanThanh !== null

                                ? number_format(
                                    $tyLeHoanThanh,
                                    1,
                                    ',',
                                    '.'
                                ) . '%'

                                : 'Chưa có dữ liệu' ?>

                        </p>

                        <?php if ($tyLeHoanThanh !== null): ?>

                            <div
                                role="progressbar"
                                aria-label="Tỷ lệ hoàn thành điểm danh"
                                aria-valuemin="0"
                                aria-valuemax="100"
                                aria-valuenow="<?= $tyLeHoanThanh ?>"
                                style="
                                    height:12px;
                                    background:#e2e8f0;
                                    border-radius:10px;
                                    overflow:hidden;
                                    margin:12px 0;
                                "
                            >

                                <div style="
                                    width:<?= $tyLeHoanThanh ?>%;
                                    height:100%;
                                    background:#2563eb;
                                    border-radius:10px;
                                "></div>

                            </div>

                        <?php endif; ?>

                        <p>

                            Đã có kết quả điểm danh cho

                            <strong>

                                <?= $soDaDiemDanh ?>
                                /
                                <?= $soSuKienCanDiemDanh ?>

                            </strong>

                            sự kiện đã bắt đầu.

                        </p>

                        <p style="
                            color:#64748b;
                            font-size:13px;
                        ">

                            Chỉ số này thể hiện mức độ
                            hoàn thành việc ghi nhận điểm danh,
                            không phải tỷ lệ có mặt.

                        </p>

                    </div>

                </section>

                <!-- LỊCH SỬ ĐIỂM DANH -->

                <section class="content-section">

                    <div class="section-header">

                        <div>

                            <h2>Lịch sử điểm danh</h2>

                            <p>
                                Kết quả do người quản lý
                                câu lạc bộ ghi nhận.
                            </p>

                        </div>

                    </div>

                    <!-- BỘ LỌC -->

                    <div
                        class="card"
                        style="margin-bottom:20px;"
                    >

                        <form
                            method="GET"
                            action="diem-danh-cua-toi.php"
                        >

                            <input
                                type="hidden"
                                name="clb_id"
                                value="<?= $clbId ?>"
                            >

                            <div class="form-group">

                                <label for="bo_loc">
                                    Lọc kết quả
                                </label>

                                <select
                                    name="bo_loc"
                                    id="bo_loc"
                                >

                                    <?php foreach (
                                        $danhSachBoLoc as $value => $label
                                    ): ?>

                                        <option
                                            value="<?= e($value) ?>"

                                            <?= $boLoc === $value
                                                ? 'selected'
                                                : '' ?>
                                        >

                                            <?= e($label) ?>

                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                            <button
                                type="submit"
                                class="btn btn-primary"
                            >
                                Lọc kết quả
                            </button>

                            <a
                                href="diem-danh-cua-toi.php?clb_id=<?= $clbId ?>"
                                class="btn"
                            >
                                Đặt lại bộ lọc
                            </a>

                        </form>

                    </div>

                    <p style="
                        margin-bottom:12px;
                        color:#64748b;
                    ">

                        Hiển thị
                        <?= count($danhSachHienThi) ?>
                        /
                        <?= $tongSuKien ?>
                        sự kiện.

                    </p>

                    <?php if (empty($danhSachHienThi)): ?>

                        <div class="empty-state">

                            <p>

                                <?= empty($danhSachDiemDanh)

                                    ? 'Chưa có sự kiện phù hợp kể từ ngày bạn tham gia CLB.'

                                    : 'Không có kết quả phù hợp với bộ lọc.' ?>

                            </p>

                        </div>

                    <?php else: ?>

                        <div class="table-wrapper">

                            <table>

                                <thead>

                                    <tr>

                                        <th>STT</th>
                                        <th>Tên sự kiện</th>
                                        <th>Ngày tổ chức</th>
                                        <th>Thời gian</th>
                                        <th>Địa điểm</th>
                                        <th>Trạng thái sự kiện</th>
                                        <th>Điểm danh</th>
                                        <th>Ghi chú</th>
                                        <th>Cập nhật lần cuối</th>

                                    </tr>

                                </thead>

                                <tbody>

                                    <?php foreach (
                                        $danhSachHienThi as $index => $item
                                    ): ?>

                                        <?php

                                        $ttSuKien =
                                            $item['trang_thai_su_kien'];

                                        $ttDiemDanh =
                                            $item['trang_thai_diem_danh'];

                                        $ketQuaHopLe = in_array(
                                            $ttSuKien,
                                            [
                                                'dang_dien_ra',
                                                'da_ket_thuc'
                                            ],
                                            true
                                        );

                                        if ($ttSuKien === 'da_huy') {

                                            $nhan = 'Không áp dụng';
                                            $badgeClass = '';

                                        } elseif ($ttSuKien === 'sap_dien_ra') {

                                            $nhan = 'Chưa đến giờ';
                                            $badgeClass = 'badge-warning';

                                        } elseif (
                                            $ketQuaHopLe &&
                                            $ttDiemDanh === 'co_mat'
                                        ) {

                                            $nhan = 'Có mặt';
                                            $badgeClass = 'badge-success';

                                        } elseif (
                                            $ketQuaHopLe &&
                                            $ttDiemDanh === 'vang'
                                        ) {

                                            $nhan = 'Vắng';
                                            $badgeClass = 'badge-warning';

                                        } elseif ($ketQuaHopLe) {

                                            $nhan = 'Chưa điểm danh';
                                            $badgeClass = '';

                                        } else {

                                            $nhan = 'Không xác định';
                                            $badgeClass = '';
                                        }

                                        $gioBatDau = !empty(
                                            $item['gio_bat_dau']
                                        )

                                            ? substr(
                                                $item['gio_bat_dau'],
                                                0,
                                                5
                                            )

                                            : '00:00';

                                        $gioKetThuc = !empty(
                                            $item['gio_ket_thuc']
                                        )

                                            ? substr(
                                                $item['gio_ket_thuc'],
                                                0,
                                                5
                                            )

                                            : 'Cuối ngày';

                                        ?>

                                        <tr>

                                            <td>

                                                <?= $index + 1 ?>

                                            </td>

                                            <td>

                                                <?= e(
                                                    $item['ten_su_kien']
                                                ) ?>

                                            </td>

                                            <td>

                                                <?= e(
                                                    hienThiNgay(
                                                        $item['ngay_to_chuc']
                                                    )
                                                ) ?>

                                            </td>

                                            <td>

                                                <?= e(
                                                    $gioBatDau .
                                                    ' - ' .
                                                    $gioKetThuc
                                                ) ?>

                                            </td>

                                            <td>

                                                <?= e(
                                                    $item['dia_diem']
                                                    ?: 'Chưa cập nhật'
                                                ) ?>

                                            </td>

                                            <!-- TRẠNG THÁI SỰ KIỆN -->

                                            <td>

                                                <span class="badge <?= e(
                                                    lopTrangThaiSuKien(
                                                        $ttSuKien
                                                    )
                                                ) ?>">

                                                    <?= e(
                                                        tenTrangThaiSuKien(
                                                            $ttSuKien
                                                        )
                                                    ) ?>

                                                </span>

                                            </td>

                                            <!-- KẾT QUẢ ĐIỂM DANH -->

                                            <td>

                                                <span class="badge <?= e(
                                                    $badgeClass
                                                ) ?>">

                                                    <?= e($nhan) ?>

                                                </span>

                                            </td>

                                            <!-- GHI CHÚ -->

                                            <td>

                                                <?php if (
                                                    $ketQuaHopLe &&
                                                    !empty($item['ghi_chu'])
                                                ): ?>

                                                    <?= e(
                                                        $item['ghi_chu']
                                                    ) ?>

                                                <?php else: ?>

                                                    —

                                                <?php endif; ?>

                                            </td>

                                            <!-- THỜI GIAN CẬP NHẬT -->

                                            <td>

                                                <?php if (
                                                    $ketQuaHopLe &&
                                                    !empty(
                                                        $item['thoi_gian_cap_nhat']
                                                    )
                                                ): ?>

                                                    <?php

                                                    $timestamp = strtotime(
                                                        $item['thoi_gian_cap_nhat']
                                                    );

                                                    ?>

                                                    <?= e(
                                                        $timestamp !== false

                                                            ? date(
                                                                'd/m/Y H:i',
                                                                $timestamp
                                                            )

                                                            : $item['thoi_gian_cap_nhat']
                                                    ) ?>

                                                <?php else: ?>

                                                    —

                                                <?php endif; ?>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                </tbody>

                            </table>

                        </div>

                    <?php endif; ?>

                    <!-- LƯU Ý -->

                    <div
                        class="card"
                        style="margin-top:20px;"
                    >

                        <h3>Lưu ý</h3>

                        <p>

                            Bạn chỉ có quyền xem kết quả
                            điểm danh của chính mình.

                            Nếu phát hiện kết quả chưa chính xác,
                            vui lòng liên hệ người quản lý
                            câu lạc bộ để được điều chỉnh.

                        </p>

                        <p>

                            Sự kiện tổ chức trước ngày bạn
                            tham gia CLB không được đưa vào
                            lịch sử điểm danh.

                            Sự kiện đã hủy và sự kiện chưa bắt đầu
                            không ảnh hưởng đến tỷ lệ có mặt.

                        </p>

                    </div>

                </section>

            <?php endif; ?>

        <?php endif; ?>

    </main>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
