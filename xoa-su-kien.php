
<?php
require_once __DIR__ . '/includes/quan-ly-auth.php';
require_once __DIR__ . '/config/database.php';

$userId = (int) $_SESSION['user_id'];

/* =====================================================
   1. KIỂM TRA PHƯƠNG THỨC GỬI
   ===================================================== */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Chỉ chấp nhận phương thức POST.');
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

$suKienId = filter_var(
    $_POST['id'] ?? null,
    FILTER_VALIDATE_INT
);

$clbId = filter_var(
    $_POST['clb_id'] ?? null,
    FILTER_VALIDATE_INT
);

if (
    !$suKienId ||
    !$clbId ||
    $suKienId <= 0 ||
    $clbId <= 0
) {
    http_response_code(400);
    exit('Thông tin sự kiện không hợp lệ.');
}

/* =====================================================
   4. KIỂM TRA QUYỀN VÀ XÓA SỰ KIỆN
   ===================================================== */

try {

    $pdo->beginTransaction();

    /*
     * Quản trị, chủ nhiệm và phó chủ nhiệm
     * được quyền xóa sự kiện thuộc CLB đang quản lý.
     */

    $stmtQuyen = $pdo->prepare("
        SELECT vai_tro

        FROM tham_gia_clb

        WHERE cau_lac_bo_id = :clb_id
          AND nguoi_dung_id = :user_id
          AND trang_thai = 'hoat_dong'
          AND vai_tro IN (
              'quan_tri',
              'chu_nhiem',
              'pho_chu_nhiem'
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

        exit('Bạn không có quyền xóa sự kiện này.');
    }

    /* Kiểm tra sự kiện thuộc đúng CLB */

    $stmtEvent = $pdo->prepare("
        SELECT
            id,
            ten_su_kien,
            trang_thai

        FROM su_kien

        WHERE id = :id
          AND cau_lac_bo_id = :clb_id

        LIMIT 1
        FOR UPDATE
    ");

    $stmtEvent->execute([
        'id' => $suKienId,
        'clb_id' => $clbId
    ]);

    $suKien = $stmtEvent->fetch();

    if (!$suKien) {

        $pdo->rollBack();

        http_response_code(404);

        exit('Sự kiện không tồn tại trong CLB này.');
    }

    /* =================================================
       5. THỰC HIỆN XÓA SỰ KIỆN
       ================================================= */

    /*
     * Giữ cơ chế xóa hiện tại.
     * Dữ liệu điểm danh liên quan có thể bị xóa
     * theo ràng buộc khóa ngoại ON DELETE CASCADE.
     */

    $stmtDelete = $pdo->prepare("
        DELETE FROM su_kien

        WHERE id = :id
          AND cau_lac_bo_id = :clb_id
    ");

    $stmtDelete->execute([
        'id' => $suKienId,
        'clb_id' => $clbId
    ]);

    if ($stmtDelete->rowCount() !== 1) {

        throw new RuntimeException(
            'Không thể xác nhận việc xóa sự kiện.'
        );
    }

    $pdo->commit();

    header(
        'Location: su-kien.php?clb_id='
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

    exit('Không thể xóa sự kiện. Vui lòng thử lại.');
}
