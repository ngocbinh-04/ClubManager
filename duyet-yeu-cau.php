
<?php
/*
 * CLUBMANAGER - XÉT DUYỆT YÊU CẦU THAM GIA CLB
 *
 * Giai đoạn 3.10:
 * - Phân quyền theo từng câu lạc bộ.
 * - Thống kê và tìm kiếm yêu cầu.
 * - Hiển thị hồ sơ sinh viên.
 * - Chấp nhận và từ chối yêu cầu.
 * - Bảo vệ CSRF.
 * - Quản lý phiên bản yêu cầu.
 * - Xác nhận trước khi xét duyệt.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

$userId = (int) $_SESSION['user_id'];

$pageTitle = 'Xét duyệt yêu cầu - ClubManager';
$activePage = 'duyet-yeu-cau';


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

function tenTrangThaiYeuCau($trangThai)
{
    $labels = [
        'cho_duyet' => 'Chờ duyệt',
        'da_duyet' => 'Đã duyệt',
        'tu_choi' => 'Từ chối',
        'da_huy' => 'Đã hủy'
    ];

    return $labels[$trangThai] ?? 'Không xác định';
}

function lopTrangThaiYeuCau($trangThai)
{
    $classes = [
        'cho_duyet' => 'badge-warning',
        'da_duyet' => 'badge-success',
        'tu_choi' => 'badge-danger',
        'da_huy' => ''
    ];

    return $classes[$trangThai] ?? '';
}

function tenVaiTro($vaiTro)
{
    $labels = [
        'quan_tri' => 'Quản trị',
        'chu_nhiem' => 'Chủ nhiệm',
        'pho_chu_nhiem' => 'Phó chủ nhiệm',
        'thanh_vien' => 'Thành viên'
    ];

    return $labels[$vaiTro] ?? 'Không xác định';
}

function dinhDangNgayGio($value)
{
    if (empty($value)) {
        return 'Chưa cập nhật';
    }

    $timestamp = strtotime($value);

    return $timestamp !== false
        ? date('d/m/Y H:i', $timestamp)
        : 'Chưa cập nhật';
}

function hienThiThongTin($value)
{
    return $value === null || trim((string) $value) === ''
        ? 'Chưa cập nhật'
        : (string) $value;
}

function dinhDangNamHoc($namHoc)
{
    return !empty($namHoc)
        ? 'Sinh viên năm ' . (int) $namHoc
        : 'Chưa cập nhật';
}


/* =====================================================
   2. KIỂM TRA QUYỀN XÉT DUYỆT
   ===================================================== */

$stmtQuyen = $pdo->prepare("
    SELECT
        clb.id,
        clb.ten_clb,
        clb.trang_thai,
        tg.vai_tro

    FROM tham_gia_clb tg

    INNER JOIN cau_lac_bo clb
        ON clb.id = tg.cau_lac_bo_id

    WHERE tg.nguoi_dung_id = :user_id
      AND tg.trang_thai = 'hoat_dong'
      AND tg.vai_tro IN ('quan_tri', 'chu_nhiem')

    ORDER BY clb.ten_clb ASC
");

$stmtQuyen->execute([
    'user_id' => $userId
]);

$clbCoQuyen = $stmtQuyen->fetchAll();

if (empty($clbCoQuyen)) {

    http_response_code(403);

    exit(
        'Bạn không có quyền xét duyệt ' .
        'yêu cầu tham gia câu lạc bộ.'
    );
}

$danhSachClbId = array_map(
    'intval',
    array_column($clbCoQuyen, 'id')
);


/* =====================================================
   3. CSRF TOKEN
   ===================================================== */

if (
    empty($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token'])
) {
    $_SESSION['csrf_token'] =
        bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];


/* =====================================================
   4. NHẬN THÔNG BÁO
   ===================================================== */

$thongBao =
    $_SESSION['thong_bao_duyet_yeu_cau'] ?? null;

unset($_SESSION['thong_bao_duyet_yeu_cau']);


/* =====================================================
   5. NHẬN BỘ LỌC
   ===================================================== */

$clbLoc = 0;

if (isset($_GET['clb_id'])) {

    $clbLoc = filter_var(
        $_GET['clb_id'],
        FILTER_VALIDATE_INT,
        [
            'options' => [
                'min_range' => 0
            ]
        ]
    );

    if ($clbLoc === false) {

        http_response_code(400);

        exit('Mã câu lạc bộ không hợp lệ.');
    }
}

if (
    $clbLoc !== 0 &&
    !in_array($clbLoc, $danhSachClbId, true)
) {

    http_response_code(403);

    exit(
        'Bạn không có quyền xét duyệt ' .
        'yêu cầu của câu lạc bộ này.'
    );
}


/* Bộ lọc trạng thái */

$danhSachTrangThai = [
    'cho_duyet',
    'da_duyet',
    'tu_choi',
    'da_huy'
];

$trangThaiLoc = isset($_GET['trang_thai'])
    && is_string($_GET['trang_thai'])
        ? $_GET['trang_thai']
        : 'cho_duyet';

if (
    $trangThaiLoc !== '' &&
    !in_array(
        $trangThaiLoc,
        $danhSachTrangThai,
        true
    )
) {
    $trangThaiLoc = 'cho_duyet';
}


/* Tìm kiếm sinh viên */

$tuKhoa = isset($_GET['q'])
    && is_string($_GET['q'])
        ? trim($_GET['q'])
        : '';

$tuKhoa = mb_substr(
    $tuKhoa,
    0,
    150,
    'UTF-8'
);


/* =====================================================
   6. THỐNG KÊ YÊU CẦU
   ===================================================== */

$sqlThongKe = "
    SELECT
        yc.trang_thai,
        COUNT(*) AS so_luong

    FROM yeu_cau_tham_gia_clb yc

    INNER JOIN tham_gia_clb ql
        ON ql.cau_lac_bo_id = yc.cau_lac_bo_id

    WHERE ql.nguoi_dung_id = :user_id
      AND ql.trang_thai = 'hoat_dong'
      AND ql.vai_tro IN ('quan_tri', 'chu_nhiem')
";

$paramsThongKe = [
    'user_id' => $userId
];

if ($clbLoc !== 0) {

    $sqlThongKe .= "
        AND yc.cau_lac_bo_id = :clb_id
    ";

    $paramsThongKe['clb_id'] = $clbLoc;
}

$sqlThongKe .= "
    GROUP BY yc.trang_thai
";

$stmtThongKe = $pdo->prepare($sqlThongKe);

$stmtThongKe->execute($paramsThongKe);

$thongKe = [
    'cho_duyet' => 0,
    'da_duyet' => 0,
    'tu_choi' => 0,
    'da_huy' => 0
];

foreach ($stmtThongKe->fetchAll() as $item) {

    $trangThai = $item['trang_thai'];

    if (isset($thongKe[$trangThai])) {

        $thongKe[$trangThai] =
            (int) $item['so_luong'];
    }
}

$tongYeuCau = array_sum($thongKe);


/* =====================================================
   7. LẤY DANH SÁCH YÊU CẦU VÀ PHIÊN BẢN
   ===================================================== */

$sql = "
    SELECT
        yc.id,
        yc.nguoi_dung_id,
        yc.cau_lac_bo_id,
        yc.ly_do,
        yc.trang_thai,
        yc.phien_ban,
        yc.ngay_gui,
        yc.ngay_duyet,
        yc.ghi_chu_duyet,
        yc.cap_nhat_luc,

        clb.ten_clb,
        clb.trang_thai AS trang_thai_clb,

        nd.ho_ten,
        nd.ma_sinh_vien,
        nd.khoa,
        nd.nganh_hoc,
        nd.lop,
        nd.nam_hoc,
        nd.trang_thai AS trang_thai_tai_khoan,

        nguoi_duyet.ho_ten AS ten_nguoi_duyet,

        tv.trang_thai AS trang_thai_tham_gia,

        ql.vai_tro AS vai_tro_nguoi_quan_ly

    FROM yeu_cau_tham_gia_clb yc

    INNER JOIN cau_lac_bo clb
        ON clb.id = yc.cau_lac_bo_id

    INNER JOIN nguoi_dung nd
        ON nd.id = yc.nguoi_dung_id

    INNER JOIN tham_gia_clb ql
        ON ql.cau_lac_bo_id = yc.cau_lac_bo_id

    LEFT JOIN nguoi_dung nguoi_duyet
        ON nguoi_duyet.id = yc.nguoi_duyet_id

    LEFT JOIN tham_gia_clb tv
        ON tv.cau_lac_bo_id = yc.cau_lac_bo_id
       AND tv.nguoi_dung_id = yc.nguoi_dung_id

    WHERE ql.nguoi_dung_id = :user_id
      AND ql.trang_thai = 'hoat_dong'
      AND ql.vai_tro IN ('quan_tri', 'chu_nhiem')
";

$params = [
    'user_id' => $userId
];


/* =====================================================
   8. ÁP DỤNG BỘ LỌC
   ===================================================== */

if ($clbLoc !== 0) {

    $sql .= "
        AND yc.cau_lac_bo_id = :clb_id
    ";

    $params['clb_id'] = $clbLoc;
}

if ($trangThaiLoc !== '') {

    $sql .= "
        AND yc.trang_thai = :trang_thai
    ";

    $params['trang_thai'] = $trangThaiLoc;
}

if ($tuKhoa !== '') {

    $sql .= "
        AND (
            nd.ho_ten LIKE :tu_khoa_ten

            OR nd.ma_sinh_vien LIKE :tu_khoa_msv

            OR nd.nganh_hoc LIKE :tu_khoa_nganh

            OR nd.lop LIKE :tu_khoa_lop
        )
    ";

    $params['tu_khoa_ten'] =
        '%' . $tuKhoa . '%';

    $params['tu_khoa_msv'] =
        '%' . $tuKhoa . '%';

    $params['tu_khoa_nganh'] =
        '%' . $tuKhoa . '%';

    $params['tu_khoa_lop'] =
        '%' . $tuKhoa . '%';
}

$sql .= "
    ORDER BY

        CASE
            WHEN yc.trang_thai = 'cho_duyet'
            THEN 0
            ELSE 1
        END ASC,

        yc.cap_nhat_luc DESC,

        yc.id DESC
";

$stmt = $pdo->prepare($sql);

$stmt->execute($params);

$danhSachYeuCau = $stmt->fetchAll();


/* =====================================================
   9. CHUẨN BỊ THẺ THỐNG KÊ
   ===================================================== */

$cacTheThongKe = [

    [
        'label' => 'Tổng yêu cầu',
        'value' => $tongYeuCau,
        'color' => 'blue',
        'note' => 'Trong phạm vi CLB được xét duyệt'
    ],

    [
        'label' => 'Chờ duyệt',
        'value' => $thongKe['cho_duyet'],
        'color' => 'orange',
        'note' => 'Cần xử lý'
    ],

    [
        'label' => 'Đã duyệt',
        'value' => $thongKe['da_duyet'],
        'color' => 'green',
        'note' => 'Đã chấp nhận'
    ],

    [
        'label' => 'Từ chối',
        'value' => $thongKe['tu_choi'],
        'color' => 'pink',
        'note' => 'Không được chấp nhận'
    ],

    [
        'label' => 'Đã hủy',
        'value' => $thongKe['da_huy'],
        'color' => 'purple',
        'note' => 'Người đăng ký đã hủy'
    ],

    [
        'label' => 'CLB có quyền xét duyệt',
        'value' => count($clbCoQuyen),
        'color' => 'teal',
        'note' => 'Quản trị hoặc chủ nhiệm'
    ]
];


/* =====================================================
   10. HEADER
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

                <h1>Xét duyệt yêu cầu tham gia</h1>

                <p>
                    Tiếp nhận và xét duyệt yêu cầu
                    tham gia các câu lạc bộ bạn quản lý.
                </p>

            </div>

            <a
                href="clb-quan-tri.php"
                class="btn btn-secondary"
            >
                Quản lý câu lạc bộ
            </a>

        </section>


        <!-- THÔNG BÁO -->

        <?php if (is_array($thongBao)): ?>

            <div
                class="<?= ($thongBao['loai'] ?? '') === 'success'
                    ? 'alert-success'
                    : 'alert-error' ?>"
                role="alert"
            >
                <?= e($thongBao['noi_dung'] ?? '') ?>
            </div>

        <?php endif; ?>


        <!-- =============================================
             THỐNG KÊ TỔNG QUAN
             ============================================= -->

        <section class="dashboard-overview">

            <?php foreach ($cacTheThongKe as $the): ?>

                <div class="dashboard-stat dashboard-stat-<?= e($the['color']) ?>">

                    <span class="dashboard-stat-label">

                        <?= e($the['label']) ?>

                    </span>

                    <strong class="dashboard-stat-value">

                        <?= (int) $the['value'] ?>

                    </strong>

                    <span class="dashboard-stat-note">

                        <?= e($the['note']) ?>

                    </span>

                </div>

            <?php endforeach; ?>

        </section>


        <!-- =============================================
             TÌM KIẾM VÀ LỌC YÊU CẦU
             ============================================= -->

        <section class="content-section">

            <article class="card">

                <h3>Tìm kiếm và lọc yêu cầu</h3>

                <form method="GET" action="duyet-yeu-cau.php">

                    <div class="profile-form-grid">


                        <!-- LỌC CÂU LẠC BỘ -->

                        <div class="form-group">

                            <label for="clb_id">

                                Câu lạc bộ

                            </label>

                            <select name="clb_id" id="clb_id">

                                <option value="0">

                                    Tất cả CLB có quyền xét duyệt

                                </option>

                                <?php foreach ($clbCoQuyen as $clb): ?>

                                    <option
                                        value="<?= (int) $clb['id'] ?>"
                                        <?= $clbLoc === (int) $clb['id']
                                            ? 'selected'
                                            : '' ?>
                                    >

                                        <?= e($clb['ten_clb']) ?>

                                        (<?= e(tenVaiTro($clb['vai_tro'])) ?>)

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <!-- LỌC TRẠNG THÁI -->

                        <div class="form-group">

                            <label for="trang_thai">

                                Trạng thái yêu cầu

                            </label>

                            <select
                                name="trang_thai"
                                id="trang_thai"
                            >

                                <option
                                    value=""
                                    <?= $trangThaiLoc === ''
                                        ? 'selected'
                                        : '' ?>
                                >

                                    Tất cả trạng thái

                                </option>

                                <?php foreach ($danhSachTrangThai as $item): ?>

                                    <option
                                        value="<?= e($item) ?>"
                                        <?= $trangThaiLoc === $item
                                            ? 'selected'
                                            : '' ?>
                                    >

                                        <?= e(tenTrangThaiYeuCau($item)) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <!-- TÌM KIẾM SINH VIÊN -->

                        <div class="form-group">

                            <label for="q">

                                Tìm kiếm sinh viên

                            </label>

                            <input
                                type="search"
                                name="q"
                                id="q"
                                maxlength="150"
                                value="<?= e($tuKhoa) ?>"
                                placeholder="Họ tên, MSSV, ngành học, lớp..."
                            >

                        </div>

                    </div>

                    <br>

                    <div class="profile-form-actions">

                        <button
                            type="submit"
                            class="btn btn-primary"
                        >

                            Tìm kiếm

                        </button>

                        <a
                            href="duyet-yeu-cau.php"
                            class="btn btn-secondary"
                        >

                            Xóa bộ lọc

                        </a>

                    </div>

                </form>

            </article>

        </section>


        <!-- =============================================
             DANH SÁCH YÊU CẦU
             ============================================= -->

        <section class="content-section">

            <div class="section-header">

                <div>

                    <h2>Danh sách yêu cầu tham gia</h2>

                    <p>

                        Hiển thị

                        <?= count($danhSachYeuCau) ?>

                        yêu cầu phù hợp.

                    </p>

                </div>

            </div>


            <?php if (!empty($danhSachYeuCau)): ?>

                <div class="card-grid">

                    <?php foreach ($danhSachYeuCau as $yeuCau): ?>

                        <?php

                        $yeuCauId =
                            (int) $yeuCau['id'];

                        $phienBan =
                            (int) $yeuCau['phien_ban'];

                        $trangThai =
                            $yeuCau['trang_thai'];

                        $clbHoatDong =
                            $yeuCau['trang_thai_clb']
                            === 'hoat_dong';

                        $taiKhoanHoatDong =
                            $yeuCau['trang_thai_tai_khoan']
                            === 'hoat_dong';

                        $daLaThanhVien =
                            $yeuCau['trang_thai_tham_gia']
                            === 'hoat_dong';

                        $biTamDung =
                            $yeuCau['trang_thai_tham_gia']
                            === 'tam_dung';

                        $laYeuCauCuaMinh =
                            (int) $yeuCau['nguoi_dung_id']
                            === $userId;

                        $coTheChapNhan =
                            $trangThai === 'cho_duyet' &&
                            $clbHoatDong &&
                            $taiKhoanHoatDong &&
                            !$daLaThanhVien &&
                            !$biTamDung &&
                            !$laYeuCauCuaMinh;

                        $coTheTuChoi =
                            $trangThai === 'cho_duyet' &&
                            !$laYeuCauCuaMinh;

                        ?>

                        <article class="card club-card request-card">


                            <!-- HỌ TÊN VÀ TRẠNG THÁI -->

                            <div class="club-card-header">

                                <h3>

                                    <?= e($yeuCau['ho_ten']) ?>

                                </h3>

                                <span class="badge <?= e(
                                    lopTrangThaiYeuCau($trangThai)
                                ) ?>">

                                    <?= e(
                                        tenTrangThaiYeuCau($trangThai)
                                    ) ?>

                                </span>

                            </div>


                            <!-- THÔNG TIN YÊU CẦU -->

                            <p>

                                <strong>Mã yêu cầu:</strong>

                                #<?= $yeuCauId ?>

                            </p>

                            <p>

                                <strong>CLB đăng ký:</strong>

                                <?= e($yeuCau['ten_clb']) ?>

                            </p>

                            <p>

                                <strong>Ngày gửi:</strong>

                                <?= e(dinhDangNgayGio(
                                    $yeuCau['ngay_gui']
                                )) ?>

                            </p>


                            <!-- HỒ SƠ SINH VIÊN -->

                            <details class="dashboard-data-details">

                                <summary>

                                    Xem hồ sơ sinh viên

                                </summary>

                                <div class="request-student-info">

                                    <p>

                                        <strong>Mã sinh viên:</strong>

                                        <?= e(hienThiThongTin(
                                            $yeuCau['ma_sinh_vien']
                                        )) ?>

                                    </p>

                                    <p>

                                        <strong>Khoa:</strong>

                                        <?= e(hienThiThongTin(
                                            $yeuCau['khoa']
                                        )) ?>

                                    </p>

                                    <p>

                                        <strong>Ngành học:</strong>

                                        <?= e(hienThiThongTin(
                                            $yeuCau['nganh_hoc']
                                        )) ?>

                                    </p>

                                    <p>

                                        <strong>Lớp:</strong>

                                        <?= e(hienThiThongTin(
                                            $yeuCau['lop']
                                        )) ?>

                                    </p>

                                    <p>

                                        <strong>Năm học:</strong>

                                        <?= e(dinhDangNamHoc(
                                            $yeuCau['nam_hoc']
                                        )) ?>

                                    </p>

                                </div>

                            </details>


                            <!-- LÝ DO THAM GIA -->

                            <div class="dashboard-chart-footer">

                                <p>

                                    <strong>Lý do tham gia:</strong>

                                </p>

                                <p style="overflow-wrap: anywhere;">

                                    <?= nl2br(e(
                                        $yeuCau['ly_do']
                                        ?: 'Không có nội dung.'
                                    )) ?>

                                </p>

                            </div>


                            <!-- =================================
                                 YÊU CẦU ĐANG CHỜ DUYỆT
                                 ================================= -->

                            <?php if ($trangThai === 'cho_duyet'): ?>


                                <!-- KIỂM TRA ĐIỀU KIỆN -->

                                <?php if (!$clbHoatDong): ?>

                                    <div class="alert-error">

                                        Câu lạc bộ đang tạm dừng
                                        hoạt động.

                                    </div>

                                <?php endif; ?>

                                <?php if (!$taiKhoanHoatDong): ?>

                                    <div class="alert-error">

                                        Tài khoản sinh viên
                                        không còn hoạt động.

                                    </div>

                                <?php endif; ?>

                                <?php if ($daLaThanhVien): ?>

                                    <div class="alert-error">

                                        Sinh viên đã là thành viên
                                        của câu lạc bộ này.

                                    </div>

                                <?php endif; ?>

                                <?php if ($biTamDung): ?>

                                    <div class="alert-error">

                                        Tư cách thành viên
                                        đang bị tạm dừng.

                                    </div>

                                <?php endif; ?>

                                <?php if ($laYeuCauCuaMinh): ?>

                                    <div class="alert-error">

                                        Không thể tự xét duyệt
                                        yêu cầu của chính mình.

                                    </div>

                                <?php endif; ?>


                                <!-- =================================
                                     FORM XÉT DUYỆT
                                     ================================= -->

                                <?php if ($coTheChapNhan || $coTheTuChoi): ?>

                                    <div class="card-actions">

                                        <form
                                            method="POST"
                                            action="xu-ly-duyet-yeu-cau.php"
                                            class="request-review-form"
                                            data-student="<?= e($yeuCau['ho_ten']) ?>"
                                            data-club="<?= e($yeuCau['ten_clb']) ?>"
                                        >

                                            <!-- CSRF TOKEN -->

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e($csrfToken) ?>"
                                            >


                                            <!-- MÃ YÊU CẦU -->

                                            <input
                                                type="hidden"
                                                name="yeu_cau_id"
                                                value="<?= $yeuCauId ?>"
                                            >


                                            <!-- PHIÊN BẢN YÊU CẦU -->

                                            <input
                                                type="hidden"
                                                name="phien_ban"
                                                value="<?= $phienBan ?>"
                                            >


                                            <!-- BỘ LỌC CLB -->

                                            <input
                                                type="hidden"
                                                name="clb_loc"
                                                value="<?= $clbLoc ?>"
                                            >


                                            <!-- GHI CHÚ XÉT DUYỆT -->

                                            <div class="form-group">

                                                <label
                                                    for="ghi-chu-<?= $yeuCauId ?>"
                                                >

                                                    Ghi chú xét duyệt

                                                </label>

                                                <textarea
                                                    id="ghi-chu-<?= $yeuCauId ?>"
                                                    name="ghi_chu_duyet"
                                                    rows="3"
                                                    maxlength="500"
                                                    placeholder="Nhập lời chào hoặc lý do từ chối..."
                                                ></textarea>

                                                <small>

                                                    Không bắt buộc.
                                                    Tối đa 500 ký tự.

                                                </small>

                                            </div>


                                            <!-- NÚT XÉT DUYỆT -->

                                            <div class="profile-form-actions">

                                                <?php if ($coTheChapNhan): ?>

                                                    <button
                                                        type="submit"
                                                        name="hanh_dong"
                                                        value="chap_nhan"
                                                        class="btn btn-primary"
                                                    >

                                                        Chấp nhận

                                                    </button>

                                                <?php else: ?>

                                                    <button
                                                        type="button"
                                                        class="btn btn-secondary"
                                                        disabled
                                                    >

                                                        Không thể chấp nhận

                                                    </button>

                                                <?php endif; ?>


                                                <?php if ($coTheTuChoi): ?>

                                                    <button
                                                        type="submit"
                                                        name="hanh_dong"
                                                        value="tu_choi"
                                                        class="btn btn-danger"
                                                    >

                                                        Từ chối

                                                    </button>

                                                <?php endif; ?>

                                            </div>

                                        </form>

                                    </div>

                                <?php endif; ?>


                            <!-- =================================
                                 YÊU CẦU ĐÃ XÉT DUYỆT
                                 ================================= -->

                            <?php elseif (in_array(
                                $trangThai,
                                ['da_duyet', 'tu_choi'],
                                true
                            )): ?>

                                <div class="dashboard-chart-footer">

                                    <p>

                                        <strong>Người xét duyệt:</strong>

                                        <?= e(
                                            $yeuCau['ten_nguoi_duyet']
                                            ?: 'Không còn thông tin'
                                        ) ?>

                                    </p>

                                    <p>

                                        <strong>Ngày xét duyệt:</strong>

                                        <?= e(dinhDangNgayGio(
                                            $yeuCau['ngay_duyet']
                                        )) ?>

                                    </p>

                                    <p style="overflow-wrap: anywhere;">

                                        <strong>Phản hồi:</strong>

                                        <?= nl2br(e(
                                            $yeuCau['ghi_chu_duyet']
                                            ?: 'Không có ghi chú.'
                                        )) ?>

                                    </p>

                                </div>


                                <?php if ($trangThai === 'da_duyet'): ?>

                                    <?php if ($daLaThanhVien): ?>

                                        <p>

                                            <span class="badge badge-success">

                                                Đang là thành viên

                                            </span>

                                        </p>

                                    <?php else: ?>

                                        <p>

                                            Tư cách thành viên hiện
                                            không còn hoạt động.

                                        </p>

                                    <?php endif; ?>

                                <?php endif; ?>


                            <!-- YÊU CẦU ĐÃ HỦY -->

                            <?php elseif ($trangThai === 'da_huy'): ?>

                                <p>

                                    Sinh viên đã hủy yêu cầu tham gia.

                                </p>

                                <p>

                                    <strong>Thời gian cập nhật:</strong>

                                    <?= e(dinhDangNgayGio(
                                        $yeuCau['cap_nhat_luc']
                                    )) ?>

                                </p>

                            <?php endif; ?>

                        </article>

                    <?php endforeach; ?>

                </div>


            <!-- KHÔNG CÓ YÊU CẦU -->

            <?php else: ?>

                <div class="empty-state">

                    <?php if ($trangThaiLoc === 'cho_duyet'): ?>

                        <p>

                            Không có yêu cầu đang chờ duyệt
                            phù hợp với bộ lọc.

                        </p>

                    <?php else: ?>

                        <p>

                            Không tìm thấy yêu cầu tham gia phù hợp.

                        </p>

                    <?php endif; ?>

                    <a
                        href="duyet-yeu-cau.php?trang_thai="
                        class="btn btn-secondary"
                    >

                        Xem tất cả yêu cầu

                    </a>

                </div>

            <?php endif; ?>

        </section>


        <!-- =============================================
             QUY ĐỊNH XÉT DUYỆT
             ============================================= -->

        <section class="content-section">

            <article class="card">

                <h3>Quy định xét duyệt yêu cầu</h3>

                <p>

                    Chỉ quản trị và chủ nhiệm đang hoạt động
                    tại câu lạc bộ mới có quyền xét duyệt.

                </p>

                <p>

                    Khi chấp nhận yêu cầu hợp lệ, sinh viên
                    sẽ trở thành thành viên của câu lạc bộ.

                </p>

                <p>

                    Khi từ chối yêu cầu, hệ thống chỉ cập nhật
                    trạng thái yêu cầu và không thay đổi
                    dữ liệu thành viên.

                </p>

                <p>

                    Không thể tự xét duyệt yêu cầu của chính mình.

                </p>

                <p>

                    Không được sử dụng chức năng xét duyệt
                    để khôi phục tư cách thành viên
                    đang bị tạm dừng.

                </p>

                <p>

                    Nếu yêu cầu đã thay đổi trong thời gian
                    bạn mở trang, hệ thống sẽ yêu cầu
                    tải lại trang trước khi xét duyệt.

                </p>

            </article>

        </section>

    </main>

</div>


<!-- =====================================================
     11. XÁC NHẬN TRƯỚC KHI XÉT DUYỆT
     ===================================================== -->

<script>

document.addEventListener('DOMContentLoaded', function () {

    document.querySelectorAll(
        '.request-review-form'
    ).forEach(function (form) {

        let dangXuLy = false;

        form.addEventListener('submit', function (event) {

            if (dangXuLy) {

                event.preventDefault();

                return;
            }

            const button = event.submitter;

            if (!button || button.name !== 'hanh_dong') {

                event.preventDefault();

                return;
            }

            const hanhDong = button.value;

            const tenSinhVien =
                form.dataset.student || 'sinh viên';

            const tenClb =
                form.dataset.club || 'câu lạc bộ';

            let message = '';

            if (hanhDong === 'chap_nhan') {

                message =
                    'Bạn có chắc chắn muốn chấp nhận yêu cầu của ' +
                    tenSinhVien +
                    ' không?\n\n' +
                    'Sinh viên sẽ trở thành thành viên của ' +
                    tenClb +
                    '.';

            } else if (hanhDong === 'tu_choi') {

                message =
                    'Bạn có chắc chắn muốn từ chối yêu cầu của ' +
                    tenSinhVien +
                    ' không?';

            } else {

                event.preventDefault();

                return;
            }

            if (!window.confirm(message)) {

                event.preventDefault();

                return;
            }

            dangXuLy = true;

            const input = document.createElement('input');

            input.type = 'hidden';

            input.name = 'hanh_dong';

            input.value = hanhDong;

            input.className = 'request-action-generated';

            form.appendChild(input);

            form.querySelectorAll(
                'button[type="submit"]'
            ).forEach(function (btn) {

                btn.dataset.originalText = btn.textContent;

                btn.disabled = true;
            });

            button.textContent = 'Đang xử lý...';

        });


        /*
         * Khôi phục giao diện nếu người dùng
         * quay lại trang bằng nút Back của trình duyệt.
         */

        window.addEventListener('pageshow', function (event) {

            if (!event.persisted) {
                return;
            }

            dangXuLy = false;

            form.querySelectorAll(
                '.request-action-generated'
            ).forEach(function (input) {

                input.remove();
            });

            form.querySelectorAll(
                'button[type="submit"]'
            ).forEach(function (btn) {

                btn.disabled = false;

                if (btn.dataset.originalText) {

                    btn.textContent = btn.dataset.originalText;
                }
            });

        });

    });

});

</script>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
