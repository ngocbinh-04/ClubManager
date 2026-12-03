<?php
/*
 * CLUBMANAGER - KHÁM PHÁ CÂU LẠC BỘ
 *
 * - Tìm kiếm câu lạc bộ.
 * - Lọc theo lĩnh vực.
 * - Hiển thị số lượng thành viên.
 * - Gửi yêu cầu tham gia.
 * - Hủy yêu cầu đang chờ duyệt.
 * - Gửi lại yêu cầu.
 * - Hiển thị thông báo xử lý.
 * - Bảo vệ CSRF.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

$userId = (int) $_SESSION['user_id'];

$pageTitle = 'Khám phá câu lạc bộ - ClubManager';
$activePage = 'kham-pha-clb';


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


/* =====================================================
   2. TẠO CSRF TOKEN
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
   4. NHẬN DỮ LIỆU TÌM KIẾM
   ===================================================== */

$tuKhoa = isset($_GET['q'])
    && is_string($_GET['q'])
        ? trim($_GET['q'])
        : '';

$linhVuc = isset($_GET['linh_vuc'])
    && is_string($_GET['linh_vuc'])
        ? trim($_GET['linh_vuc'])
        : '';

$tuKhoa = mb_substr(
    $tuKhoa,
    0,
    150,
    'UTF-8'
);

$linhVuc = mb_substr(
    $linhVuc,
    0,
    100,
    'UTF-8'
);


/* =====================================================
   5. LẤY DANH SÁCH LĨNH VỰC
   ===================================================== */

$stmtLinhVuc = $pdo->query("
    SELECT DISTINCT linh_vuc

    FROM cau_lac_bo

    WHERE trang_thai = 'hoat_dong'
      AND linh_vuc IS NOT NULL
      AND TRIM(linh_vuc) <> ''

    ORDER BY linh_vuc ASC
");

$danhSachLinhVuc =
    $stmtLinhVuc->fetchAll(PDO::FETCH_COLUMN);


/* =====================================================
   6. LẤY DANH SÁCH CÂU LẠC BỘ
   ===================================================== */

$sql = "
    SELECT

        clb.id,

        clb.ten_clb,

        clb.mo_ta,

        clb.linh_vuc,

        clb.ngay_thanh_lap,

        clb.trang_thai,

        tg.vai_tro AS vai_tro_cua_toi,

        tg.trang_thai AS trang_thai_tham_gia,

        yc.id AS yeu_cau_id,

        yc.ly_do AS ly_do_yeu_cau,

        yc.trang_thai AS trang_thai_yeu_cau,
        yc.phien_ban AS phien_ban_yeu_cau,

        yc.ngay_gui,

        yc.ngay_duyet,

        yc.ghi_chu_duyet,

        (
            SELECT COUNT(*)

            FROM tham_gia_clb tv

            WHERE tv.cau_lac_bo_id = clb.id
              AND tv.trang_thai = 'hoat_dong'

        ) AS so_thanh_vien

    FROM cau_lac_bo clb

    LEFT JOIN tham_gia_clb tg

        ON tg.cau_lac_bo_id = clb.id
       AND tg.nguoi_dung_id = :user_tham_gia

    LEFT JOIN yeu_cau_tham_gia_clb yc

        ON yc.cau_lac_bo_id = clb.id
       AND yc.nguoi_dung_id = :user_yeu_cau

    WHERE clb.trang_thai = 'hoat_dong'
";

$params = [

    'user_tham_gia' => $userId,

    'user_yeu_cau' => $userId

];


/* =====================================================
   7. TÌM KIẾM THEO TỪ KHÓA
   ===================================================== */

if ($tuKhoa !== '') {

    $sql .= "
        AND (

            clb.ten_clb LIKE :tu_khoa_ten

            OR clb.mo_ta LIKE :tu_khoa_mo_ta

            OR clb.linh_vuc LIKE :tu_khoa_linh_vuc
        )
    ";

    $params['tu_khoa_ten'] =
        '%' . $tuKhoa . '%';

    $params['tu_khoa_mo_ta'] =
        '%' . $tuKhoa . '%';

    $params['tu_khoa_linh_vuc'] =
        '%' . $tuKhoa . '%';
}


/* =====================================================
   8. LỌC THEO LĨNH VỰC
   ===================================================== */

if ($linhVuc !== '') {

    $sql .= "
        AND clb.linh_vuc = :linh_vuc
    ";

    $params['linh_vuc'] = $linhVuc;
}

$sql .= "
    ORDER BY clb.ten_clb ASC, clb.id ASC
";

$stmt = $pdo->prepare($sql);

$stmt->execute($params);

$danhSachClb = $stmt->fetchAll();


/* =====================================================
   9. THỐNG KÊ TỔNG QUAN
   ===================================================== */

$stmtTongClb = $pdo->query("
    SELECT COUNT(*)

    FROM cau_lac_bo

    WHERE trang_thai = 'hoat_dong'
");

$tongClb =
    (int) $stmtTongClb->fetchColumn();


/* Tổng số CLB đang tham gia */

$stmtThamGia = $pdo->prepare("
    SELECT COUNT(*)

    FROM tham_gia_clb

    WHERE nguoi_dung_id = :user_id
      AND trang_thai = 'hoat_dong'
");

$stmtThamGia->execute([
    'user_id' => $userId
]);

$tongThamGia =
    (int) $stmtThamGia->fetchColumn();


/* Tổng yêu cầu đang chờ duyệt */

$stmtChoDuyet = $pdo->prepare("
    SELECT COUNT(*)

    FROM yeu_cau_tham_gia_clb

    WHERE nguoi_dung_id = :user_id
      AND trang_thai = 'cho_duyet'
");

$stmtChoDuyet->execute([
    'user_id' => $userId
]);

$tongChoDuyet =
    (int) $stmtChoDuyet->fetchColumn();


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


        <!-- =============================================
             TIÊU ĐỀ TRANG
             ============================================= -->

        <section class="page-header">

            <div>

                <h1>Khám phá câu lạc bộ</h1>

                <p>
                    Tìm kiếm và lựa chọn câu lạc bộ
                    phù hợp với sở thích của bạn.
                </p>

            </div>

            <a
                href="clb-cua-toi.php"
                class="btn btn-secondary"
            >

                Câu lạc bộ của tôi

            </a>

        </section>


        <!-- =============================================
             THÔNG BÁO THÀNH CÔNG HOẶC THẤT BẠI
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


            <!-- TỔNG CLB -->

            <div class="dashboard-stat dashboard-stat-green">

                <span class="dashboard-stat-label">

                    CLB đang hoạt động

                </span>

                <strong class="dashboard-stat-value">

                    <?= $tongClb ?>

                </strong>

                <span class="dashboard-stat-note">

                    Trên toàn hệ thống

                </span>

            </div>


            <!-- CLB ĐANG THAM GIA -->

            <div class="dashboard-stat dashboard-stat-blue">

                <span class="dashboard-stat-label">

                    CLB tôi đang tham gia

                </span>

                <strong class="dashboard-stat-value">

                    <?= $tongThamGia ?>

                </strong>

                <span class="dashboard-stat-note">

                    Câu lạc bộ của bạn

                </span>

            </div>


            <!-- YÊU CẦU CHỜ DUYỆT -->

            <div class="dashboard-stat dashboard-stat-orange">

                <span class="dashboard-stat-label">

                    Yêu cầu chờ duyệt

                </span>

                <strong class="dashboard-stat-value">

                    <?= $tongChoDuyet ?>

                </strong>

                <span class="dashboard-stat-note">

                    Đang chờ phản hồi

                </span>

            </div>

        </section>


        <!-- =============================================
             TÌM KIẾM VÀ LỌC CÂU LẠC BỘ
             ============================================= -->

        <section class="content-section">

            <article class="card">

                <h3>Tìm kiếm câu lạc bộ</h3>

                <form
                    method="GET"
                    action="kham-pha-clb.php"
                >

                    <div class="profile-form-grid">


                        <!-- TỪ KHÓA -->

                        <div class="form-group">

                            <label for="q">

                                Từ khóa tìm kiếm

                            </label>

                            <input
                                type="search"
                                id="q"
                                name="q"
                                maxlength="150"
                                placeholder="Nhập tên hoặc lĩnh vực CLB..."
                                value="<?= e($tuKhoa) ?>"
                            >

                        </div>


                        <!-- LĨNH VỰC -->

                        <div class="form-group">

                            <label for="linh_vuc">

                                Lĩnh vực

                            </label>

                            <select
                                id="linh_vuc"
                                name="linh_vuc"
                            >

                                <option value="">

                                    Tất cả lĩnh vực

                                </option>

                                <?php foreach (
                                    $danhSachLinhVuc as $item
                                ): ?>

                                    <option
                                        value="<?= e($item) ?>"
                                        <?= $linhVuc === $item
                                            ? 'selected'
                                            : '' ?>
                                    >

                                        <?= e($item) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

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
                            href="kham-pha-clb.php"
                            class="btn btn-secondary"
                        >

                            Xóa bộ lọc

                        </a>

                    </div>

                </form>

            </article>

        </section>


        <!-- =============================================
             DANH SÁCH CÂU LẠC BỘ
             ============================================= -->

        <section class="content-section">

            <div class="section-header">

                <div>

                    <h2>Danh sách câu lạc bộ</h2>

                    <p>

                        Tìm thấy

                        <?= count($danhSachClb) ?>

                        câu lạc bộ phù hợp.

                    </p>

                </div>

            </div>


            <?php if (!empty($danhSachClb)): ?>

                <div class="card-grid">

                    <?php foreach ($danhSachClb as $clb): ?>

                        <?php

                        $clbId = (int) $clb['id'];

                        $daThamGia =
                            $clb['trang_thai_tham_gia']
                            === 'hoat_dong';

                        $biTamDung =
                            $clb['trang_thai_tham_gia']
                            === 'tam_dung';

                        $trangThaiYeuCau =
                            $clb['trang_thai_yeu_cau'];

                        $laGuiLai = in_array(
                            $trangThaiYeuCau,
                            [
                                'tu_choi',
                                'da_huy',
                                'da_duyet'
                            ],
                            true
                        );

                        ?>

                        <article class="card club-card">


                            <!-- TÊN CLB -->

                            <div class="club-card-header">

                                <h3>

                                    <?= e($clb['ten_clb']) ?>

                                </h3>

                                <span class="badge badge-success">

                                    Hoạt động

                                </span>

                            </div>


                            <!-- LĨNH VỰC -->

                            <p>

                                <strong>Lĩnh vực:</strong>

                                <?= e(
                                    $clb['linh_vuc']
                                    ?: 'Chưa cập nhật'
                                ) ?>

                            </p>


                            <!-- SỐ THÀNH VIÊN -->

                            <p>

                                <strong>Thành viên:</strong>

                                <?= (int) $clb['so_thanh_vien'] ?>

                            </p>


                            <!-- MÔ TẢ -->

                            <p>

                                <?= e(
                                    $clb['mo_ta']
                                    ?: 'Chưa có mô tả.'
                                ) ?>

                            </p>


                            <!-- =================================
                                 TRƯỜNG HỢP ĐÃ THAM GIA
                                 ================================= -->

                            <?php if ($daThamGia): ?>

                                <p>

                                    <span class="badge badge-success">

                                        Đã tham gia

                                    </span>

                                </p>

                                <p>

                                    <strong>Vai trò:</strong>

                                    <?= e(tenVaiTro(
                                        $clb['vai_tro_cua_toi']
                                    )) ?>

                                </p>

                                <div class="card-actions">

                                    <a
                                        href="chi-tiet-clb.php?id=<?= $clbId ?>"
                                        class="btn btn-primary"
                                    >

                                        Xem câu lạc bộ

                                    </a>

                                </div>


                            <!-- =================================
                                 THÀNH VIÊN BỊ TẠM DỪNG
                                 ================================= -->

                            <?php elseif ($biTamDung): ?>

                                <p>

                                    <span class="badge badge-warning">

                                        Thành viên đang tạm dừng

                                    </span>

                                </p>

                                <p>

                                    Vui lòng liên hệ ban chủ nhiệm
                                    để được hỗ trợ.

                                </p>


                            <!-- =================================
                                 YÊU CẦU ĐANG CHỜ DUYỆT
                                 ================================= -->

                            <?php elseif (
                                $trangThaiYeuCau === 'cho_duyet'
                            ): ?>

                                <p>

                                    <span class="badge badge-warning">

                                        Đang chờ xét duyệt

                                    </span>

                                </p>

                                <?php if (!empty($clb['ly_do_yeu_cau'])): ?>

                                    <p>

                                        <strong>Lý do đã gửi:</strong>

                                        <?= e($clb['ly_do_yeu_cau']) ?>

                                    </p>

                                <?php endif; ?>

                                <?php if (!empty($clb['ngay_gui'])): ?>

                                    <p>

                                        <strong>Ngày gửi:</strong>

                                        <?= e(date(
                                            'd/m/Y H:i',
                                            strtotime($clb['ngay_gui'])
                                        )) ?>

                                    </p>

                                <?php endif; ?>

                                <div class="card-actions">

                                    <form
                                        method="POST"
                                        action="xu-ly-yeu-cau-tham-gia.php"
                                        class="club-cancel-form"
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
                                        <input type="hidden" name="phien_ban" value="<?= (int) ($clb['phien_ban_yeu_cau'] ?? 0) ?>">

                                        <input
                                            type="hidden"
                                            name="nguon"
                                            value="kham-pha-clb"
                                        >

                                        <button
                                            type="submit"
                                            class="btn btn-secondary"
                                        >

                                            Hủy yêu cầu

                                        </button>

                                    </form>

                                </div>


                            <!-- =================================
                                 CHƯA THAM GIA HOẶC GỬI LẠI
                                 ================================= -->

                            <?php else: ?>


                                <!-- YÊU CẦU BỊ TỪ CHỐI -->

                                <?php if (
                                    $trangThaiYeuCau === 'tu_choi'
                                ): ?>

                                    <p>

                                        <span class="badge badge-warning">

                                            Yêu cầu bị từ chối

                                        </span>

                                    </p>

                                    <?php if (
                                        !empty($clb['ghi_chu_duyet'])
                                    ): ?>

                                        <p>

                                            <strong>Phản hồi:</strong>

                                            <?= e($clb['ghi_chu_duyet']) ?>

                                        </p>

                                    <?php endif; ?>


                                <!-- YÊU CẦU ĐÃ HỦY -->

                                <?php elseif (
                                    $trangThaiYeuCau === 'da_huy'
                                ): ?>

                                    <p>

                                        <span class="badge">

                                            Đã hủy yêu cầu

                                        </span>

                                    </p>


                                <!-- ĐÃ TỪNG ĐƯỢC DUYỆT -->

                                <?php elseif (
                                    $trangThaiYeuCau === 'da_duyet'
                                ): ?>

                                    <p>

                                        <span class="badge">

                                            Đã từng được duyệt

                                        </span>

                                    </p>

                                    <p>

                                        Bạn hiện không còn là
                                        thành viên hoạt động.

                                    </p>


                                <!-- CHƯA GỬI YÊU CẦU -->

                                <?php else: ?>

                                    <p>

                                        <span class="badge">

                                            Chưa tham gia

                                        </span>

                                    </p>

                                <?php endif; ?>


                                <!-- =============================
                                     FORM ĐĂNG KÝ THAM GIA
                                     ============================= -->

                                <div class="card-actions">

                                    <details class="dashboard-data-details">

                                        <summary>

                                            <?= $laGuiLai
                                                ? 'Gửi lại yêu cầu'
                                                : '+ Đăng ký tham gia' ?>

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
                                        <input type="hidden" name="phien_ban" value="<?= (int) ($clb['phien_ban_yeu_cau'] ?? 0) ?>">

                                            <input
                                                type="hidden"
                                                name="nguon"
                                                value="kham-pha-clb"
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
                                                    placeholder="Hãy giới thiệu lý do bạn muốn tham gia câu lạc bộ..."
                                                ><?= e($clb['ly_do_yeu_cau'] ?? '') ?></textarea>

                                                <small>

                                                    Không bắt buộc.
                                                    Tối đa 1000 ký tự.

                                                </small>

                                            </div>


                                            <button
                                                type="submit"
                                                class="btn btn-primary"
                                            >

                                                Gửi yêu cầu

                                            </button>

                                        </form>

                                    </details>

                                </div>

                            <?php endif; ?>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="empty-state">

                    <p>

                        Không tìm thấy câu lạc bộ
                        phù hợp với điều kiện tìm kiếm.

                    </p>

                    <a
                        href="kham-pha-clb.php"
                        class="btn btn-primary"
                    >

                        Xem tất cả câu lạc bộ

                    </a>

                </div>

            <?php endif; ?>

        </section>

    </main>

</div>


<!-- =====================================================
     11. XÁC NHẬN HỦY YÊU CẦU
     ===================================================== -->

<script>

document.addEventListener(
    'DOMContentLoaded',
    function () {

        document.querySelectorAll(
            '.club-cancel-form'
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
