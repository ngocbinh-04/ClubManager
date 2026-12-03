
<?php
require_once __DIR__ . '/includes/quan-ly-auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/kiem-tra-thu-chi.php';

$userId = (int) $_SESSION['user_id'];

/* =====================================================
   1. KIỂM TRA PHƯƠNG THỨC GỬI
   ===================================================== */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Chỉ cho phép phương thức POST.');
}

/* =====================================================
   2. XÁC THỰC CSRF
   ===================================================== */

if (!csrfThuChiHopLe(
    $_POST['csrf_token'] ?? null
)) {
    http_response_code(403);
    exit('Phiên biểu mẫu không hợp lệ.');
}

/* =====================================================
   3. KIỂM TRA DỮ LIỆU ĐẦU VÀO
   ===================================================== */

$clbId = filter_var(
    $_POST['clb_id'] ?? null,
    FILTER_VALIDATE_INT
);

$giaoDichId = filter_var(
    $_POST['id'] ?? null,
    FILTER_VALIDATE_INT
);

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
   4. KIỂM TRA QUYỀN VÀ XÓA GIAO DỊCH
   ===================================================== */

try {

    $pdo->beginTransaction();

    /*
     * Chỉ quản trị và chủ nhiệm đang hoạt động
     * tại CLB mới được quyền xóa giao dịch.
     *
     * Không kiểm tra quyền dựa vào người tạo CLB.
     */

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

        exit('Bạn không có quyền xóa giao dịch này.');
    }

    /* =================================================
       5. KIỂM TRA GIAO DỊCH THUỘC ĐÚNG CLB
       ================================================= */

    $stmtCheck = $pdo->prepare("
        SELECT
            id,
            loai,
            noi_dung,
            so_tien

        FROM thu_chi

        WHERE id = :id
          AND cau_lac_bo_id = :clb_id

        LIMIT 1
        FOR UPDATE
    ");

    $stmtCheck->execute([
        'id' => $giaoDichId,
        'clb_id' => $clbId
    ]);

    $giaoDich = $stmtCheck->fetch();

    if (!$giaoDich) {

        $pdo->rollBack();

        http_response_code(404);

        exit('Không tìm thấy giao dịch trong CLB này.');
    }

    /* =================================================
       6. THỰC HIỆN XÓA GIAO DỊCH
       ================================================= */

    /*
     * Giữ nguyên cơ chế xóa giao dịch hiện tại.
     * Tổng thu, tổng chi và số dư sẽ được tính lại
     * khi quay về trang thu-chi.php.
     */

    $stmtDelete = $pdo->prepare("
        DELETE FROM thu_chi

        WHERE id = :id
          AND cau_lac_bo_id = :clb_id
    ");

    $stmtDelete->execute([
        'id' => $giaoDichId,
        'clb_id' => $clbId
    ]);

    /* Xác nhận giao dịch đã được xóa */

    if ($stmtDelete->rowCount() !== 1) {

        throw new RuntimeException(
            'Không thể xác nhận việc xóa giao dịch.'
        );
    }

    /* =================================================
       7. HOÀN TẤT GIAO DỊCH
       ================================================= */

    $pdo->commit();

    header(
        'Location: thu-chi.php?clb_id='
        . $clbId
        . '&success=xoa'
    );

    exit;

/* =====================================================
   8. XỬ LÝ LỖI
   ===================================================== */

} catch (Throwable $ex) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($ex->getMessage());

    http_response_code(500);

    exit(
        'Không thể xóa giao dịch. Vui lòng thử lại.'
    );
}
