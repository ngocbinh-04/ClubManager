
<?php
require_once __DIR__ . '/includes/quan-ly-auth.php';
require_once __DIR__ . '/config/database.php';

$userId = (int) $_SESSION['user_id'];

/* =====================================================
   1. KIỂM TRA PHƯƠNG THỨC GỬI
   ===================================================== */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Phương thức không hợp lệ.');
}

/* =====================================================
   2. XÁC THỰC CSRF
   ===================================================== */

$sessionToken = $_SESSION['csrf_token'] ?? '';
$postToken = $_POST['csrf_token'] ?? '';

if (
    !is_string($sessionToken) ||
    !is_string($postToken) ||
    $sessionToken === '' ||
    !hash_equals($sessionToken, $postToken)
) {
    http_response_code(403);
    exit('Phiên biểu mẫu không hợp lệ.');
}

/* =====================================================
   3. KIỂM TRA DỮ LIỆU ĐẦU VÀO
   ===================================================== */

$thamGiaId = filter_var(
    $_POST['tham_gia_id'] ?? null,
    FILTER_VALIDATE_INT
);

$clbId = filter_var(
    $_POST['clb_id'] ?? null,
    FILTER_VALIDATE_INT
);

if (
    !$thamGiaId ||
    !$clbId ||
    $thamGiaId <= 0 ||
    $clbId <= 0
) {
    http_response_code(400);
    exit('Dữ liệu thành viên không hợp lệ.');
}

/* =====================================================
   4. XỬ LÝ CHO THÀNH VIÊN RỜI CLB
   ===================================================== */

try {

    $pdo->beginTransaction();

    /* Kiểm tra và khóa quyền của người thực hiện */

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

    $vaiTroQuanLy = $stmtQuyen->fetchColumn();

    if (!$vaiTroQuanLy) {

        $pdo->rollBack();

        http_response_code(403);
        exit('Bạn không có quyền quản lý CLB này.');
    }

    /* Lấy và khóa bản ghi thành viên */

    $stmtTV = $pdo->prepare("
        SELECT
            id,
            nguoi_dung_id,
            vai_tro,
            trang_thai

        FROM tham_gia_clb

        WHERE id = :tham_gia_id
          AND cau_lac_bo_id = :clb_id

        LIMIT 1
        FOR UPDATE
    ");

    $stmtTV->execute([
        'tham_gia_id' => $thamGiaId,
        'clb_id' => $clbId
    ]);

    $thanhVien = $stmtTV->fetch();

    if (!$thanhVien) {

        $pdo->rollBack();

        http_response_code(404);
        exit('Không tìm thấy thành viên.');
    }

    /* Không được tự cho chính mình rời CLB */

    if ((int)$thanhVien['nguoi_dung_id'] === $userId) {

        $pdo->rollBack();

        http_response_code(403);
        exit('Bạn không thể tự xóa quyền của mình.');
    }

    /* Bảo vệ tài khoản quản trị */

    if ($thanhVien['vai_tro'] === 'quan_tri') {

        $pdo->rollBack();

        http_response_code(403);
        exit('Không thể cho tài khoản quản trị rời CLB.');
    }

    /* Kiểm tra quyền quản lý theo cấp bậc */

    $coQuyenXoa = false;

    /*
     * Quản trị được cho rời:
     * - Chủ nhiệm
     * - Phó chủ nhiệm
     * - Thành viên
     */

    if ($vaiTroQuanLy === 'quan_tri') {

        $coQuyenXoa = in_array(
            $thanhVien['vai_tro'],
            [
                'chu_nhiem',
                'pho_chu_nhiem',
                'thanh_vien'
            ],
            true
        );
    }

    /*
     * Chủ nhiệm chỉ được cho rời:
     * - Phó chủ nhiệm
     * - Thành viên
     */

    if ($vaiTroQuanLy === 'chu_nhiem') {

        $coQuyenXoa = in_array(
            $thanhVien['vai_tro'],
            [
                'pho_chu_nhiem',
                'thanh_vien'
            ],
            true
        );
    }

    if (!$coQuyenXoa) {

        $pdo->rollBack();

        http_response_code(403);
        exit('Bạn không có quyền cho thành viên này rời CLB.');
    }

    /* Thành viên đã rời thì không cần cập nhật */

    if ($thanhVien['trang_thai'] === 'da_roi') {

        $pdo->commit();

        header(
            'Location: thanh-vien.php?clb_id='
            . $clbId
        );

        exit;
    }

    /* =================================================
       5. XÓA MỀM THÀNH VIÊN
       ================================================= */

    /*
     * Không xóa bản ghi khỏi database.
     * Chỉ chuyển trạng thái sang da_roi
     * để giữ lại lịch sử tham gia và điểm danh.
     */

    $stmtUpdate = $pdo->prepare("
        UPDATE tham_gia_clb

        SET trang_thai = 'da_roi'

        WHERE id = :tham_gia_id
          AND cau_lac_bo_id = :clb_id
          AND nguoi_dung_id <> :user_id
          AND vai_tro <> 'quan_tri'
          AND trang_thai <> 'da_roi'
    ");

    $stmtUpdate->execute([
        'tham_gia_id' => $thamGiaId,
        'clb_id' => $clbId,
        'user_id' => $userId
    ]);

    if ($stmtUpdate->rowCount() !== 1) {

        throw new RuntimeException(
            'Không thể xác nhận cập nhật trạng thái thành viên.'
        );
    }

    $pdo->commit();

    header(
        'Location: thanh-vien.php?clb_id='
        . $clbId
        . '&success=xoa'
    );

    exit;

} catch (Throwable $ex) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($ex->getMessage());

    http_response_code(500);

    exit('Không thể cập nhật trạng thái thành viên.');
}
