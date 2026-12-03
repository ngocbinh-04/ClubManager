<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/trang-thai-su-kien.php';

$userId = (int) $_SESSION['user_id'];

$pageTitle = 'Sự kiện';
$activePage = 'su-kien';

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

function hienThiVaiTro($vaiTro) {
    $labels = [
        'quan_tri' => 'Quản trị',
        'chu_nhiem' => 'Chủ nhiệm',
        'pho_chu_nhiem' => 'Phó chủ nhiệm',
        'thanh_vien' => 'Thành viên'
    ];

    return $labels[$vaiTro] ?? 'Thành viên';
}

/* =====================================================
   3. LẤY DANH SÁCH CLB NGƯỜI DÙNG ĐANG THAM GIA
   ===================================================== */

$stmtClb = $pdo->prepare("
    SELECT
        clb.id,
        clb.ten_clb,
        tg.vai_tro,

        CASE
            WHEN tg.vai_tro IN (
                'quan_tri',
                'chu_nhiem',
                'pho_chu_nhiem'
            )
            THEN 1
            ELSE 0
        END AS la_quan_ly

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
   4. XÁC ĐỊNH CLB ĐANG CHỌN
   ===================================================== */

$clbId = 0;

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

    $clbId = (int) $danhSachClb[0]['id'];
}

$clbHienTai = null;
$laQuanLy = false;
$vaiTroClb = '';

/* =====================================================
   5. KIỂM TRA QUYỀN TẠI CLB ĐANG CHỌN
   ===================================================== */

if ($clbId > 0) {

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

        LIMIT 1
    ");

    $stmtCheck->execute([
        'clb_id' => $clbId,
        'user_id' => $userId
    ]);

    $clbHienTai = $stmtCheck->fetch();

    if (!$clbHienTai) {
        http_response_code(403);
        exit('Bạn không có quyền xem sự kiện của CLB này.');
    }

    $vaiTroClb = $clbHienTai['vai_tro'];

    /*
     * Quản trị, chủ nhiệm và phó chủ nhiệm
     * được thêm, sửa và xóa sự kiện.
     */

    $laQuanLy = in_array(
        $vaiTroClb,
        [
            'quan_tri',
            'chu_nhiem',
            'pho_chu_nhiem'
        ],
        true
    );
}

/* =====================================================
   6. LẤY DANH SÁCH SỰ KIỆN
   ===================================================== */

$danhSachSuKien = [];

if ($clbHienTai) {

    // Dong bo trang thai sau khi kiem tra quyen truy cap CLB.
    try {
        capNhatTrangThaiSuKien($pdo, $clbId);
    } catch (PDOException $ex) {
        error_log($ex->getMessage());
        http_response_code(500);
        exit('Không thể cập nhật trạng thái sự kiện. Vui lòng thử lại.');
    }

    $stmtEvent = $pdo->prepare("
        SELECT
            id,
            ten_su_kien,
            ngay_to_chuc,
            gio_bat_dau,
            gio_ket_thuc,
            dia_diem,
            trang_thai

        FROM su_kien

        WHERE cau_lac_bo_id = :clb_id

        ORDER BY
            ngay_to_chuc DESC,
            id DESC
    ");

    $stmtEvent->execute([
        'clb_id' => $clbId
    ]);

    $danhSachSuKien = $stmtEvent->fetchAll();
}

/* =====================================================
   7. THÔNG BÁO VÀ TRẠNG THÁI
   ===================================================== */

$successMessages = [
    'them' => 'Thêm sự kiện thành công.',
    'sua' => 'Cập nhật sự kiện thành công.',
    'xoa' => 'Xóa sự kiện thành công.'
];

$success = $_GET['success'] ?? '';

require_once __DIR__ . '/includes/header.php';
?>

<div class="app-layout">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <!-- TIÊU ĐỀ -->

        <section class="page-header">

            <div>

                <h1>Sự kiện</h1>

                <p>
                    Xem và quản lý sự kiện của các câu lạc bộ.
                </p>

            </div>

            <?php if ($laQuanLy): ?>

                <a
                    href="them-su-kien.php?clb_id=<?= $clbId ?>"
                    class="btn btn-primary"
                >
                    + Thêm sự kiện
                </a>

            <?php endif; ?>

        </section>

        <!-- THÔNG BÁO -->

        <?php if (
            is_string($success)
            && isset($successMessages[$success])
        ): ?>

            <div class="alert-success">

                <?= e($successMessages[$success]) ?>

            </div>

        <?php endif; ?>

        <!-- CHƯA THAM GIA CLB -->

        <?php if (!$danhSachClb): ?>

            <div class="empty-state">

                <p>
                    Bạn chưa quản lý hoặc tham gia câu lạc bộ nào.
                </p>

                <a href="index.php" class="btn">
                    Về trang chủ
                </a>

            </div>

        <?php else: ?>

            <!-- CHỌN CÂU LẠC BỘ -->

            <div class="card">

                <form
                    method="GET"
                    action="su-kien.php"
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

            </div>

            <?php if ($clbHienTai): ?>

                <section class="content-section">

                    <!-- THÔNG TIN CLB -->

                    <div class="section-header">

                        <div>

                            <h2>
                                <?= e($clbHienTai['ten_clb']) ?>
                            </h2>

                            <p>

                                Tổng số:

                                <?= count($danhSachSuKien) ?>

                                sự kiện

                            </p>

                            <p>

                                Vai trò của bạn:

                                <span class="badge">

                                    <?= e(
                                        hienThiVaiTro($vaiTroClb)
                                    ) ?>

                                </span>

                            </p>

                            <?php if (!$laQuanLy): ?>

                                <small style="color:#64748b;">

                                    Bạn có quyền xem sự kiện
                                    của câu lạc bộ này.

                                </small>

                            <?php endif; ?>

                        </div>

                    </div>

                    <!-- DANH SÁCH SỰ KIỆN -->

                    <?php if ($danhSachSuKien): ?>

                        <div class="table-wrapper">

                            <table>

                                <thead>

                                    <tr>

                                        <th>Tên sự kiện</th>
                                        <th>Ngày</th>
                                        <th>Thời gian</th>
                                        <th>Địa điểm</th>
                                        <th>Trạng thái</th>

                                        <?php if ($laQuanLy): ?>

                                            <th>Thao tác</th>

                                        <?php endif; ?>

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

                                                <?php

                                                $batDau = $sk['gio_bat_dau']
                                                    ? substr(
                                                        $sk['gio_bat_dau'],
                                                        0,
                                                        5
                                                    )
                                                    : '';

                                                $ketThuc = $sk['gio_ket_thuc']
                                                    ? substr(
                                                        $sk['gio_ket_thuc'],
                                                        0,
                                                        5
                                                    )
                                                    : '';

                                                echo e(
                                                    ($batDau || $ketThuc)

                                                        ? ($batDau ?: '--:--')
                                                            . ' - '
                                                            . ($ketThuc ?: '--:--')

                                                        : 'Chưa cập nhật'
                                                );

                                                ?>

                                            </td>

                                            <td>

                                                <?= e($sk['dia_diem']) ?>

                                            </td>

                                            <!-- TRẠNG THÁI -->

                                            <td>

                                                <span class="badge <?= e(
                                                    lopTrangThaiSuKien($sk['trang_thai'])
                                                ) ?>">

                                                    <?= e(
                                                        tenTrangThaiSuKien($sk['trang_thai'])
                                                    ) ?>

                                                </span>

                                            </td>

                                            <!-- THAO TÁC QUẢN LÝ -->

                                            <?php if ($laQuanLy): ?>

                                                <td>

                                                    <div
                                                        style="
                                                            display:flex;
                                                            align-items:center;
                                                            gap:8px;
                                                            flex-wrap:wrap;
                                                        "
                                                    >

                                                        <a
                                                            href="sua-su-kien.php?id=<?= (int)$sk['id'] ?>&amp;clb_id=<?= $clbId ?>"
                                                            class="btn"
                                                        >
                                                            Sửa
                                                        </a>

                                                        <form
                                                            method="POST"
                                                            action="xoa-su-kien.php"
                                                            style="display:inline;"
                                                            onsubmit="return confirm('Xóa sự kiện này sẽ xóa cả dữ liệu điểm danh liên quan. Bạn chắc chắn muốn tiếp tục?');"
                                                        >

                                                            <input
                                                                type="hidden"
                                                                name="csrf_token"
                                                                value="<?= e($_SESSION['csrf_token']) ?>"
                                                            >

                                                            <input
                                                                type="hidden"
                                                                name="id"
                                                                value="<?= (int)$sk['id'] ?>"
                                                            >

                                                            <input
                                                                type="hidden"
                                                                name="clb_id"
                                                                value="<?= $clbId ?>"
                                                            >

                                                            <button
                                                                type="submit"
                                                                class="btn"
                                                            >
                                                                Xóa
                                                            </button>

                                                        </form>

                                                    </div>

                                                </td>

                                            <?php endif; ?>

                                        </tr>

                                    <?php endforeach; ?>

                                </tbody>

                            </table>

                        </div>

                    <?php else: ?>

                        <div class="empty-state">

                            <p>
                                CLB chưa có sự kiện nào.
                            </p>

                            <?php if ($laQuanLy): ?>

                                <a
                                    href="them-su-kien.php?clb_id=<?= $clbId ?>"
                                    class="btn btn-primary"
                                >
                                    + Tạo sự kiện đầu tiên
                                </a>

                            <?php endif; ?>

                        </div>

                    <?php endif; ?>

                </section>

            <?php endif; ?>

        <?php endif; ?>

    </main>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
