<?php
/*
 * CLUBMANAGER - YÊU CẦU CỦA TÔI
 *
 * - Theo dõi yêu cầu tham gia CLB.
 * - Thống kê theo trạng thái xét duyệt.
 * - Lọc danh sách yêu cầu.
 * - Xem phản hồi của người xét duyệt.
 * - Hủy yêu cầu đang chờ duyệt.
 * - Gửi lại yêu cầu.
 * - Chỉ hiển thị dữ liệu của người đang đăng nhập.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

$userId = (int) $_SESSION['user_id'];

$pageTitle = 'Yêu cầu của tôi - ClubManager';
$activePage = 'yeu-cau-cua-toi';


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


/* =====================================================
   2. CSRF TOKEN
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
   3. NHẬN THÔNG BÁO XỬ LÝ
   ===================================================== */

$thongBao =
    $_SESSION['thong_bao_yeu_cau'] ?? null;

unset($_SESSION['thong_bao_yeu_cau']);


/* =====================================================
   4. NHẬN BỘ LỌC TRẠNG THÁI
   ===================================================== */

$trangThaiLoc = isset($_GET['trang_thai'])
    && is_string($_GET['trang_thai'])
        ? $_GET['trang_thai']
        : '';

$danhSachTrangThai = [
    'cho_duyet',
    'da_duyet',
    'tu_choi',
    'da_huy'
];

if (!in_array(
    $trangThaiLoc,
    $danhSachTrangThai,
    true
)) {

    $trangThaiLoc = '';
}


/* =====================================================
   5. THỐNG KÊ YÊU CẦU CÁ NHÂN
   ===================================================== */

$stmtThongKe = $pdo->prepare("
    SELECT

        trang_thai,

        COUNT(*) AS so_luong

    FROM yeu_cau_tham_gia_clb

    WHERE nguoi_dung_id = :user_id

    GROUP BY trang_thai
");

$stmtThongKe->execute([
    'user_id' => $userId
]);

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
   6. LẤY DANH SÁCH YÊU CẦU CỦA NGƯỜI DÙNG
   ===================================================== */

$sql = "
    SELECT

        yc.id,

        yc.cau_lac_bo_id,

        yc.ly_do,

        yc.trang_thai,
        yc.phien_ban,

        yc.ngay_gui,

        yc.ngay_duyet,

        yc.ghi_chu_duyet,

        yc.cap_nhat_luc,

        clb.ten_clb,

        clb.linh_vuc,

        clb.trang_thai AS trang_thai_clb,

        nd.ho_ten AS ten_nguoi_duyet,

        tg.trang_thai AS trang_thai_tham_gia

    FROM yeu_cau_tham_gia_clb yc

    INNER JOIN cau_lac_bo clb

        ON clb.id = yc.cau_lac_bo_id

    LEFT JOIN nguoi_dung nd

        ON nd.id = yc.nguoi_duyet_id

    LEFT JOIN tham_gia_clb tg

        ON tg.cau_lac_bo_id = yc.cau_lac_bo_id

       AND tg.nguoi_dung_id = yc.nguoi_dung_id

    WHERE yc.nguoi_dung_id = :user_id
";

$params = [
    'user_id' => $userId
];

if ($trangThaiLoc !== '') {

    $sql .= "
        AND yc.trang_thai = :trang_thai
    ";

    $params['trang_thai'] = $trangThaiLoc;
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
   7. HEADER
   ===================================================== */

require_once __DIR__ . '/includes/header.php';

?>

<div class="app-layout">

    <?php
    require_once __DIR__ . '/includes/sidebar.php';
    ?>

    <main class="main-content">


        <!-- =============================================
             TIÊU ĐỀ TRANG
             ============================================= -->

        <section class="page-header">

            <div>

                <h1>Yêu cầu của tôi</h1>

                <p>

                    Theo dõi trạng thái đăng ký tham gia
                    và kết quả xét duyệt của các câu lạc bộ.

                </p>

            </div>

            <a
                href="kham-pha-clb.php"
                class="btn btn-primary"
            >

                + Khám phá câu lạc bộ

            </a>

        </section>


        <!-- =============================================
             THÔNG BÁO
             ============================================= -->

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


            <!-- TỔNG YÊU CẦU -->

            <div class="dashboard-stat dashboard-stat-blue">

                <span class="dashboard-stat-label">

                    Tổng yêu cầu

                </span>

                <strong class="dashboard-stat-value">

                    <?= $tongYeuCau ?>

                </strong>

                <span class="dashboard-stat-note">

                    Tất cả yêu cầu hiện có

                </span>

            </div>


            <!-- CHỜ DUYỆT -->

            <div class="dashboard-stat dashboard-stat-orange">

                <span class="dashboard-stat-label">

                    Chờ duyệt

                </span>

                <strong class="dashboard-stat-value">

                    <?= $thongKe['cho_duyet'] ?>

                </strong>

                <span class="dashboard-stat-note">

                    Đang chờ ban chủ nhiệm phản hồi

                </span>

            </div>


            <!-- ĐÃ DUYỆT -->

            <div class="dashboard-stat dashboard-stat-green">

                <span class="dashboard-stat-label">

                    Đã duyệt

                </span>

                <strong class="dashboard-stat-value">

                    <?= $thongKe['da_duyet'] ?>

                </strong>

                <span class="dashboard-stat-note">

                    Yêu cầu được chấp nhận

                </span>

            </div>


            <!-- TỪ CHỐI -->

            <div class="dashboard-stat dashboard-stat-pink">

                <span class="dashboard-stat-label">

                    Từ chối

                </span>

                <strong class="dashboard-stat-value">

                    <?= $thongKe['tu_choi'] ?>

                </strong>

                <span class="dashboard-stat-note">

                    Yêu cầu không được chấp nhận

                </span>

            </div>


            <!-- ĐÃ HỦY -->

            <div class="dashboard-stat dashboard-stat-purple">

                <span class="dashboard-stat-label">

                    Đã hủy

                </span>

                <strong class="dashboard-stat-value">

                    <?= $thongKe['da_huy'] ?>

                </strong>

                <span class="dashboard-stat-note">

                    Yêu cầu bạn đã hủy

                </span>

            </div>

        </section>


        <!-- =============================================
             LỌC YÊU CẦU
             ============================================= -->

        <section class="content-section">

            <article class="card">

                <h3>Lọc yêu cầu tham gia</h3>

                <form
                    method="GET"
                    action="yeu-cau-cua-toi.php"
                >

                    <div class="form-group">

                        <label for="trang_thai">

                            Trạng thái yêu cầu

                        </label>

                        <select
                            id="trang_thai"
                            name="trang_thai"
                        >

                            <option value="">

                                Tất cả trạng thái

                            </option>

                            <?php foreach (
                                $danhSachTrangThai as $item
                            ): ?>

                                <option
                                    value="<?= e($item) ?>"
                                    <?= $trangThaiLoc === $item
                                        ? 'selected'
                                        : '' ?>
                                >

                                    <?= e(
                                        tenTrangThaiYeuCau($item)
                                    ) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="profile-form-actions">

                        <button
                            type="submit"
                            class="btn btn-primary"
                        >

                            Lọc yêu cầu

                        </button>

                        <a
                            href="yeu-cau-cua-toi.php"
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

                    <?php foreach (
                        $danhSachYeuCau as $yeuCau
                    ): ?>

                        <?php

                        $clbId =
                            (int) $yeuCau['cau_lac_bo_id'];

                        $trangThai =
                            $yeuCau['trang_thai'];

                        $daThamGia =
                            $yeuCau['trang_thai_tham_gia']
                            === 'hoat_dong';

                        $biTamDung =
                            $yeuCau['trang_thai_tham_gia']
                            === 'tam_dung';

                        $clbHoatDong =
                            $yeuCau['trang_thai_clb']
                            === 'hoat_dong';

                        $coTheGuiLai =
                            !$daThamGia &&
                            !$biTamDung &&
                            $clbHoatDong &&
                            in_array(
                                $trangThai,
                                [
                                    'tu_choi',
                                    'da_huy',
                                    'da_duyet'
                                ],
                                true
                            );

                        ?>

                        <article class="card club-card request-card">


                            <!-- TÊN CLB VÀ TRẠNG THÁI -->

                            <div class="club-card-header">

                                <h3>

                                    <?= e($yeuCau['ten_clb']) ?>

                                </h3>

                                <span class="badge <?= e(
                                    lopTrangThaiYeuCau($trangThai)
                                ) ?>">

                                    <?= e(
                                        tenTrangThaiYeuCau($trangThai)
                                    ) ?>

                                </span>

                            </div>


                            <!-- MÃ YÊU CẦU -->

                            <p>

                                <strong>Mã yêu cầu:</strong>

                                #<?= (int) $yeuCau['id'] ?>

                            </p>


                            <!-- LĨNH VỰC -->

                            <p>

                                <strong>Lĩnh vực:</strong>

                                <?= e(
                                    $yeuCau['linh_vuc']
                                    ?: 'Chưa cập nhật'
                                ) ?>

                            </p>


                            <!-- NGÀY GỬI -->

                            <p>

                                <strong>Ngày gửi:</strong>

                                <?= e(dinhDangNgayGio(
                                    $yeuCau['ngay_gui']
                                )) ?>

                            </p>


                            <!-- LÝ DO THAM GIA -->

                            <p style="overflow-wrap: anywhere;">

                                <strong>Lý do tham gia:</strong>

                                <?= nl2br(e(
                                    $yeuCau['ly_do']
                                    ?: 'Không có nội dung.'
                                )) ?>

                            </p>


                            <!-- CLB TẠM DỪNG -->

                            <?php if (!$clbHoatDong): ?>

                                <p>

                                    <span class="badge badge-warning">

                                        CLB đang tạm dừng hoạt động

                                    </span>

                                </p>

                            <?php endif; ?>


                            <!-- =============================
                                 THÔNG TIN XÉT DUYỆT
                                 ============================= -->

                            <?php if (in_array(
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

                            <?php endif; ?>


                            <!-- =============================
                                 THÔNG BÁO THEO TRẠNG THÁI
                                 ============================= -->

                            <?php if ($trangThai === 'cho_duyet'): ?>

                                <p>

                                    Yêu cầu đang chờ
                                    ban chủ nhiệm xét duyệt.

                                </p>

                            <?php elseif (
                                $trangThai === 'da_duyet'
                                && $daThamGia
                            ): ?>

                                <p>

                                    Bạn hiện là thành viên
                                    của câu lạc bộ này.

                                </p>

                            <?php elseif (
                                $trangThai === 'da_duyet'
                                && !$daThamGia
                            ): ?>

                                <p>

                                    Yêu cầu đã từng được duyệt,
                                    nhưng tư cách thành viên
                                    hiện không còn hoạt động.

                                </p>

                            <?php elseif ($trangThai === 'tu_choi'): ?>

                                <p>

                                    Yêu cầu của bạn
                                    chưa được chấp nhận.

                                </p>

                            <?php elseif ($trangThai === 'da_huy'): ?>

                                <p>

                                    Bạn đã hủy yêu cầu này.

                                </p>

                                <p>

                                    <strong>Thời gian cập nhật:</strong>

                                    <?= e(dinhDangNgayGio(
                                        $yeuCau['cap_nhat_luc']
                                    )) ?>

                                </p>

                            <?php endif; ?>


                            <!-- =============================
                                 NÚT THAO TÁC
                                 ============================= -->

                            <div class="card-actions">


                                <!-- XEM CLB ĐÃ THAM GIA -->

                                <?php if ($daThamGia): ?>

                                    <a
                                        href="chi-tiet-clb.php?id=<?= $clbId ?>"
                                        class="btn btn-primary"
                                    >

                                        Xem câu lạc bộ

                                    </a>

                                <?php endif; ?>


                                <!-- HỦY YÊU CẦU CHỜ DUYỆT -->

                                <?php if (
                                    $trangThai === 'cho_duyet'
                                ): ?>

                                    <form
                                        method="POST"
                                        action="xu-ly-yeu-cau-tham-gia.php"
                                        class="request-cancel-form"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e($csrfToken) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="hanh_dong"
                                            value="huy"
                                        >

                                        <input
                                            type="hidden"
                                            name="cau_lac_bo_id"
                                            value="<?= $clbId ?>"
                                        >
                                        <input type="hidden" name="phien_ban" value="<?= (int) $yeuCau['phien_ban'] ?>">

                                        <input
                                            type="hidden"
                                            name="nguon"
                                            value="yeu-cau-cua-toi"
                                        >

                                        <button
                                            type="submit"
                                            class="btn btn-secondary"
                                        >

                                            Hủy yêu cầu

                                        </button>

                                    </form>


                                <!-- THÀNH VIÊN BỊ TẠM DỪNG -->

                                <?php elseif ($biTamDung): ?>

                                    <p>

                                        Tư cách thành viên đang
                                        bị tạm dừng. Vui lòng
                                        liên hệ ban chủ nhiệm.

                                    </p>


                                <!-- GỬI LẠI YÊU CẦU -->

                                <?php elseif ($coTheGuiLai): ?>

                                    <details class="dashboard-data-details">

                                        <summary>

                                            Gửi lại yêu cầu

                                        </summary>

                                        <form
                                            method="POST"
                                            action="xu-ly-yeu-cau-tham-gia.php"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e($csrfToken) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="hanh_dong"
                                                value="gui"
                                            >

                                            <input
                                                type="hidden"
                                                name="cau_lac_bo_id"
                                                value="<?= $clbId ?>"
                                            >
                                        <input type="hidden" name="phien_ban" value="<?= (int) $yeuCau['phien_ban'] ?>">

                                            <input
                                                type="hidden"
                                                name="nguon"
                                                value="yeu-cau-cua-toi"
                                            >

                                            <div class="form-group">

                                                <label
                                                    for="ly-do-<?= $clbId ?>"
                                                >

                                                    Lý do tham gia

                                                </label>

                                                <textarea
                                                    id="ly-do-<?= $clbId ?>"
                                                    name="ly_do"
                                                    rows="4"
                                                    maxlength="1000"
                                                    placeholder="Nhập lý do tham gia..."
                                                ><?= e(
                                                    $yeuCau['ly_do'] ?? ''
                                                ) ?></textarea>

                                                <small>

                                                    Không bắt buộc.
                                                    Tối đa 1000 ký tự.

                                                </small>

                                            </div>

                                            <button
                                                type="submit"
                                                class="btn btn-primary"
                                            >

                                                Gửi lại yêu cầu

                                            </button>

                                        </form>

                                    </details>

                                <?php endif; ?>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>


            <!-- =========================================
                 KHÔNG CÓ YÊU CẦU
                 ========================================= -->

            <?php else: ?>

                <div class="empty-state">

                    <?php if ($trangThaiLoc !== ''): ?>

                        <p>

                            Không có yêu cầu nào
                            phù hợp với trạng thái đã chọn.

                        </p>

                        <a
                            href="yeu-cau-cua-toi.php"
                            class="btn btn-secondary"
                        >

                            Xem tất cả yêu cầu

                        </a>

                    <?php else: ?>

                        <p>

                            Bạn chưa gửi yêu cầu tham gia
                            câu lạc bộ nào.

                        </p>

                        <a
                            href="kham-pha-clb.php"
                            class="btn btn-primary"
                        >

                            Khám phá câu lạc bộ

                        </a>

                    <?php endif; ?>

                </div>

            <?php endif; ?>

        </section>


        <!-- =============================================
             LƯU Ý
             ============================================= -->

        <section class="content-section">

            <article class="card">

                <h3>Lưu ý khi đăng ký tham gia CLB</h3>

                <p>

                    Yêu cầu chỉ được chấp nhận khi
                    người có quyền xét duyệt đồng ý.

                </p>

                <p>

                    Bạn có thể hủy yêu cầu
                    khi đang chờ xét duyệt.

                </p>

                <p>

                    Khi yêu cầu bị từ chối hoặc đã hủy,
                    bạn có thể gửi lại nếu đủ điều kiện
                    tham gia câu lạc bộ.

                </p>

                <p>

                    Hệ thống lưu trạng thái yêu cầu
                    gần nhất của bạn tại mỗi câu lạc bộ.

                </p>

            </article>

        </section>

    </main>

</div>


<!-- =====================================================
     8. XÁC NHẬN HỦY YÊU CẦU
     ===================================================== -->

<script>

document.addEventListener(
    'DOMContentLoaded',
    function () {

        document.querySelectorAll(
            '.request-cancel-form'
        ).forEach(function (form) {

            form.addEventListener(
                'submit',
                function (event) {

                    const confirmed = window.confirm(

                        'Bạn có chắc chắn muốn hủy ' +

                        'yêu cầu tham gia câu lạc bộ này không?'

                    );

                    if (!confirmed) {

                        event.preventDefault();

                    }

                }
            );

        });

    }
);

</script>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
