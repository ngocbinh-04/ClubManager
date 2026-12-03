
<?php
require_once __DIR__ . '/includes/quan-ly-auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/kiem-tra-thu-chi.php';

$userId = (int) $_SESSION['user_id'];

$pageTitle = 'Quản lý Thu - Chi';
$activePage = 'thu-chi';

taoCsrfThuChi();

/* =====================================================
   1. LẤY DANH SÁCH CLB CÓ QUYỀN QUẢN LÝ TÀI CHÍNH
   ===================================================== */

/*
 * Chỉ quản trị và chủ nhiệm được quản lý thu - chi.
 * Không xác định quyền dựa trên người tạo CLB.
 */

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
          'chu_nhiem'
      )

    ORDER BY clb.ten_clb ASC
");

$stmtClb->execute([
    'user_id' => $userId
]);

$danhSachClb = $stmtClb->fetchAll();

if (empty($danhSachClb)) {
    http_response_code(403);
    exit('Bạn không có quyền quản lý thu - chi.');
}

/* =====================================================
   2. XÁC ĐỊNH CÂU LẠC BỘ ĐANG CHỌN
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

    $clbId = (int) $danhSachClb[0]['id'];
}

/* =====================================================
   3. KIỂM TRA QUYỀN QUẢN LÝ TÀI CHÍNH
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
          'chu_nhiem'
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

    exit('Bạn không có quyền quản lý tài chính CLB này.');
}

$vaiTroClb = $clbHienTai['vai_tro'];

$tenVaiTroThuChi = [
    'quan_tri' => 'Quản trị',
    'chu_nhiem' => 'Chủ nhiệm'
];

/* =====================================================
   4. KHỞI TẠO DỮ LIỆU TÀI CHÍNH
   ===================================================== */

$danhSachThuChi = [];

$tongThu = 0;
$tongChi = 0;
$soDu = 0;

/* =====================================================
   5. LẤY DANH SÁCH GIAO DỊCH
   ===================================================== */

if ($clbHienTai) {

    $stmtThuChi = $pdo->prepare("
        SELECT
            tc.id,
            tc.loai,
            tc.noi_dung,
            tc.so_tien,
            tc.ngay_giao_dich,
            tc.ghi_chu,
            nd.ho_ten AS nguoi_thuc_hien

        FROM thu_chi tc

        INNER JOIN nguoi_dung nd
            ON nd.id = tc.nguoi_thuc_hien_id

        WHERE tc.cau_lac_bo_id = :clb_id

        ORDER BY
            tc.ngay_giao_dich DESC,
            tc.id DESC
    ");

    $stmtThuChi->execute([
        'clb_id' => $clbId
    ]);

    $danhSachThuChi = $stmtThuChi->fetchAll();

    /* =================================================
       6. TỔNG HỢP THU - CHI VÀ SỐ DƯ
       ================================================= */

    $stmtTong = $pdo->prepare("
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

    $stmtTong->execute([
        'clb_id' => $clbId
    ]);

    $tong = $stmtTong->fetch();

    $tongThu = (float) ($tong['tong_thu'] ?? 0);

    $tongChi = (float) ($tong['tong_chi'] ?? 0);

    $soDu = (float) ($tong['so_du'] ?? 0);
}

/* =====================================================
   7. THÔNG BÁO
   ===================================================== */

$successMessages = [
    'them' => 'Thêm giao dịch thành công.',
    'sua' => 'Cập nhật giao dịch thành công.',
    'xoa' => 'Xóa giao dịch thành công.'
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

                <h1>Quản lý Thu - Chi</h1>

                <p>
                    Theo dõi tài chính của từng câu lạc bộ.
                </p>

            </div>

            <?php if ($clbHienTai): ?>

                <a
                    href="them-thu-chi.php?clb_id=<?= $clbId ?>"
                    class="btn btn-primary"
                >
                    + Thêm giao dịch
                </a>

            <?php endif; ?>

        </section>

        <!-- THÔNG BÁO -->

        <?php if (
            is_string($success)
            && isset($successMessages[$success])
        ): ?>

            <div class="alert-success">

                <?= hienThiHTML(
                    $successMessages[$success]
                ) ?>

            </div>

        <?php endif; ?>

        <!-- CHỌN CÂU LẠC BỘ -->

        <div class="card">

            <form
                method="GET"
                action="thu-chi.php"
            >

                <div class="form-group">

                    <label for="clb_id">
                        Chọn câu lạc bộ
                    </label>

                    <select
                        id="clb_id"
                        name="clb_id"
                    >

                        <?php foreach ($danhSachClb as $clb): ?>

                            <option
                                value="<?= (int)$clb['id'] ?>"

                                <?= $clbId === (int)$clb['id']
                                    ? 'selected'
                                    : '' ?>
                            >

                                <?= hienThiHTML(
                                    $clb['ten_clb']
                                ) ?>

                                -

                                <?= hienThiHTML(
                                    $tenVaiTroThuChi[
                                        $clb['vai_tro']
                                    ]
                                ) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <button
                    type="submit"
                    class="btn btn-primary"
                >
                    Xem tài chính
                </button>

            </form>

        </div>

        <!-- THỐNG KÊ TÀI CHÍNH -->

        <section class="content-section">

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

                    <p>Số dư quỹ</p>

                </div>

            </div>

        </section>

        <!-- DANH SÁCH GIAO DỊCH -->

        <section class="content-section">

            <div class="section-header">

                <div>

                    <h2>

                        <?= hienThiHTML(
                            $clbHienTai['ten_clb']
                        ) ?>

                    </h2>

                    <p>

                        <?= count($danhSachThuChi) ?>

                        giao dịch

                    </p>

                    <p>

                        Vai trò của bạn:

                        <span class="badge">

                            <?= hienThiHTML(
                                $tenVaiTroThuChi[$vaiTroClb]
                            ) ?>

                        </span>

                    </p>

                </div>

            </div>

            <?php if ($danhSachThuChi): ?>

                <div class="table-wrapper">

                    <table>

                        <thead>

                            <tr>

                                <th>Ngày</th>

                                <th>Loại</th>

                                <th>Nội dung</th>

                                <th>Số tiền</th>

                                <th>Người thực hiện</th>

                                <th>Ghi chú</th>

                                <th>Thao tác</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($danhSachThuChi as $gd): ?>

                                <tr>

                                    <td>

                                        <?= hienThiHTML(
                                            $gd['ngay_giao_dich']
                                        ) ?>

                                    </td>

                                    <td>

                                        <?php if ($gd['loai'] === 'thu'): ?>

                                            <span class="badge badge-success">

                                                Thu

                                            </span>

                                        <?php else: ?>

                                            <span class="badge badge-warning">

                                                Chi

                                            </span>

                                        <?php endif; ?>

                                    </td>

                                    <td>

                                        <?= hienThiHTML(
                                            $gd['noi_dung']
                                        ) ?>

                                    </td>

                                    <td>

                                        <?= number_format(
                                            (float)$gd['so_tien'],
                                            0,
                                            ',',
                                            '.'
                                        ) ?> đ

                                    </td>

                                    <td>

                                        <?= hienThiHTML(
                                            $gd['nguoi_thuc_hien']
                                        ) ?>

                                    </td>

                                    <td>

                                        <?= hienThiHTML(
                                            $gd['ghi_chu']
                                        ) ?>

                                    </td>

                                    <!-- THAO TÁC -->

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
                                                href="sua-thu-chi.php?id=<?= (int)$gd['id'] ?>&amp;clb_id=<?= $clbId ?>"
                                                class="btn"
                                            >

                                                Sửa

                                            </a>

                                            <form
                                                method="POST"
                                                action="xoa-thu-chi.php"
                                                style="display:inline;"
                                                onsubmit="return confirm('Bạn chắc chắn muốn xóa giao dịch này? Số dư quỹ sẽ được tính lại.');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= hienThiHTML($_SESSION['csrf_token']) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="id"
                                                    value="<?= (int)$gd['id'] ?>"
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

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <div class="empty-state">

                    <p>
                        CLB chưa có giao dịch thu chi nào.
                    </p>

                    <a
                        href="them-thu-chi.php?clb_id=<?= $clbId ?>"
                        class="btn btn-primary"
                    >

                        + Thêm giao dịch đầu tiên

                    </a>

                </div>

            <?php endif; ?>

        </section>

    </main>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
