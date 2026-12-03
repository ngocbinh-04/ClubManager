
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

$giaoDichId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

/* =====================================================
   1. BẢO MẬT CSRF VÀ KIỂM TRA ĐẦU VÀO
   ===================================================== */

taoCsrfThuChi();

if (
    !$clbId ||
    !$giaoDichId ||
    $clbId <= 0 ||
    $giaoDichId <= 0
) {
    http_response_code(400);
    exit('Thông tin giao dịch không hợp lệ.');
}

/* =====================================================
   2. KIỂM TRA QUYỀN QUẢN LÝ TÀI CHÍNH
   ===================================================== */

/*
 * Chỉ quản trị và chủ nhiệm đang hoạt động
 * tại CLB mới được chỉnh sửa giao dịch.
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
   3. LẤY THÔNG TIN GIAO DỊCH
   ===================================================== */

/* Giao dịch phải thuộc đúng CLB */

$stmtGD = $pdo->prepare("
    SELECT *

    FROM thu_chi

    WHERE id = :id
      AND cau_lac_bo_id = :clb_id

    LIMIT 1
");

$stmtGD->execute([
    'id' => $giaoDichId,
    'clb_id' => $clbId
]);

$giaoDich = $stmtGD->fetch();

if (!$giaoDich) {

    http_response_code(404);

    exit('Không tìm thấy giao dịch.');
}

/* =====================================================
   4. KHỞI TẠO DỮ LIỆU
   ===================================================== */

/*
 * MySQL DECIMAL có thể trả về số tiền dạng 100000.00.
 * Bỏ phần thập phân nếu bằng 0 để phù hợp
 * với quy tắc nhập số tiền VND nguyên dương.
 */

$soTienHienTai = preg_replace(
    '/\.0+$/D',
    '',
    (string)$giaoDich['so_tien']
);

$data = [
    'loai' => $giaoDich['loai'],

    'noi_dung' => $giaoDich['noi_dung'],

    'so_tien' => $soTienHienTai,

    'ngay_giao_dich' =>
        $giaoDich['ngay_giao_dich'],

    'ghi_chu' => $giaoDich['ghi_chu'] ?? ''
];

$errors = [];

/* =====================================================
   5. XỬ LÝ CẬP NHẬT GIAO DỊCH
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

    /* Cập nhật nếu dữ liệu hợp lệ */

    if (empty($errors)) {

        try {

            $pdo->beginTransaction();

            /* Kiểm tra lại quyền trước khi cập nhật */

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
                    'Bạn không còn quyền chỉnh sửa giao dịch này.'
                );
            }

            /* Khóa bản ghi giao dịch cần cập nhật */

            $stmtLock = $pdo->prepare("
                SELECT id

                FROM thu_chi

                WHERE id = :id
                  AND cau_lac_bo_id = :clb_id

                LIMIT 1
                FOR UPDATE
            ");

            $stmtLock->execute([
                'id' => $giaoDichId,
                'clb_id' => $clbId
            ]);

            if (!$stmtLock->fetchColumn()) {

                $pdo->rollBack();

                http_response_code(404);

                exit('Giao dịch không còn tồn tại.');
            }

            /* Cập nhật thông tin giao dịch */

            $stmtUpdate = $pdo->prepare("
                UPDATE thu_chi

                SET
                    loai = :loai,
                    noi_dung = :noi_dung,
                    so_tien = :so_tien,
                    ngay_giao_dich = :ngay_giao_dich,
                    ghi_chu = :ghi_chu

                WHERE id = :id
                  AND cau_lac_bo_id = :clb_id
            ");

            $stmtUpdate->execute([
                'loai' => $data['loai'],

                'noi_dung' => $data['noi_dung'],

                'so_tien' => $data['so_tien'],

                'ngay_giao_dich' =>
                    $data['ngay_giao_dich'],

                'ghi_chu' => $data['ghi_chu'],

                'id' => $giaoDichId,

                'clb_id' => $clbId
            ]);

            $pdo->commit();

            header(
                'Location: thu-chi.php?clb_id='
                . $clbId
                . '&success=sua'
            );

            exit;

        } catch (PDOException $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($ex->getMessage());

            $errors[] = 'Không thể cập nhật giao dịch. Vui lòng thử lại.';
        }
    }
}

/* =====================================================
   6. THÔNG TIN TRANG
   ===================================================== */

$pageTitle = 'Sửa giao dịch';
$activePage = 'thu-chi';
$nutLuu = 'Lưu thay đổi';

require_once __DIR__ . '/includes/header.php';
?>

<div class="app-layout">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <!-- TIÊU ĐỀ -->

        <section class="page-header">

            <div>

                <h1>Sửa giao dịch</h1>

                <p>
                    Câu lạc bộ:

                    <strong>

                        <?= hienThiHTML($clb['ten_clb']) ?>

                    </strong>
                </p>

                <p>
                    Đang chỉnh sửa:

                    <strong>

                        <?= hienThiHTML(
                            $giaoDich['noi_dung']
                        ) ?>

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

        <!-- BIỂU MẪU CHỈNH SỬA GIAO DỊCH -->

        <?php
        require __DIR__ . '/includes/form-thu-chi.php';
        ?>

    </main>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
