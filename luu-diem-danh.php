
<?php
require_once __DIR__ . '/includes/quan-ly-auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/trang-thai-su-kien.php';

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
    exit('Phiên biểu mẫu không hợp lệ. Hãy tải lại trang.');
}

/* =====================================================
   3. KIỂM TRA DỮ LIỆU ĐẦU VÀO
   ===================================================== */

$clbId = filter_var(
    $_POST['clb_id'] ?? null,
    FILTER_VALIDATE_INT
);

$suKienId = filter_var(
    $_POST['su_kien_id'] ?? null,
    FILTER_VALIDATE_INT
);

$trangThai = $_POST['trang_thai'] ?? [];
$ghiChu = $_POST['ghi_chu'] ?? [];

if (
    !$clbId ||
    !$suKienId ||
    $clbId <= 0 ||
    $suKienId <= 0 ||
    !is_array($trangThai) ||
    !is_array($ghiChu) ||
    empty($trangThai)
) {
    http_response_code(400);
    exit('Dữ liệu điểm danh không hợp lệ.');
}

/* =====================================================
   4. KIỂM TRA QUYỀN QUẢN LÝ ĐIỂM DANH
   ===================================================== */

try {

    $pdo->beginTransaction();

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

        exit(
            'Bạn không có quyền điểm danh câu lạc bộ này.'
        );
    }

    /* =================================================
       5. TỰ ĐỘNG CẬP NHẬT TRẠNG THÁI SỰ KIỆN
       ================================================= */

    capNhatTrangThaiSuKien(
        $pdo,
        $clbId
    );

    /* =================================================
       6. KIỂM TRA SỰ KIỆN THUỘC ĐÚNG CLB
       ================================================= */

    $stmtSuKien = $pdo->prepare("
        SELECT
            id,
            ten_su_kien,
            ngay_to_chuc,
            gio_bat_dau,
            gio_ket_thuc,
            trang_thai

        FROM su_kien

        WHERE id = :su_kien_id
          AND cau_lac_bo_id = :clb_id

        LIMIT 1
        FOR UPDATE
    ");

    $stmtSuKien->execute([
        'su_kien_id' => $suKienId,
        'clb_id' => $clbId
    ]);

    $suKien = $stmtSuKien->fetch();

    if (!$suKien) {

        $pdo->rollBack();

        http_response_code(400);

        exit('Sự kiện không thuộc câu lạc bộ đã chọn.');
    }

    /* =================================================
       7. KIỂM TRA TRẠNG THÁI TRƯỚC KHI LƯU
       ================================================= */

    $trangThaiSuKien = $suKien['trang_thai'];

    if ($trangThaiSuKien === 'sap_dien_ra') {

        $pdo->rollBack();

        http_response_code(403);

        exit(
            'Sự kiện chưa bắt đầu. ' .
            'Bạn chưa được phép lưu điểm danh.'
        );
    }

    if ($trangThaiSuKien === 'da_huy') {

        $pdo->rollBack();

        http_response_code(403);

        exit(
            'Sự kiện đã bị hủy. ' .
            'Không thể thay đổi kết quả điểm danh.'
        );
    }

    if (!in_array(
        $trangThaiSuKien,
        [
            'dang_dien_ra',
            'da_ket_thuc'
        ],
        true
    )) {

        $pdo->rollBack();

        http_response_code(403);

        exit(
            'Trạng thái sự kiện không cho phép điểm danh.'
        );
    }

    /* =================================================
       8. XÁC ĐỊNH NGÀY TỔ CHỨC SỰ KIỆN
       ================================================= */

    $ngayToChuc = $suKien['ngay_to_chuc'];

    /* =================================================
       9. LẤY DANH SÁCH THÀNH VIÊN ĐỦ ĐIỀU KIỆN
       ================================================= */

    /*
     * Thành viên phải đáp ứng:
     *
     * 1. Thuộc đúng câu lạc bộ.
     * 2. Đang ở trạng thái hoạt động.
     * 3. Ngày tham gia CLB không được sau
     *    ngày tổ chức sự kiện.
     */

    $stmtThanhVien = $pdo->prepare("
        SELECT nguoi_dung_id

        FROM tham_gia_clb

        WHERE cau_lac_bo_id = :clb_id
          AND trang_thai = 'hoat_dong'
          AND ngay_tham_gia <= :ngay_to_chuc

        FOR UPDATE
    ");

    $stmtThanhVien->execute([
        'clb_id' => $clbId,
        'ngay_to_chuc' => $ngayToChuc
    ]);

    $thanhVienHopLe = array_fill_keys(
        array_map(
            'intval',
            $stmtThanhVien->fetchAll(PDO::FETCH_COLUMN)
        ),
        true
    );

    if (empty($thanhVienHopLe)) {

        throw new RuntimeException(
            'Không có thành viên đủ điều kiện ' .
            'điểm danh cho sự kiện này.'
        );
    }

    /* =================================================
       10. CHUẨN BỊ LỆNH LƯU ĐIỂM DANH
       ================================================= */

    $stmtLuu = $pdo->prepare("
        INSERT INTO diem_danh
        (
            su_kien_id,
            nguoi_dung_id,
            trang_thai,
            ghi_chu
        )

        VALUES
        (
            :su_kien_id,
            :nguoi_dung_id,
            :trang_thai,
            :ghi_chu
        )

        ON DUPLICATE KEY UPDATE
            trang_thai = VALUES(trang_thai),
            ghi_chu = VALUES(ghi_chu),
            thoi_gian_cap_nhat = CURRENT_TIMESTAMP
    ");

    /* =================================================
       11. CHUẨN BỊ LỆNH ĐẶT LẠI ĐIỂM DANH
       ================================================= */

    $stmtXoaDiemDanh = $pdo->prepare("
        DELETE FROM diem_danh

        WHERE su_kien_id = :su_kien_id
          AND nguoi_dung_id = :nguoi_dung_id
    ");

    /* =================================================
       12. KIỂM TRA VÀ LƯU TỪNG THÀNH VIÊN
       ================================================= */

    foreach ($trangThai as $id => $tt) {

        $nguoiDungId = filter_var(
            $id,
            FILTER_VALIDATE_INT
        );

        if (!$nguoiDungId || $nguoiDungId <= 0) {

            throw new RuntimeException(
                'Mã thành viên không hợp lệ.'
            );
        }

        /* Kiểm tra điều kiện tham gia sự kiện */

        if (!isset($thanhVienHopLe[$nguoiDungId])) {

            throw new RuntimeException(
                'Có thành viên không đủ điều kiện điểm danh. ' .
                'Thành viên phải đang hoạt động và đã tham gia ' .
                'CLB trước hoặc đúng ngày tổ chức sự kiện.'
            );
        }

        /* Kiểm tra kiểu dữ liệu trạng thái */

        if (!is_string($tt)) {

            throw new RuntimeException(
                'Trạng thái điểm danh không hợp lệ.'
            );
        }

        /* Kiểm tra giá trị điểm danh */

        if (!in_array(
            $tt,
            [
                '',
                'co_mat',
                'vang'
            ],
            true
        )) {

            throw new RuntimeException(
                'Giá trị điểm danh không hợp lệ.'
            );
        }

        /* =============================================
           13. ĐẶT LẠI TRẠNG THÁI CHƯA ĐIỂM DANH
           ============================================= */

        if ($tt === '') {

            $stmtXoaDiemDanh->execute([
                'su_kien_id' => $suKienId,
                'nguoi_dung_id' => $nguoiDungId
            ]);

            continue;
        }

        /* =============================================
           14. KIỂM TRA GHI CHÚ
           ============================================= */

        $note = $ghiChu[$id] ?? '';

        if (!is_string($note)) {

            throw new RuntimeException(
                'Ghi chú không hợp lệ.'
            );
        }

        $note = trim($note);

        if (mb_strlen($note) > 255) {

            throw new RuntimeException(
                'Ghi chú không được vượt quá 255 ký tự.'
            );
        }

        /* =============================================
           15. LƯU KẾT QUẢ ĐIỂM DANH
           ============================================= */

        $stmtLuu->execute([
            'su_kien_id' => $suKienId,

            'nguoi_dung_id' => $nguoiDungId,

            'trang_thai' => $tt,

            'ghi_chu' => $note
        ]);
    }

    /* =================================================
       16. HOÀN TẤT GIAO DỊCH
       ================================================= */

    $pdo->commit();

    header(
        'Location: diem-danh.php?clb_id='
        . $clbId
        . '&su_kien_id='
        . $suKienId
        . '&success=1'
    );

    exit;

/* =====================================================
   17. XỬ LÝ LỖI
   ===================================================== */

} catch (PDOException $ex) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($ex->getMessage());

    http_response_code(500);

    exit(
        'Không thể lưu điểm danh. Vui lòng thử lại.'
    );

} catch (RuntimeException $ex) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(400);

    exit($ex->getMessage());

} catch (Throwable $ex) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($ex->getMessage());

    http_response_code(500);

    exit('Đã xảy ra lỗi hệ thống.');
}
