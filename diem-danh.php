
<?php
require_once __DIR__ . '/includes/quan-ly-auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/trang-thai-su-kien.php';

$userId = (int) $_SESSION['user_id'];

$pageTitle = 'Điểm danh';
$activePage = 'diem-danh';

/* =====================================================
   1. BẢO MẬT CSRF
   ===================================================== */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* =====================================================
   2. HÀM HỖ TRỢ
   ===================================================== */

function e($value) {
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function hienThiVaiTro($role) {

    $roles = [
        'quan_tri' => 'Quản trị',
        'chu_nhiem' => 'Chủ nhiệm',
        'pho_chu_nhiem' => 'Phó chủ nhiệm',
        'thanh_vien' => 'Thành viên'
    ];

    return $roles[$role] ?? 'Thành viên';
}

/* =====================================================
   3. LẤY DANH SÁCH CLB CÓ QUYỀN ĐIỂM DANH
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

    exit('Bạn không có quyền quản lý điểm danh.');
}

/* =====================================================
   4. XÁC ĐỊNH CLB ĐANG CHỌN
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
   5. KIỂM TRA QUYỀN ĐIỂM DANH TẠI CLB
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

    exit('Bạn không có quyền điểm danh CLB này.');
}

$vaiTroClb = $clbHienTai['vai_tro'];

/* =====================================================
   6. TỰ ĐỘNG CẬP NHẬT TRẠNG THÁI SỰ KIỆN
   ===================================================== */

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

/* =====================================================
   7. LẤY DANH SÁCH SỰ KIỆN
   ===================================================== */

$stmtSuKien = $pdo->prepare("
    SELECT
        id,
        ten_su_kien,
        ngay_to_chuc,
        gio_bat_dau,
        gio_ket_thuc,
        trang_thai

    FROM su_kien

    WHERE cau_lac_bo_id = :clb_id

    ORDER BY
        ngay_to_chuc DESC,
        id DESC
");

$stmtSuKien->execute([
    'clb_id' => $clbId
]);

$danhSachSuKien = $stmtSuKien->fetchAll();

/* =====================================================
   8. XÁC ĐỊNH SỰ KIỆN ĐANG CHỌN
   ===================================================== */

$suKienId = 0;

if (isset($_GET['su_kien_id'])) {

    $suKienId = filter_input(
        INPUT_GET,
        'su_kien_id',
        FILTER_VALIDATE_INT
    );

    if (!$suKienId || $suKienId <= 0) {

        http_response_code(400);

        exit('Mã sự kiện không hợp lệ.');
    }

} elseif (!empty($danhSachSuKien)) {

    $suKienId = (int)$danhSachSuKien[0]['id'];
}

$suKienHienTai = null;

foreach ($danhSachSuKien as $sk) {

    if ((int)$sk['id'] === $suKienId) {

        $suKienHienTai = $sk;

        break;
    }
}

if ($suKienId > 0 && !$suKienHienTai) {

    http_response_code(400);

    exit('Sự kiện không thuộc câu lạc bộ đã chọn.');
}

/* =====================================================
   9. KIỂM TRA QUYỀN ĐIỂM DANH THEO TRẠNG THÁI
   ===================================================== */

$duocPhepDiemDanh = false;

$thongBaoDiemDanh = '';

if ($suKienHienTai) {

    switch ($suKienHienTai['trang_thai']) {

        case 'sap_dien_ra':

            $thongBaoDiemDanh =
                'Sự kiện chưa bắt đầu. ' .
                'Bạn chưa được phép thực hiện điểm danh.';

            break;

        case 'dang_dien_ra':

            $duocPhepDiemDanh = true;

            $thongBaoDiemDanh =
                'Sự kiện đang diễn ra. ' .
                'Bạn có thể thực hiện điểm danh.';

            break;

        case 'da_ket_thuc':

            $duocPhepDiemDanh = true;

            $thongBaoDiemDanh =
                'Sự kiện đã kết thúc. ' .
                'Bạn vẫn có thể cập nhật kết quả điểm danh.';

            break;

        case 'da_huy':

            $thongBaoDiemDanh =
                'Sự kiện đã bị hủy. ' .
                'Bạn chỉ có thể xem kết quả điểm danh hiện có.';

            break;

        default:

            $thongBaoDiemDanh =
                'Trạng thái sự kiện không hợp lệ.';

            break;
    }
}

/* =====================================================
   10. LẤY THÀNH VIÊN ĐỦ ĐIỀU KIỆN ĐIỂM DANH
   ===================================================== */

$danhSachThanhVien = [];

$soThanhVienKhongDuDieuKien = 0;

if ($clbHienTai && $suKienHienTai) {

    $ngayToChuc = $suKienHienTai['ngay_to_chuc'];

    /*
     * Chỉ lấy thành viên đang hoạt động
     * và đã tham gia CLB trước hoặc đúng
     * ngày tổ chức sự kiện.
     */

    $stmtTV = $pdo->prepare("
        SELECT
            nd.id AS nguoi_dung_id,
            nd.ho_ten,
            tg.vai_tro,
            tg.ngay_tham_gia,
            dd.trang_thai AS diem_danh_trang_thai,
            dd.ghi_chu

        FROM tham_gia_clb tg

        INNER JOIN nguoi_dung nd
            ON nd.id = tg.nguoi_dung_id

        LEFT JOIN diem_danh dd
            ON dd.nguoi_dung_id = nd.id
           AND dd.su_kien_id = :su_kien_id

        WHERE tg.cau_lac_bo_id = :clb_id
          AND tg.trang_thai = 'hoat_dong'
          AND tg.ngay_tham_gia <= :ngay_to_chuc

        ORDER BY nd.ho_ten ASC
    ");

    $stmtTV->execute([
        'su_kien_id' => $suKienId,
        'clb_id' => $clbId,
        'ngay_to_chuc' => $ngayToChuc
    ]);

    $danhSachThanhVien = $stmtTV->fetchAll();

    /* Đếm thành viên gia nhập sau ngày tổ chức */

    $stmtKhongDuDieuKien = $pdo->prepare("
        SELECT COUNT(*)

        FROM tham_gia_clb

        WHERE cau_lac_bo_id = :clb_id
          AND trang_thai = 'hoat_dong'
          AND ngay_tham_gia > :ngay_to_chuc
    ");

    $stmtKhongDuDieuKien->execute([
        'clb_id' => $clbId,
        'ngay_to_chuc' => $ngayToChuc
    ]);

    $soThanhVienKhongDuDieuKien =
        (int)$stmtKhongDuDieuKien->fetchColumn();
}

/* =====================================================
   11. TỔNG KẾT ĐIỂM DANH
   ===================================================== */

$tongThanhVien = count($danhSachThanhVien);

$soCoMat = 0;
$soVang = 0;
$soChuaDiemDanh = 0;

foreach ($danhSachThanhVien as $tv) {

    if ($tv['diem_danh_trang_thai'] === 'co_mat') {

        $soCoMat++;

    } elseif ($tv['diem_danh_trang_thai'] === 'vang') {

        $soVang++;

    } else {

        $soChuaDiemDanh++;
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="app-layout">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <section class="page-header">

            <div>

                <h1>Điểm danh sự kiện</h1>

                <p>
                    Theo dõi tình trạng tham gia của thành viên
                    trong từng sự kiện.
                </p>

            </div>

        </section>

        <!-- THÔNG BÁO -->

        <?php if (($_GET['success'] ?? '') === '1'): ?>

            <div class="alert-success">

                Đã lưu kết quả điểm danh thành công.

            </div>

        <?php endif; ?>

        <!-- CHỌN CÂU LẠC BỘ -->

        <div class="card">

            <form
                action="diem-danh.php"
                method="GET"
            >

                <div class="form-group">

                    <label for="clb_id">
                        Chọn câu lạc bộ
                    </label>

                    <select id="clb_id" name="clb_id">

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
                                    hienThiVaiTro($clb['vai_tro'])
                                ) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <button
                    type="submit"
                    class="btn btn-primary"
                >
                    Xem sự kiện
                </button>

            </form>

            <!-- CHỌN SỰ KIỆN -->

            <?php if (!empty($danhSachSuKien)): ?>

                <form
                    action="diem-danh.php"
                    method="GET"
                    style="margin-top:20px;"
                >

                    <input
                        type="hidden"
                        name="clb_id"
                        value="<?= $clbId ?>"
                    >

                    <div class="form-group">

                        <label for="su_kien_id">
                            Chọn sự kiện
                        </label>

                        <select
                            id="su_kien_id"
                            name="su_kien_id"
                        >

                            <?php foreach ($danhSachSuKien as $sk): ?>

                                <option
                                    value="<?= (int)$sk['id'] ?>"

                                    <?= $suKienId === (int)$sk['id']
                                        ? 'selected'
                                        : '' ?>
                                >

                                    <?= e($sk['ten_su_kien']) ?>

                                    -

                                    <?= e($sk['ngay_to_chuc']) ?>

                                    -

                                    <?= e(
                                        tenTrangThaiSuKien(
                                            $sk['trang_thai']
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

            <?php endif; ?>

        </div>

        <!-- CHƯA CÓ SỰ KIỆN -->

        <?php if (!$suKienHienTai): ?>

            <div
                class="empty-state"
                style="margin-top:20px;"
            >

                <p>
                    Câu lạc bộ chưa có sự kiện nào.
                </p>

                <a
                    href="them-su-kien.php?clb_id=<?= $clbId ?>"
                    class="btn btn-primary"
                >
                    + Tạo sự kiện
                </a>

            </div>

        <?php else: ?>

            <section class="content-section">

                <!-- THÔNG TIN SỰ KIỆN -->

                <div class="section-header">

                    <div>

                        <h2>
                            <?= e($suKienHienTai['ten_su_kien']) ?>
                        </h2>

                        <p>
                            Câu lạc bộ:

                            <?= e($clbHienTai['ten_clb']) ?>
                        </p>

                        <p>
                            Ngày tổ chức:

                            <?= e(
                                $suKienHienTai['ngay_to_chuc']
                            ) ?>
                        </p>

                        <p>
                            Thời gian:

                            <?= e(
                                !empty($suKienHienTai['gio_bat_dau'])
                                    ? substr(
                                        $suKienHienTai['gio_bat_dau'],
                                        0,
                                        5
                                    )
                                    : '00:00'
                            ) ?>

                            -

                            <?= e(
                                !empty($suKienHienTai['gio_ket_thuc'])
                                    ? substr(
                                        $suKienHienTai['gio_ket_thuc'],
                                        0,
                                        5
                                    )
                                    : 'Cuối ngày'
                            ) ?>
                        </p>

                        <p>
                            Trạng thái sự kiện:

                            <span class="badge <?= e(
                                lopTrangThaiSuKien(
                                    $suKienHienTai['trang_thai']
                                )
                            ) ?>">

                                <?= e(
                                    tenTrangThaiSuKien(
                                        $suKienHienTai['trang_thai']
                                    )
                                ) ?>

                            </span>

                        </p>

                        <p>
                            Vai trò của bạn:

                            <span class="badge">

                                <?= e(
                                    hienThiVaiTro($vaiTroClb)
                                ) ?>

                            </span>

                        </p>

                    </div>

                </div>

                <!-- THÔNG BÁO QUYỀN ĐIỂM DANH -->

                <div
                    class="<?= $duocPhepDiemDanh
                        ? 'alert-success'
                        : 'alert-error' ?>"
                    role="status"
                >

                    <?= e($thongBaoDiemDanh) ?>

                </div>

                <!-- THÔNG BÁO ĐIỀU KIỆN THÀNH VIÊN -->

                <div
                    style="
                        margin:15px 0;
                        padding:15px;
                        border:1px solid #dbeafe;
                        background:#eff6ff;
                        border-radius:8px;
                        color:#1e40af;
                    "
                >

                    <strong>
                        Điều kiện điểm danh
                    </strong>

                    <p style="margin:8px 0 0;">

                        Danh sách chỉ bao gồm thành viên
                        đang hoạt động và đã tham gia CLB
                        trước hoặc đúng ngày tổ chức sự kiện.

                    </p>

                    <?php if ($soThanhVienKhongDuDieuKien > 0): ?>

                        <p style="margin:8px 0 0;">

                            Có

                            <strong>
                                <?= $soThanhVienKhongDuDieuKien ?>
                            </strong>

                            thành viên gia nhập CLB sau ngày
                            tổ chức sự kiện nên không được
                            đưa vào danh sách điểm danh.

                        </p>

                    <?php endif; ?>

                </div>

                <!-- THỐNG KÊ ĐIỂM DANH -->

                <div class="dashboard-cards">

                    <div class="stat-card">

                        <h3 id="tongThanhVien">
                            <?= $tongThanhVien ?>
                        </h3>

                        <p>Thành viên đủ điều kiện</p>

                    </div>

                    <div class="stat-card">

                        <h3 id="soCoMat">
                            <?= $soCoMat ?>
                        </h3>

                        <p>Có mặt</p>

                    </div>

                    <div class="stat-card">

                        <h3 id="soVang">
                            <?= $soVang ?>
                        </h3>

                        <p>Vắng</p>

                    </div>

                    <div class="stat-card">

                        <h3 id="soChuaDiemDanh">
                            <?= $soChuaDiemDanh ?>
                        </h3>

                        <p>Chưa điểm danh</p>

                    </div>

                </div>

                <!-- BIỂU MẪU ĐIỂM DANH -->

                <?php if (!empty($danhSachThanhVien)): ?>

                    <form
                        method="POST"
                        action="luu-diem-danh.php"
                        id="formDiemDanh"
                    >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e($_SESSION['csrf_token']) ?>"
                        >

                        <input
                            type="hidden"
                            name="clb_id"
                            value="<?= $clbId ?>"
                        >

                        <input
                            type="hidden"
                            name="su_kien_id"
                            value="<?= $suKienId ?>"
                        >

                        <!-- ĐIỂM DANH HÀNG LOẠT -->

                        <?php if ($duocPhepDiemDanh): ?>

                            <div
                                class="card"
                                style="margin-bottom:20px;"
                            >

                                <h3>Điểm danh nhanh</h3>

                                <p style="
                                    color:#64748b;
                                    margin:8px 0 15px;
                                ">

                                    Chọn trạng thái cho tất cả
                                    thành viên đủ điều kiện,
                                    sau đó điều chỉnh từng người
                                    nếu cần.

                                </p>

                                <div style="
                                    display:flex;
                                    flex-wrap:wrap;
                                    gap:10px;
                                ">

                                    <button
                                        type="button"
                                        class="btn btn-primary"
                                        id="btnTatCaCoMat"
                                    >
                                        Tất cả có mặt
                                    </button>

                                    <button
                                        type="button"
                                        class="btn"
                                        id="btnTatCaVang"
                                    >
                                        Tất cả vắng
                                    </button>

                                    <button
                                        type="button"
                                        class="btn"
                                        id="btnDatLai"
                                    >
                                        Đặt lại tất cả
                                    </button>

                                </div>

                                <p style="
                                    margin-top:12px;
                                    color:#64748b;
                                    font-size:14px;
                                ">

                                    Các thay đổi chỉ được ghi vào
                                    cơ sở dữ liệu khi nhấn
                                    Lưu điểm danh.

                                </p>

                            </div>

                        <?php endif; ?>

                        <!-- DANH SÁCH THÀNH VIÊN -->

                        <div class="table-wrapper">

                            <table>

                                <thead>

                                    <tr>

                                        <th>STT</th>
                                        <th>Họ tên</th>
                                        <th>Vai trò</th>
                                        <th>Ngày tham gia</th>
                                        <th>Trạng thái điểm danh</th>
                                        <th>Ghi chú</th>

                                    </tr>

                                </thead>

                                <tbody>

                                    <?php foreach (
                                        $danhSachThanhVien as $index => $tv
                                    ): ?>

                                        <?php

                                        $id = (int)$tv['nguoi_dung_id'];

                                        $trangThai =
                                            $tv['diem_danh_trang_thai']
                                            ?? '';

                                        ?>

                                        <tr>

                                            <td>

                                                <?= $index + 1 ?>

                                            </td>

                                            <td>

                                                <?= e($tv['ho_ten']) ?>

                                                <?php if ($id === $userId): ?>

                                                    <span class="badge">
                                                        Bạn
                                                    </span>

                                                <?php endif; ?>

                                            </td>

                                            <td>

                                                <?= e(
                                                    hienThiVaiTro(
                                                        $tv['vai_tro']
                                                    )
                                                ) ?>

                                            </td>

                                            <td>

                                                <?= e(
                                                    $tv['ngay_tham_gia']
                                                ) ?>

                                            </td>

                                            <td>

                                                <?php if ($duocPhepDiemDanh): ?>

                                                    <select
                                                        name="trang_thai[<?= $id ?>]"
                                                        class="trang-thai-diem-danh"
                                                        aria-label="Trạng thái điểm danh của <?= e($tv['ho_ten']) ?>"
                                                    >

                                                        <option
                                                            value=""
                                                            <?= $trangThai === ''
                                                                ? 'selected'
                                                                : '' ?>
                                                        >
                                                            -- Chưa điểm danh --
                                                        </option>

                                                        <option
                                                            value="co_mat"
                                                            <?= $trangThai === 'co_mat'
                                                                ? 'selected'
                                                                : '' ?>
                                                        >
                                                            Có mặt
                                                        </option>

                                                        <option
                                                            value="vang"
                                                            <?= $trangThai === 'vang'
                                                                ? 'selected'
                                                                : '' ?>
                                                        >
                                                            Vắng
                                                        </option>

                                                    </select>

                                                <?php else: ?>

                                                    <?php

                                                    $nhan = 'Chưa điểm danh';

                                                    $badgeClass = '';

                                                    if ($trangThai === 'co_mat') {

                                                        $nhan = 'Có mặt';

                                                        $badgeClass =
                                                            'badge-success';

                                                    } elseif ($trangThai === 'vang') {

                                                        $nhan = 'Vắng';

                                                        $badgeClass =
                                                            'badge-warning';
                                                    }

                                                    ?>

                                                    <span class="badge <?= e(
                                                        $badgeClass
                                                    ) ?>">

                                                        <?= e($nhan) ?>

                                                    </span>

                                                <?php endif; ?>

                                            </td>

                                            <td>

                                                <?php if ($duocPhepDiemDanh): ?>

                                                    <input
                                                        type="text"
                                                        name="ghi_chu[<?= $id ?>]"
                                                        class="ghi-chu-diem-danh"
                                                        value="<?= e($tv['ghi_chu']) ?>"
                                                        maxlength="255"
                                                        placeholder="Ghi chú..."
                                                        aria-label="Ghi chú của <?= e($tv['ho_ten']) ?>"
                                                    >

                                                <?php else: ?>

                                                    <?= e(
                                                        $tv['ghi_chu'] ?: '—'
                                                    ) ?>

                                                <?php endif; ?>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                </tbody>

                            </table>

                        </div>

                        <?php if ($duocPhepDiemDanh): ?>

                            <p style="
                                margin-top:12px;
                                color:#64748b;
                            ">

                                Khi chọn Chưa điểm danh,
                                kết quả và ghi chú đã lưu
                                của thành viên sẽ bị xóa
                                sau khi lưu biểu mẫu.

                            </p>

                            <div
                                id="thongBaoThayDoi"
                                style="
                                    display:none;
                                    margin-top:12px;
                                    padding:12px;
                                    background:#fff7ed;
                                    color:#9a3412;
                                    border-radius:8px;
                                "
                                role="status"
                            >

                                Bạn có thay đổi chưa được lưu.

                            </div>

                            <button
                                type="submit"
                                class="btn btn-primary"
                                style="margin-top:15px;"
                            >
                                Lưu điểm danh
                            </button>

                        <?php else: ?>

                            <div style="
                                margin-top:15px;
                                padding:15px;
                                border-radius:8px;
                                background:#f1f5f9;
                                color:#64748b;
                            ">

                                <strong>
                                    Chế độ chỉ xem
                                </strong>

                                <p style="margin:5px 0 0;">

                                    Không thể chỉnh sửa hoặc
                                    lưu kết quả điểm danh
                                    ở trạng thái sự kiện hiện tại.

                                </p>

                            </div>

                        <?php endif; ?>

                    </form>

                <?php else: ?>

                    <div class="empty-state">

                        <p>
                            Không có thành viên đủ điều kiện
                            điểm danh cho sự kiện này.
                        </p>

                    </div>

                <?php endif; ?>

            </section>

        <?php endif; ?>

    </main>

</div>

<!-- ==================================================
     12. JAVASCRIPT XỬ LÝ ĐIỂM DANH HÀNG LOẠT
     ================================================== -->

<?php if (
    $duocPhepDiemDanh &&
    !empty($danhSachThanhVien)
): ?>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const form = document.getElementById('formDiemDanh');

    const danhSachTrangThai = Array.from(
        form.querySelectorAll('.trang-thai-diem-danh')
    );

    const danhSachGhiChu = Array.from(
        form.querySelectorAll('.ghi-chu-diem-danh')
    );

    const thongBao = document.getElementById(
        'thongBaoThayDoi'
    );

    const trangThaiBanDau = new Map(
        danhSachTrangThai.map(function (select) {
            return [select.name, select.value];
        })
    );

    const ghiChuBanDau = new Map(
        danhSachGhiChu.map(function (input) {
            return [input.name, input.value];
        })
    );

    let coThayDoi = false;

    /* =================================================
       CẬP NHẬT SỐ LIỆU THỐNG KÊ
       ================================================= */

    function capNhatThongKe() {

        let coMat = 0;
        let vang = 0;
        let chuaDiemDanh = 0;

        danhSachTrangThai.forEach(function (select) {

            if (select.value === 'co_mat') {

                coMat++;

            } else if (select.value === 'vang') {

                vang++;

            } else {

                chuaDiemDanh++;
            }
        });

        document.getElementById(
            'soCoMat'
        ).textContent = coMat;

        document.getElementById(
            'soVang'
        ).textContent = vang;

        document.getElementById(
            'soChuaDiemDanh'
        ).textContent = chuaDiemDanh;
    }

    /* =================================================
       KIỂM TRA THAY ĐỔI CHƯA LƯU
       ================================================= */

    function kiemTraThayDoi() {

        const thayDoiTrangThai =
            danhSachTrangThai.some(function (select) {

                return select.value !==
                    trangThaiBanDau.get(select.name);
            });

        const thayDoiGhiChu =
            danhSachGhiChu.some(function (input) {

                return input.value !==
                    ghiChuBanDau.get(input.name);
            });

        coThayDoi =
            thayDoiTrangThai || thayDoiGhiChu;

        thongBao.style.display =
            coThayDoi ? 'block' : 'none';
    }

    /* =================================================
       THAY ĐỔI TRẠNG THÁI HÀNG LOẠT
       ================================================= */

    function datTrangThaiTatCa(trangThai) {

        danhSachTrangThai.forEach(function (select) {

            select.value = trangThai;
        });

        capNhatThongKe();

        kiemTraThayDoi();
    }

    /* TẤT CẢ CÓ MẶT */

    document.getElementById(
        'btnTatCaCoMat'
    ).addEventListener('click', function () {

        if (confirm(
            'Bạn muốn chọn Có mặt cho tất cả thành viên đủ điều kiện?'
        )) {

            datTrangThaiTatCa('co_mat');
        }
    });

    /* TẤT CẢ VẮNG */

    document.getElementById(
        'btnTatCaVang'
    ).addEventListener('click', function () {

        if (confirm(
            'Bạn muốn chọn Vắng cho tất cả thành viên đủ điều kiện?'
        )) {

            datTrangThaiTatCa('vang');
        }
    });

    /* ĐẶT LẠI TẤT CẢ */

    document.getElementById(
        'btnDatLai'
    ).addEventListener('click', function () {

        const dongY = confirm(
            'Bạn muốn đưa tất cả thành viên trong danh sách ' +
            'về Chưa điểm danh? ' +
            'Kết quả và ghi chú cũ sẽ bị xóa khi lưu.'
        );

        if (dongY) {

            datTrangThaiTatCa('');

            danhSachGhiChu.forEach(function (input) {

                input.value = '';
            });

            kiemTraThayDoi();
        }
    });

    /* THAY ĐỔI TỪNG THÀNH VIÊN */

    danhSachTrangThai.forEach(function (select) {

        select.addEventListener('change', function () {

            capNhatThongKe();

            kiemTraThayDoi();
        });
    });

    /* THAY ĐỔI GHI CHÚ */

    danhSachGhiChu.forEach(function (input) {

        input.addEventListener('input', function () {

            kiemTraThayDoi();
        });
    });

    /* XÁC NHẬN TRƯỚC KHI LƯU */

    form.addEventListener('submit', function (event) {

        const coDatLai = danhSachTrangThai.some(
            function (select) {

                return select.value === '' &&
                    trangThaiBanDau.get(select.name) !== '';
            }
        );

        const coGhiChuChuaDiemDanh =
            danhSachTrangThai.some(function (select, index) {

                return select.value === '' &&
                    danhSachGhiChu[index].value.trim() !== '';
            });

        let noiDung =
            'Bạn có chắc chắn muốn lưu kết quả điểm danh?';

        if (coDatLai) {

            noiDung +=
                '\nKết quả và ghi chú của các thành viên ' +
                'được đặt lại sẽ bị xóa.';
        }

        if (coGhiChuChuaDiemDanh) {

            noiDung +=
                '\nGhi chú của thành viên chưa điểm danh ' +
                'sẽ không được lưu.';
        }

        if (!confirm(noiDung)) {

            event.preventDefault();

            return;
        }

        coThayDoi = false;
    });

    /* CẢNH BÁO KHI RỜI TRANG MÀ CHƯA LƯU */

    window.addEventListener(
        'beforeunload',
        function (event) {

            if (coThayDoi) {

                event.preventDefault();

                event.returnValue = '';
            }
        }
    );

    capNhatThongKe();

});
</script>

<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
