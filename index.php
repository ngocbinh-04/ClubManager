
<?php
/*
 * CLUBMANAGER - DASHBOARD
 * Giai đoạn 2: Nâng cấp giao diện và biểu đồ thống kê.
 *
 * - Thống kê tổng quan.
 * - Biểu đồ dữ liệu từ MySQL.
 * - Phân quyền theo từng câu lạc bộ.
 * - Theo dõi sự kiện và điểm danh.
 * - Thống kê tài chính.
 * - Tách danh sách CLB sang clb-cua-toi.php.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/dashboard-data.php';

$userId = (int) $_SESSION['user_id'];
$userName = $_SESSION['ho_ten'] ?? 'Người dùng';

$pageTitle = 'Trang chủ - ClubManager';
$activePage = 'index';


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

function tenVaiTro($vaiTro)
{
    $labels = [
        'quan_tri' => 'Quản trị',
        'chu_nhiem' => 'Chủ nhiệm',
        'pho_chu_nhiem' => 'Phó chủ nhiệm',
        'thanh_vien' => 'Thành viên'
    ];

    return $labels[$vaiTro] ?? 'Thành viên';
}

function dinhDangTien($value)
{
    return number_format(
        (float) $value,
        0,
        ',',
        '.'
    ) . ' đ';
}

function dinhDangTyLe($value)
{
    return $value === null
        ? 'Chưa có dữ liệu'
        : number_format(
            (float) $value,
            1,
            ',',
            '.'
        ) . '%';
}

function dinhDangNgay($value)
{
    if (empty($value)) {
        return 'Chưa cập nhật';
    }

    $timestamp = strtotime($value);

    return $timestamp !== false
        ? date('d/m/Y', $timestamp)
        : 'Chưa cập nhật';
}

function dinhDangGio($value)
{
    return !empty($value)
        ? substr($value, 0, 5)
        : 'Chưa xác định';
}


/* =====================================================
   2. LẤY DỮ LIỆU DASHBOARD
   ===================================================== */

$dashboard = null;

$dashboardError = '';

try {

    $dashboard = layDuLieuDashboard(
        $pdo,
        $userId
    );

} catch (Throwable $ex) {

    error_log(
        'ClubManager Dashboard: ' .
        $ex->getMessage()
    );

    $dashboardError =
        'Không thể tải dữ liệu thống kê. ' .
        'Vui lòng thử lại sau.';
}

$coQuyenDashboardQuanLy =
    $dashboard !== null &&
    !empty($dashboard['co_quyen_quan_ly']);


/* =====================================================
   3. CHUẨN BỊ DỮ LIỆU BIỂU ĐỒ
   ===================================================== */

$chartData = [];

if ($dashboard !== null) {

    $chartData = [

        /* BIỂU ĐỒ VAI TRÒ */

        'vaiTro' => [

            'labels' => [
                'Quản trị',
                'Chủ nhiệm',
                'Phó chủ nhiệm',
                'Thành viên'
            ],

            'values' => [
                $dashboard['thong_ke_vai_tro']['quan_tri'],
                $dashboard['thong_ke_vai_tro']['chu_nhiem'],
                $dashboard['thong_ke_vai_tro']['pho_chu_nhiem'],
                $dashboard['thong_ke_vai_tro']['thanh_vien']
            ]
        ],

        /* BIỂU ĐỒ SỰ KIỆN */

        'suKien' => [

            'labels' => [
                'Sắp diễn ra',
                'Đang diễn ra',
                'Đã kết thúc',
                'Đã hủy'
            ],

            'values' => [
                $dashboard['thong_ke_su_kien']['sap_dien_ra'],
                $dashboard['thong_ke_su_kien']['dang_dien_ra'],
                $dashboard['thong_ke_su_kien']['da_ket_thuc'],
                $dashboard['thong_ke_su_kien']['da_huy']
            ]
        ],

        /* BIỂU ĐỒ ĐIỂM DANH CÁ NHÂN */

        'diemDanhCaNhan' => [

            'labels' => [
                'Có mặt',
                'Vắng mặt',
                'Chưa điểm danh'
            ],

            'values' => [
                $dashboard['diem_danh_ca_nhan']['co_mat'],
                $dashboard['diem_danh_ca_nhan']['vang'],
                $dashboard['diem_danh_ca_nhan']['chua_diem_danh']
            ]
        ]
    ];


    /* CHỈ CUNG CẤP DỮ LIỆU QUẢN LÝ
       CHO TÀI KHOẢN CÓ QUYỀN */

    if ($coQuyenDashboardQuanLy) {

        /* BIỂU ĐỒ THÀNH VIÊN */

        $chartData['thanhVien'] = [

            'labels' => array_column(
                $dashboard['thong_ke_thanh_vien'],
                'ten_clb'
            ),

            'values' => array_column(
                $dashboard['thong_ke_thanh_vien'],
                'so_thanh_vien'
            )
        ];


        /* BIỂU ĐỒ ĐIỂM DANH QUẢN LÝ */

        $chartData['diemDanhQuanLy'] = [

            'labels' => [
                'Có mặt',
                'Vắng mặt',
                'Chưa điểm danh'
            ],

            'values' => [
                $dashboard['diem_danh_quan_ly']['co_mat'],
                $dashboard['diem_danh_quan_ly']['vang'],
                $dashboard['diem_danh_quan_ly']['chua_diem_danh']
            ]
        ];


        /* BIỂU ĐỒ THU CHI */

        $chartData['thuChi'] = [

            'labels' => array_column(
                $dashboard['thong_ke_thu_chi'],
                'thang'
            ),

            'thu' => array_column(
                $dashboard['thong_ke_thu_chi'],
                'thu'
            ),

            'chi' => array_column(
                $dashboard['thong_ke_thu_chi'],
                'chi'
            )
        ];
    }
}


/* =====================================================
   4. CHUYỂN DỮ LIỆU PHP SANG JSON
   ===================================================== */

$chartJson = json_encode(
    $chartData,

    JSON_UNESCAPED_UNICODE |
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT |
    JSON_INVALID_UTF8_SUBSTITUTE
);

if ($chartJson === false) {
    $chartJson = '{}';
}


/* =====================================================
   5. HEADER
   ===================================================== */

require_once __DIR__ . '/includes/header.php';

?>

<div class="app-layout">

    <?php
    require_once __DIR__ . '/includes/sidebar.php';
    ?>

    <main class="main-content dashboard-main">


        <!-- =================================================
             TIÊU ĐỀ DASHBOARD
             ================================================= -->

        <section class="page-header">

            <div>

                <h1>
                    Xin chào, <?= e($userName) ?>!
                </h1>

                <p>
                    Theo dõi tổng quan hoạt động
                    và thống kê các câu lạc bộ của bạn.
                </p>

            </div>

            <a
                href="them-clb.php"
                class="btn btn-primary"
            >

                + Tạo câu lạc bộ

            </a>

        </section>


        <!-- =================================================
             THÔNG BÁO LỖI
             ================================================= -->

        <?php if ($dashboardError !== ''): ?>

            <div class="alert-error" role="alert">

                <?= e($dashboardError) ?>

            </div>

        <?php endif; ?>


        <?php if ($dashboard !== null): ?>


            <!-- =============================================
                 THỐNG KÊ TỔNG QUAN
                 ============================================= -->

            <section class="dashboard-overview">


                <!-- TỔNG CÂU LẠC BỘ -->

                <div class="dashboard-stat dashboard-stat-green">

                    <span class="dashboard-stat-label">

                        Tổng câu lạc bộ

                    </span>

                    <strong class="dashboard-stat-value">

                        <?= (int) $dashboard['tong_clb'] ?>

                    </strong>

                    <span class="dashboard-stat-note">

                        Các CLB đang tham gia

                    </span>

                </div>


                <!-- CÂU LẠC BỘ QUẢN LÝ -->

                <div class="dashboard-stat dashboard-stat-blue">

                    <span class="dashboard-stat-label">

                        CLB tôi quản lý

                    </span>

                    <strong class="dashboard-stat-value">

                        <?= (int) $dashboard['tong_clb_quan_ly'] ?>

                    </strong>

                    <span class="dashboard-stat-note">

                        Quản trị và ban chủ nhiệm

                    </span>

                </div>


                <!-- CÂU LẠC BỘ THÀNH VIÊN -->

                <div class="dashboard-stat dashboard-stat-orange">

                    <span class="dashboard-stat-label">

                        CLB với vai trò thành viên

                    </span>

                    <strong class="dashboard-stat-value">

                        <?= (int) $dashboard['tong_clb_thanh_vien'] ?>

                    </strong>

                    <span class="dashboard-stat-note">

                        Thành viên thông thường

                    </span>

                </div>


                <!-- TỔNG SỰ KIỆN -->

                <div class="dashboard-stat dashboard-stat-purple">

                    <span class="dashboard-stat-label">

                        Tổng sự kiện

                    </span>

                    <strong class="dashboard-stat-value">

                        <?= (int) $dashboard['tong_su_kien'] ?>

                    </strong>

                    <span class="dashboard-stat-note">

                        <?= (int) $dashboard['tong_su_kien_sap_dien_ra'] ?>

                        sự kiện sắp diễn ra

                    </span>

                </div>


                <!-- TỶ LỆ CÓ MẶT CÁ NHÂN -->

                <div class="dashboard-stat dashboard-stat-teal">

                    <span class="dashboard-stat-label">

                        Tỷ lệ có mặt cá nhân

                    </span>

                    <strong class="dashboard-stat-value">

                        <?= e(dinhDangTyLe(
                            $dashboard['diem_danh_ca_nhan']['ty_le']
                        )) ?>

                    </strong>

                    <span class="dashboard-stat-note">

                        Trên số lượt đã điểm danh

                    </span>

                </div>


                <!-- TỔNG LƯỢT THÀNH VIÊN -->

                <?php if ($coQuyenDashboardQuanLy): ?>

                    <div class="dashboard-stat dashboard-stat-pink">

                        <span class="dashboard-stat-label">

                            Tổng lượt thành viên

                        </span>

                        <strong class="dashboard-stat-value">

                            <?= (int) $dashboard['tong_luot_thanh_vien'] ?>

                        </strong>

                        <span class="dashboard-stat-note">

                            Trong các CLB quản lý

                        </span>

                    </div>

                <?php endif; ?>

            </section>


            <!-- =============================================
                 TỔNG QUAN HOẠT ĐỘNG CÁ NHÂN
                 ============================================= -->

            <section class="dashboard-section">

                <div class="section-header">

                    <div>

                        <h2>Tổng quan hoạt động</h2>

                        <p>

                            Thống kê từ các câu lạc bộ
                            bạn đang tham gia.

                        </p>

                    </div>

                </div>

                <div class="dashboard-chart-grid">


                    <!-- BIỂU ĐỒ VAI TRÒ -->

                    <article class="card dashboard-chart-card">

                        <h3>Vai trò của tôi</h3>

                        <p>

                            Phân bố vai trò của bạn
                            tại các câu lạc bộ.

                        </p>

                        <div class="dashboard-chart-box">

                            <canvas
                                id="chartVaiTro"
                                role="img"
                                aria-label="Biểu đồ vai trò của tôi"
                            ></canvas>

                        </div>

                        <div class="dashboard-chart-summary">

                            <?php foreach (
                                $dashboard['thong_ke_vai_tro']
                                as $role => $count
                            ): ?>

                                <span>

                                    <?= e(tenVaiTro($role)) ?>:

                                    <strong>

                                        <?= (int) $count ?>

                                    </strong>

                                </span>

                            <?php endforeach; ?>

                        </div>

                    </article>


                    <!-- BIỂU ĐỒ TRẠNG THÁI SỰ KIỆN -->

                    <article class="card dashboard-chart-card">

                        <h3>Trạng thái sự kiện</h3>

                        <p>

                            Tình hình tổ chức
                            các sự kiện của CLB.

                        </p>

                        <div class="dashboard-chart-box">

                            <canvas
                                id="chartSuKien"
                                role="img"
                                aria-label="Biểu đồ trạng thái sự kiện"
                            ></canvas>

                        </div>

                        <div class="dashboard-chart-summary">

                            <span>

                                Sắp diễn ra:

                                <strong>

                                    <?= (int) $dashboard['thong_ke_su_kien']['sap_dien_ra'] ?>

                                </strong>

                            </span>

                            <span>

                                Đang diễn ra:

                                <strong>

                                    <?= (int) $dashboard['thong_ke_su_kien']['dang_dien_ra'] ?>

                                </strong>

                            </span>

                            <span>

                                Đã kết thúc:

                                <strong>

                                    <?= (int) $dashboard['thong_ke_su_kien']['da_ket_thuc'] ?>

                                </strong>

                            </span>

                            <span>

                                Đã hủy:

                                <strong>

                                    <?= (int) $dashboard['thong_ke_su_kien']['da_huy'] ?>

                                </strong>

                            </span>

                        </div>

                    </article>


                    <!-- BIỂU ĐỒ ĐIỂM DANH CÁ NHÂN -->

                    <article class="card dashboard-chart-card">

                        <h3>Điểm danh của tôi</h3>

                        <p>

                            Kết quả tham gia
                            các sự kiện cá nhân.

                        </p>

                        <div class="dashboard-chart-box">

                            <canvas
                                id="chartDiemDanhCaNhan"
                                role="img"
                                aria-label="Biểu đồ điểm danh cá nhân"
                            ></canvas>

                        </div>

                        <div class="dashboard-chart-summary">

                            <span>

                                Có mặt:

                                <strong>

                                    <?= (int) $dashboard['diem_danh_ca_nhan']['co_mat'] ?>

                                </strong>

                            </span>

                            <span>

                                Vắng:

                                <strong>

                                    <?= (int) $dashboard['diem_danh_ca_nhan']['vang'] ?>

                                </strong>

                            </span>

                            <span>

                                Chưa điểm danh:

                                <strong>

                                    <?= (int) $dashboard['diem_danh_ca_nhan']['chua_diem_danh'] ?>

                                </strong>

                            </span>

                        </div>

                        <div class="dashboard-chart-footer">

                            <a
                                href="diem-danh-cua-toi.php"
                                class="btn btn-secondary"
                            >

                                Xem điểm danh

                            </a>

                        </div>

                    </article>

                </div>

            </section>


            <!-- =============================================
                 THỐNG KÊ DÀNH CHO NGƯỜI QUẢN LÝ
                 ============================================= -->

            <?php if ($coQuyenDashboardQuanLy): ?>


                <section class="dashboard-section">

                    <div class="section-header">

                        <div>

                            <h2>Thống kê CLB quản lý</h2>

                            <p>

                                Dữ liệu từ những câu lạc bộ
                                bạn có quyền quản lý.

                            </p>

                        </div>

                        <a
                            href="thong-ke.php"
                            class="btn btn-secondary"
                        >

                            Xem thống kê chi tiết

                        </a>

                    </div>

                    <div class="dashboard-chart-grid">


                        <!-- BIỂU ĐỒ THÀNH VIÊN -->

                        <article class="
                            card
                            dashboard-chart-card
                            dashboard-chart-wide
                        ">

                            <h3>

                                Thành viên theo câu lạc bộ

                            </h3>

                            <p>

                                Số lượt thành viên đang
                                hoạt động tại từng CLB.

                            </p>

                            <div class="
                                dashboard-chart-box
                                dashboard-chart-large
                            ">

                                <canvas
                                    id="chartThanhVien"
                                    role="img"
                                    aria-label="Biểu đồ thành viên theo câu lạc bộ"
                                ></canvas>

                            </div>

                            <div class="dashboard-chart-summary">

                                <?php foreach (
                                    $dashboard['thong_ke_thanh_vien']
                                    as $item
                                ): ?>

                                    <span>

                                        <?= e($item['ten_clb']) ?>:

                                        <strong>

                                            <?= (int) $item['so_thanh_vien'] ?>

                                        </strong>

                                    </span>

                                <?php endforeach; ?>

                            </div>

                            <div class="dashboard-chart-footer">

                                Tổng lượt thành viên:

                                <strong>

                                    <?= (int) $dashboard['tong_luot_thanh_vien'] ?>

                                </strong>

                            </div>

                        </article>


                        <!-- BIỂU ĐỒ ĐIỂM DANH CLB QUẢN LÝ -->

                        <article class="card dashboard-chart-card">

                            <h3>Điểm danh CLB quản lý</h3>

                            <p>

                                Thống kê lượt điểm danh
                                của thành viên hiện tại.

                            </p>

                            <div class="dashboard-chart-box">

                                <canvas
                                    id="chartDiemDanhQuanLy"
                                    role="img"
                                    aria-label="Biểu đồ điểm danh CLB quản lý"
                                ></canvas>

                            </div>

                            <div class="dashboard-chart-summary">

                                <span>

                                    Có mặt:

                                    <strong>

                                        <?= (int) $dashboard['diem_danh_quan_ly']['co_mat'] ?>

                                    </strong>

                                </span>

                                <span>

                                    Vắng:

                                    <strong>

                                        <?= (int) $dashboard['diem_danh_quan_ly']['vang'] ?>

                                    </strong>

                                </span>

                                <span>

                                    Chưa điểm danh:

                                    <strong>

                                        <?= (int) $dashboard['diem_danh_quan_ly']['chua_diem_danh'] ?>

                                    </strong>

                                </span>

                            </div>

                            <div class="dashboard-chart-footer">

                                Tỷ lệ có mặt:

                                <strong>

                                    <?= e(dinhDangTyLe(
                                        $dashboard['diem_danh_quan_ly']['ty_le']
                                    )) ?>

                                </strong>

                            </div>

                        </article>

                    </div>

                </section>


                <!-- =========================================
                     THỐNG KÊ TÀI CHÍNH
                     ========================================= -->

                <section class="dashboard-section">

                    <div class="section-header">

                        <div>

                            <h2>Thống kê tài chính</h2>

                            <p>

                                Tổng hợp thu chi của
                                các CLB bạn quản lý.

                            </p>

                        </div>

                    </div>


                    <!-- CÁC THẺ THU CHI -->

                    <div class="dashboard-finance-grid">


                        <!-- TỔNG THU -->

                        <article class="card dashboard-finance-card">

                            <p>Tổng thu</p>

                            <strong class="dashboard-money-income">

                                <?= e(dinhDangTien(
                                    $dashboard['tai_chinh']['tong_thu']
                                )) ?>

                            </strong>

                        </article>


                        <!-- TỔNG CHI -->

                        <article class="card dashboard-finance-card">

                            <p>Tổng chi</p>

                            <strong class="dashboard-money-expense">

                                <?= e(dinhDangTien(
                                    $dashboard['tai_chinh']['tong_chi']
                                )) ?>

                            </strong>

                        </article>


                        <!-- SỐ DƯ -->

                        <article class="card dashboard-finance-card">

                            <p>Số dư</p>

                            <strong class="<?= $dashboard['tai_chinh']['so_du'] >= 0
                                ? 'dashboard-money-balance'
                                : 'dashboard-money-expense' ?>">

                                <?= e(dinhDangTien(
                                    $dashboard['tai_chinh']['so_du']
                                )) ?>

                            </strong>

                        </article>

                    </div>


                    <!-- BIỂU ĐỒ THU CHI -->

                    <article class="card dashboard-chart-card">

                        <h3>Thu chi 6 tháng gần nhất</h3>

                        <p>

                            So sánh tổng thu và tổng chi
                            theo từng tháng.

                            Đơn vị: VNĐ.

                        </p>

                        <div class="
                            dashboard-chart-box
                            dashboard-chart-large
                        ">

                            <canvas
                                id="chartThuChi"
                                role="img"
                                aria-label="Biểu đồ thu chi theo tháng"
                            ></canvas>

                        </div>


                        <!-- BẢNG CHI TIẾT SỐ LIỆU -->

                        <details class="dashboard-data-details">

                            <summary>

                                Xem số liệu theo tháng

                            </summary>

                            <div class="dashboard-table-wrapper">

                                <table class="dashboard-table">

                                    <thead>

                                        <tr>

                                            <th>Tháng</th>

                                            <th>Tổng thu</th>

                                            <th>Tổng chi</th>

                                        </tr>

                                    </thead>

                                    <tbody>

                                        <?php foreach (
                                            $dashboard['thong_ke_thu_chi']
                                            as $item
                                        ): ?>

                                            <tr>

                                                <td>

                                                    <?= e($item['thang']) ?>

                                                </td>

                                                <td>

                                                    <?= e(dinhDangTien(
                                                        $item['thu']
                                                    )) ?>

                                                </td>

                                                <td>

                                                    <?= e(dinhDangTien(
                                                        $item['chi']
                                                    )) ?>

                                                </td>

                                            </tr>

                                        <?php endforeach; ?>

                                    </tbody>

                                </table>

                            </div>

                        </details>

                    </article>

                </section>

            <?php endif; ?>


            <!-- =============================================
                 SỰ KIỆN SẮP DIỄN RA
                 ============================================= -->

            <section class="dashboard-section">

                <div class="section-header">

                    <div>

                        <h2>Sự kiện sắp diễn ra</h2>

                        <p>

                            Tối đa 5 sự kiện gần nhất
                            trong thời gian tới.

                        </p>

                    </div>

                    <a
                        href="su-kien.php"
                        class="btn btn-secondary"
                    >

                        Xem tất cả sự kiện

                    </a>

                </div>

                <article class="card dashboard-event-card">

                    <?php if (
                        empty($dashboard['su_kien_sap_dien_ra'])
                    ): ?>

                        <div class="empty-state">

                            <p>

                                Hiện chưa có sự kiện
                                nào sắp diễn ra.

                            </p>

                        </div>

                    <?php else: ?>

                        <div class="dashboard-table-wrapper">

                            <table class="dashboard-table">

                                <thead>

                                    <tr>

                                        <th>Sự kiện</th>

                                        <th>Câu lạc bộ</th>

                                        <th>Ngày tổ chức</th>

                                        <th>Thời gian</th>

                                        <th>Địa điểm</th>

                                        <th>Thao tác</th>

                                    </tr>

                                </thead>

                                <tbody>

                                    <?php foreach (
                                        $dashboard['su_kien_sap_dien_ra']
                                        as $event
                                    ): ?>

                                        <tr>

                                            <td>

                                                <strong>

                                                    <?= e($event['ten_su_kien']) ?>

                                                </strong>

                                            </td>

                                            <td>

                                                <?= e($event['ten_clb']) ?>

                                            </td>

                                            <td>

                                                <?= e(dinhDangNgay(
                                                    $event['ngay_to_chuc']
                                                )) ?>

                                            </td>

                                            <td>

                                                <?= e(dinhDangGio(
                                                    $event['gio_bat_dau']
                                                )) ?>

                                                -

                                                <?= e(dinhDangGio(
                                                    $event['gio_ket_thuc']
                                                )) ?>

                                            </td>

                                            <td>

                                                <?= e(
                                                    $event['dia_diem']
                                                    ?: 'Chưa cập nhật'
                                                ) ?>

                                            </td>

                                            <td>

                                                <a
                                                    href="su-kien.php?clb_id=<?= (int) $event['cau_lac_bo_id'] ?>"
                                                    class="btn btn-secondary"
                                                >

                                                    Xem sự kiện

                                                </a>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                </tbody>

                            </table>

                        </div>

                    <?php endif; ?>

                </article>

            </section>

        <?php endif; ?>


        <!-- =============================================
             LIÊN KẾT ĐẾN TRANG CÂU LẠC BỘ RIÊNG
             ============================================= -->

        <section class="dashboard-section">

            <article class="card">

                <div class="section-header">

                    <div>

                        <h2>Câu lạc bộ của tôi</h2>

                        <p>

                            Xem danh sách câu lạc bộ,
                            vai trò và thông tin tham gia.

                        </p>

                    </div>

                    <a
                        href="clb-cua-toi.php"
                        class="btn btn-primary"
                    >

                        Xem câu lạc bộ của tôi

                    </a>

                </div>

            </article>

        </section>

    </main>

</div>


<?php if ($dashboard !== null): ?>


<!-- =====================================================
     6. TÍCH HỢP THƯ VIỆN CHART.JS
     ===================================================== -->

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>

<script>

document.addEventListener(
    'DOMContentLoaded',
    function () {


        /* =============================================
           7. NHẬN DỮ LIỆU TỪ PHP
           ============================================= */

        const dashboardData = <?= $chartJson ?>;


        /* =============================================
           8. KIỂM TRA THƯ VIỆN
           ============================================= */

        if (typeof Chart === 'undefined') {

            document.querySelectorAll(
                '.dashboard-chart-box'
            ).forEach(function (box) {

                const message =
                    document.createElement('p');

                message.className =
                    'dashboard-chart-empty';

                message.textContent =
                    'Không tải được biểu đồ. ' +
                    'Bạn vẫn có thể xem số liệu bên dưới.';

                box.replaceChildren(message);

            });

            return;
        }


        /* =============================================
           9. CẤU HÌNH MÀU SẮC
           ============================================= */

        const colors = {

            green: '#23836b',

            lightGreen: '#4caf8d',

            blue: '#2563eb',

            orange: '#f59e0b',

            red: '#ef4444',

            purple: '#8b5cf6',

            gray: '#94a3b8',

            teal: '#0d9488'

        };

        Chart.defaults.font.family =
            'Arial, sans-serif';

        Chart.defaults.color = '#64748b';


        /* =============================================
           10. HÀM ĐỊNH DẠNG TIỀN
           ============================================= */

        function formatMoney(value) {

            return new Intl.NumberFormat(
                'vi-VN'
            ).format(value) + ' đ';

        }


        /* =============================================
           11. XỬ LÝ BIỂU ĐỒ KHÔNG CÓ DỮ LIỆU
           ============================================= */

        function showEmptyChart(id) {

            const canvas =
                document.getElementById(id);

            if (!canvas) {
                return;
            }

            const message =
                document.createElement('p');

            message.className =
                'dashboard-chart-empty';

            message.textContent =
                'Chưa có dữ liệu thống kê.';

            canvas.parentElement.replaceChildren(
                message
            );

        }


        /* =============================================
           12. HÀM TẠO BIỂU ĐỒ VÒNG
           ============================================= */

        function createDoughnutChart(
            id,
            data,
            backgroundColors
        ) {

            const canvas =
                document.getElementById(id);

            if (!canvas || !data) {
                return;
            }

            const total = data.values.reduce(
                function (sum, value) {

                    return sum + Number(value);

                },
                0
            );

            if (total === 0) {

                showEmptyChart(id);

                return;
            }

            new Chart(canvas, {

                type: 'doughnut',

                data: {

                    labels: data.labels,

                    datasets: [{

                        data: data.values,

                        backgroundColor:
                            backgroundColors,

                        borderColor: '#ffffff',

                        borderWidth: 3,

                        hoverOffset: 5

                    }]

                },

                options: {

                    responsive: true,

                    maintainAspectRatio: false,

                    cutout: '63%',

                    plugins: {

                        legend: {

                            position: 'bottom',

                            labels: {

                                usePointStyle: true,

                                padding: 15,

                                font: {

                                    size: 12

                                }

                            }

                        },

                        tooltip: {

                            callbacks: {

                                label: function (context) {

                                    const value =
                                        Number(context.raw);

                                    const percent =
                                        (
                                            value /
                                            total *
                                            100
                                        ).toFixed(1);

                                    return (
                                        context.label +
                                        ': ' +
                                        value +
                                        ' (' +
                                        percent +
                                        '%)'
                                    );

                                }

                            }

                        }

                    }

                }

            });

        }


        /* =============================================
           13. BIỂU ĐỒ VAI TRÒ
           ============================================= */

        createDoughnutChart(

            'chartVaiTro',

            dashboardData.vaiTro,

            [

                colors.purple,

                colors.green,

                colors.blue,

                colors.gray

            ]

        );


        /* =============================================
           14. BIỂU ĐỒ TRẠNG THÁI SỰ KIỆN
           ============================================= */

        createDoughnutChart(

            'chartSuKien',

            dashboardData.suKien,

            [

                colors.blue,

                colors.orange,

                colors.green,

                colors.red

            ]

        );


        /* =============================================
           15. BIỂU ĐỒ ĐIỂM DANH CÁ NHÂN
           ============================================= */

        createDoughnutChart(

            'chartDiemDanhCaNhan',

            dashboardData.diemDanhCaNhan,

            [

                colors.green,

                colors.red,

                colors.gray

            ]

        );


        /* =============================================
           16. BIỂU ĐỒ ĐIỂM DANH CLB QUẢN LÝ
           ============================================= */

        createDoughnutChart(

            'chartDiemDanhQuanLy',

            dashboardData.diemDanhQuanLy,

            [

                colors.green,

                colors.red,

                colors.gray

            ]

        );


        /* =============================================
           17. BIỂU ĐỒ THÀNH VIÊN
           ============================================= */

        const memberCanvas =
            document.getElementById(
                'chartThanhVien'
            );

        if (
            memberCanvas &&
            dashboardData.thanhVien
        ) {

            const memberData =
                dashboardData.thanhVien;

            if (memberData.labels.length === 0) {

                showEmptyChart('chartThanhVien');

            } else {

                new Chart(memberCanvas, {

                    type: 'bar',

                    data: {

                        labels: memberData.labels,

                        datasets: [{

                            label: 'Thành viên',

                            data: memberData.values,

                            backgroundColor:
                                colors.green,

                            borderRadius: 6,

                            maxBarThickness: 55

                        }]

                    },

                    options: {

                        responsive: true,

                        maintainAspectRatio: false,

                        indexAxis: 'y',

                        plugins: {

                            legend: {

                                display: false

                            }

                        },

                        scales: {

                            x: {

                                beginAtZero: true,

                                ticks: {

                                    precision: 0

                                }

                            },

                            y: {

                                grid: {

                                    display: false

                                }

                            }

                        }

                    }

                });

            }

        }


        /* =============================================
           18. BIỂU ĐỒ THU CHI THEO THÁNG
           ============================================= */

        const financeCanvas =
            document.getElementById(
                'chartThuChi'
            );

        if (
            financeCanvas &&
            dashboardData.thuChi
        ) {

            const financeData =
                dashboardData.thuChi;

            const hasFinanceData = [

                ...financeData.thu,

                ...financeData.chi

            ].some(function (value) {

                return Number(value) !== 0;

            });

            if (!hasFinanceData) {

                showEmptyChart('chartThuChi');

            } else {

                new Chart(financeCanvas, {

                    type: 'bar',

                    data: {

                        labels: financeData.labels,

                        datasets: [

                            {

                                label: 'Tổng thu',

                                data: financeData.thu,

                                backgroundColor:
                                    colors.green,

                                borderRadius: 5,

                                maxBarThickness: 45

                            },

                            {

                                label: 'Tổng chi',

                                data: financeData.chi,

                                backgroundColor:
                                    colors.orange,

                                borderRadius: 5,

                                maxBarThickness: 45

                            }

                        ]

                    },

                    options: {

                        responsive: true,

                        maintainAspectRatio: false,

                        interaction: {

                            mode: 'index',

                            intersect: false

                        },

                        plugins: {

                            legend: {

                                position: 'bottom',

                                labels: {

                                    usePointStyle: true,

                                    padding: 18

                                }

                            },

                            tooltip: {

                                callbacks: {

                                    label: function (context) {

                                        return (

                                            context.dataset.label +

                                            ': ' +

                                            formatMoney(context.raw)

                                        );

                                    }

                                }

                            }

                        },

                        scales: {

                            y: {

                                beginAtZero: true,

                                ticks: {

                                    callback: function (value) {

                                        return formatMoney(value);

                                    }

                                }

                            },

                            x: {

                                grid: {

                                    display: false

                                }

                            }

                        }

                    }

                });

            }

        }

    }
);

</script>

<?php endif; ?>


<?php
require_once __DIR__ . '/includes/footer.php';
?>
