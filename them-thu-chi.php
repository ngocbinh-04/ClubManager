
<?php
require_once __DIR__ . '/includes/quan-ly-auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/kiem-tra-thu-chi.php';

$userId = (int) $_SESSION['user_id'];

$clbId = filter_input(
    INPUT_GET,
    'clb_id',
    FILTER_VALIDATE_INT
);

if (!$clbId || $clbId <= 0) {
    http_response_code(400);
    exit('Mã câu lạc bộ không hợp lệ.');
}

/* =====================================================
   1. BẢO MẬT CSRF
   ===================================================== */

taoCsrfThuChi();

/* =====================================================
   2. KIỂM TRA QUYỀN QUẢN LÝ TÀI CHÍNH
   ===================================================== */

/*
 * Chỉ quản trị và chủ nhiệm đang hoạt động
 * tại CLB mới được thêm giao dịch thu - chi.
 */

$stmtClb = $pdo->prepare("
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

$stmtClb->execute([
    'clb_id' => $clbId,
    'user_id' => $userId
]);

$clb = $stmtClb->fetch();

if (!$clb) {

    http_response_code(403);

    exit('Bạn không có quyền quản lý tài chính CLB này.');
}

$vaiTroClb = $clb['vai_tro'];

$tenVaiTroThuChi = [
    'quan_tri' => 'Quản trị',
    'chu_nhiem' => 'Chủ nhiệm'
];

/* =====================================================
   3. KHỞI TẠO DỮ LIỆU
   ===================================================== */

$data = [
    'loai' => 'thu',
    'noi_dung' => '',
    'so_tien' => '',
    'ngay_giao_dich' => date('Y-m-d'),
    'ghi_chu' => ''
];

$errors = [];

/* =====================================================
   4. XỬ LÝ THÊM GIAO DỊCH
   ===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /* Kiểm tra CSRF */

    if (!csrfThuChiHopLe(
        $_POST['csrf_token'] ?? null
    )) {

        $errors[] = 'Phiên biểu mẫu không hợp lệ. Hãy tải lại trang.';
    }

    /* Kiểm tra dữ liệu giao dịch */

    $ketQua = kiemTraGiaoDich($_POST);

    $data = $ketQua['data'];

    $errors = array_merge(
        $errors,
        $ketQua['errors']
    );

    /* Lưu giao dịch nếu dữ liệu hợp lệ */

    if (empty($errors)) {

        try {

            $pdo->beginTransaction();

            /* Kiểm tra lại quyền trước khi lưu giao dịch */

            $stmtQuyen = $pdo->prepare("
                SELECT vai_tro

                FROM tham_gia_clb

                WHERE cau_lac_bo_id = :clb_id
                  AND nguoi_dung_id = :user_id
                  AND trang_thai = 'hoat_dong'
                  AND vai_tro IN (
                      'quan_tri',
                      'chu_nhiem'
                  )

                LIMIT 1
                FOR UPDATE
            ");

            $stmtQuyen->execute([
                'clb_id' => $clbId,
                'user_id' => $userId
            ]);

            $quyenHienTai = $stmtQuyen->fetchColumn();

            if (!$quyenHienTai) {

                $pdo->rollBack();

                http_response_code(403);

                exit(
                    'Bạn không còn quyền quản lý tài chính CLB này.'
                );
            }

            /* Thêm giao dịch thu - chi */

            $stmt = $pdo->prepare("
                INSERT INTO thu_chi (
                    cau_lac_bo_id,
                    loai,
                    noi_dung,
                    so_tien,
                    ngay_giao_dich,
                    nguoi_thuc_hien_id,
                    ghi_chu
                )

                VALUES (
                    :clb_id,
                    :loai,
                    :noi_dung,
                    :so_tien,
                    :ngay_giao_dich,
                    :user_id,
                    :ghi_chu
                )
            ");

            $stmt->execute([
                'clb_id' => $clbId,

                'loai' => $data['loai'],

                'noi_dung' => $data['noi_dung'],

                'so_tien' => $data['so_tien'],

                'ngay_giao_dich' =>
                    $data['ngay_giao_dich'],

                'user_id' => $userId,

                'ghi_chu' => $data['ghi_chu']
            ]);

            $pdo->commit();

            header(
                'Location: thu-chi.php?clb_id='
                . $clbId
                . '&success=them'
            );

            exit;

        } catch (PDOException $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($ex->getMessage());

            $errors[] = 'Không thể lưu giao dịch. Vui lòng thử lại.';
        }
    }
}

/* =====================================================
   5. THÔNG TIN TRANG
   ===================================================== */

$pageTitle = 'Thêm giao dịch';
$activePage = 'thu-chi';
$nutLuu = 'Thêm giao dịch';

require_once __DIR__ . '/includes/header.php';
?>

<div class="app-layout">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <!-- TIÊU ĐỀ -->

        <section class="page-header">

            <div>

                <h1>Thêm giao dịch</h1>

                <p>
                    Câu lạc bộ:

                    <strong>

                        <?= hienThiHTML($clb['ten_clb']) ?>

                    </strong>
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

            <a
                href="thu-chi.php?clb_id=<?= $clbId ?>"
                class="btn"
            >
                Quay lại
            </a>

        </section>

        <!-- THÔNG BÁO LỖI -->

        <?php foreach ($errors as $error): ?>

            <div class="alert-error" role="alert">

                <?= hienThiHTML($error) ?>

            </div>

        <?php endforeach; ?>

        <!-- BIỂU MẪU THÊM GIAO DỊCH -->

        <?php
        require __DIR__ . '/includes/form-thu-chi.php';
        ?>

    </main>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
