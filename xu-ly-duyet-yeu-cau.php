
<?php
/*
 * CLUBMANAGER - XỬ LÝ XÉT DUYỆT YÊU CẦU
 *
 * Giai đoạn 3.10 - Hoàn thiện bảo mật:
 *
 * - Kiểm tra phương thức POST.
 * - Bảo vệ CSRF.
 * - Kiểm tra quyền xét duyệt theo từng CLB.
 * - Kiểm tra phiên bản yêu cầu.
 * - Ngăn xét duyệt nhầm yêu cầu cũ.
 * - Ngăn xét duyệt nhiều lần.
 * - Tự động thêm thành viên.
 * - Không tự khôi phục quyền quản lý cũ.
 * - Transaction và khóa bản ghi.
 * - Tăng phiên bản sau khi xét duyệt.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

$userId = (int) $_SESSION['user_id'];


/* =====================================================
   1. HÀM CHUYỂN HƯỚNG
   ===================================================== */

function chuyenHuongDuyetYeuCau(
    string $loai,
    string $noiDung,
    int $clbLoc = 0
): void {

    $_SESSION['thong_bao_duyet_yeu_cau'] = [

        'loai' => $loai,

        'noi_dung' => $noiDung
    ];

    $url = 'duyet-yeu-cau.php';

    if ($clbLoc > 0) {

        $url .= '?clb_id=' . $clbLoc;
    }

    header('Location: ' . $url, true, 303);

    exit;
}


/* =====================================================
   2. KIỂM TRA PHƯƠNG THỨC POST
   ===================================================== */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    header('Allow: POST');

    http_response_code(405);

    exit('Phương thức truy cập không hợp lệ.');
}


/* =====================================================
   3. KIỂM TRA CSRF TOKEN
   ===================================================== */

$csrfToken = $_POST['csrf_token'] ?? '';

if (

    !is_string($csrfToken) ||

    empty($_SESSION['csrf_token']) ||

    !is_string($_SESSION['csrf_token']) ||

    !hash_equals(
        $_SESSION['csrf_token'],
        $csrfToken
    )
) {

    http_response_code(403);

    exit(
        'Yêu cầu không hợp lệ. ' .
        'Vui lòng tải lại trang và thử lại.'
    );
}


/* =====================================================
   4. NHẬN DỮ LIỆU TỪ FORM
   ===================================================== */

$yeuCauId = filter_var(

    $_POST['yeu_cau_id'] ?? null,

    FILTER_VALIDATE_INT,

    [
        'options' => [
            'min_range' => 1
        ]
    ]
);


/* Nhận phiên bản yêu cầu */

$phienBan = filter_var(

    $_POST['phien_ban'] ?? null,

    FILTER_VALIDATE_INT,

    [
        'options' => [
            'min_range' => 1
        ]
    ]
);

$hanhDong = $_POST['hanh_dong'] ?? '';

$ghiChu = $_POST['ghi_chu_duyet'] ?? '';

$clbLoc = filter_var(

    $_POST['clb_loc'] ?? 0,

    FILTER_VALIDATE_INT,

    [
        'options' => [
            'min_range' => 0
        ]
    ]
);

if ($clbLoc === false || $clbLoc === null) {

    $clbLoc = 0;
}


/* =====================================================
   5. KIỂM TRA DỮ LIỆU ĐẦU VÀO
   ===================================================== */

if ($yeuCauId === false || $yeuCauId === null) {

    chuyenHuongDuyetYeuCau(

        'error',

        'Mã yêu cầu không hợp lệ.'
    );
}


/* Kiểm tra phiên bản gửi từ form */

if ($phienBan === false || $phienBan === null) {

    chuyenHuongDuyetYeuCau(

        'error',

        'Phiên bản yêu cầu không hợp lệ. ' .
        'Vui lòng tải lại trang xét duyệt.'
    );
}

if (!in_array(
    $hanhDong,
    ['chap_nhan', 'tu_choi'],
    true
)) {

    chuyenHuongDuyetYeuCau(

        'error',

        'Hành động xét duyệt không hợp lệ.'
    );
}

if (!is_string($ghiChu)) {

    chuyenHuongDuyetYeuCau(

        'error',

        'Nội dung ghi chú không hợp lệ.'
    );
}

$ghiChu = trim($ghiChu);

if (mb_strlen($ghiChu, 'UTF-8') > 500) {

    chuyenHuongDuyetYeuCau(

        'error',

        'Ghi chú xét duyệt không được vượt quá 500 ký tự.'
    );
}


/* =====================================================
   6. KIỂM TRA QUYỀN XÉT DUYỆT CƠ BẢN
   ===================================================== */

$stmtQuyen = $pdo->prepare("
    SELECT COUNT(*)

    FROM tham_gia_clb

    WHERE nguoi_dung_id = :user_id

      AND trang_thai = 'hoat_dong'

      AND vai_tro IN (
          'quan_tri',
          'chu_nhiem'
      )
");

$stmtQuyen->execute([
    'user_id' => $userId
]);

if ((int) $stmtQuyen->fetchColumn() === 0) {

    http_response_code(403);

    exit(
        'Bạn không có quyền xét duyệt ' .
        'yêu cầu tham gia câu lạc bộ.'
    );
}


/* =====================================================
   7. XÁC ĐỊNH YÊU CẦU CẦN XỬ LÝ
   ===================================================== */

$stmtThongTin = $pdo->prepare("
    SELECT

        yc.id,

        yc.nguoi_dung_id,

        yc.cau_lac_bo_id

    FROM yeu_cau_tham_gia_clb yc

    INNER JOIN tham_gia_clb ql

        ON ql.cau_lac_bo_id = yc.cau_lac_bo_id

    WHERE yc.id = :yeu_cau_id

      AND ql.nguoi_dung_id = :user_id

      AND ql.trang_thai = 'hoat_dong'

      AND ql.vai_tro IN (
          'quan_tri',
          'chu_nhiem'
      )
");

$stmtThongTin->execute([

    'yeu_cau_id' => $yeuCauId,

    'user_id' => $userId
]);

$thongTinYeuCau = $stmtThongTin->fetch();

if (!$thongTinYeuCau) {

    http_response_code(403);

    exit(
        'Yêu cầu không tồn tại hoặc ' .
        'bạn không có quyền xét duyệt.'
    );
}

$sinhVienId =
    (int) $thongTinYeuCau['nguoi_dung_id'];

$clbId =
    (int) $thongTinYeuCau['cau_lac_bo_id'];


/* =====================================================
   8. KHÔNG CHO PHÉP TỰ XÉT DUYỆT
   ===================================================== */

if ($sinhVienId === $userId) {

    chuyenHuongDuyetYeuCau(

        'error',

        'Không thể tự xét duyệt yêu cầu của chính mình.',

        $clbId
    );
}


/* =====================================================
   9. BẮT ĐẦU TRANSACTION
   ===================================================== */

try {

    $pdo->beginTransaction();


    /* =============================================
       10. KHÓA VÀ KIỂM TRA TÀI KHOẢN
       ============================================= */

    $danhSachUserId = [
        $userId,
        $sinhVienId
    ];

    /*
     * Khóa tài khoản theo thứ tự ID tăng dần
     * nhằm giảm nguy cơ xung đột đồng thời.
     */

    sort($danhSachUserId, SORT_NUMERIC);

    $stmtNguoiDung = $pdo->prepare("
        SELECT

            id,

            ho_ten,

            trang_thai

        FROM nguoi_dung

        WHERE id = :id

        FOR UPDATE
    ");

    $danhSachNguoiDung = [];

    foreach ($danhSachUserId as $idCanKhoa) {

        $stmtNguoiDung->execute([
            'id' => $idCanKhoa
        ]);

        $item = $stmtNguoiDung->fetch();

        if (!$item) {

            throw new DomainException(
                'Tài khoản không còn tồn tại.'
            );
        }

        $danhSachNguoiDung[$idCanKhoa] = $item;

        $stmtNguoiDung->closeCursor();
    }

    $nguoiDuyet =
        $danhSachNguoiDung[$userId];

    $sinhVien =
        $danhSachNguoiDung[$sinhVienId];

    if ($nguoiDuyet['trang_thai'] !== 'hoat_dong') {

        throw new DomainException(
            'Tài khoản xét duyệt không còn hoạt động.'
        );
    }


    /* =============================================
       11. KHÓA VÀ KIỂM TRA CÂU LẠC BỘ
       ============================================= */

    $stmtClb = $pdo->prepare("
        SELECT

            id,

            ten_clb,

            trang_thai

        FROM cau_lac_bo

        WHERE id = :clb_id

        FOR UPDATE
    ");

    $stmtClb->execute([
        'clb_id' => $clbId
    ]);

    $clb = $stmtClb->fetch();

    if (!$clb) {

        throw new DomainException(
            'Câu lạc bộ không còn tồn tại.'
        );
    }


    /* =============================================
       12. KIỂM TRA QUYỀN XÉT DUYỆT THỰC TẾ
       ============================================= */

    $stmtQuyenThucTe = $pdo->prepare("
        SELECT

            id,

            vai_tro,

            trang_thai

        FROM tham_gia_clb

        WHERE nguoi_dung_id = :user_id

          AND cau_lac_bo_id = :clb_id

        FOR UPDATE
    ");

    $stmtQuyenThucTe->execute([

        'user_id' => $userId,

        'clb_id' => $clbId
    ]);

    $quyenThucTe =
        $stmtQuyenThucTe->fetch();

    if (

        !$quyenThucTe ||

        $quyenThucTe['trang_thai']
            !== 'hoat_dong' ||

        !in_array(

            $quyenThucTe['vai_tro'],

            ['quan_tri', 'chu_nhiem'],

            true
        )
    ) {

        $pdo->rollBack();

        http_response_code(403);

        exit(
            'Bạn không có quyền xét duyệt ' .
            'yêu cầu của câu lạc bộ này.'
        );
    }


    /* =============================================
       13. KHÓA TRẠNG THÁI THÀNH VIÊN
       ============================================= */

    $stmtThanhVien = $pdo->prepare("
        SELECT

            id,

            vai_tro,

            trang_thai

        FROM tham_gia_clb

        WHERE nguoi_dung_id = :sinh_vien_id

          AND cau_lac_bo_id = :clb_id

        FOR UPDATE
    ");

    $stmtThanhVien->execute([

        'sinh_vien_id' => $sinhVienId,

        'clb_id' => $clbId
    ]);

    $thanhVien =
        $stmtThanhVien->fetch();


    /* =============================================
       14. KHÓA YÊU CẦU VÀ LẤY PHIÊN BẢN
       ============================================= */

    $stmtYeuCau = $pdo->prepare("
        SELECT

            id,

            nguoi_dung_id,

            cau_lac_bo_id,

            trang_thai,

            phien_ban

        FROM yeu_cau_tham_gia_clb

        WHERE id = :yeu_cau_id

        FOR UPDATE
    ");

    $stmtYeuCau->execute([
        'yeu_cau_id' => $yeuCauId
    ]);

    $yeuCau = $stmtYeuCau->fetch();

    if (

        !$yeuCau ||

        (int) $yeuCau['nguoi_dung_id']
            !== $sinhVienId ||

        (int) $yeuCau['cau_lac_bo_id']
            !== $clbId
    ) {

        throw new DomainException(
            'Thông tin yêu cầu đã thay đổi.'
        );
    }


    /* =================================================
       15. KIỂM TRA PHIÊN BẢN YÊU CẦU
       ================================================= */

    $phienBanHienTai =
        (int) $yeuCau['phien_ban'];

    /*
     * So sánh phiên bản gửi từ form với
     * phiên bản đang được lưu trong MySQL.
     *
     * Nếu khác nhau thì yêu cầu đã thay đổi
     * kể từ thời điểm người duyệt mở trang.
     */

    if ($phienBan !== $phienBanHienTai) {

        throw new DomainException(

            'Yêu cầu này đã thay đổi kể từ khi bạn mở trang. ' .

            'Có thể sinh viên đã hủy, gửi lại ' .

            'hoặc yêu cầu đã được người khác xử lý. ' .

            'Vui lòng kiểm tra lại thông tin mới ' .

            'trước khi xét duyệt.'
        );
    }


    /* Chỉ xử lý yêu cầu đang chờ duyệt */

    if ($yeuCau['trang_thai'] !== 'cho_duyet') {

        throw new DomainException(

            'Yêu cầu này đã được xử lý ' .

            'hoặc đã bị người gửi hủy.'
        );
    }


    /* =================================================
       16. XỬ LÝ CHẤP NHẬN YÊU CẦU
       ================================================= */

    if ($hanhDong === 'chap_nhan') {


        /* Kiểm tra trạng thái CLB */

        if ($clb['trang_thai'] !== 'hoat_dong') {

            throw new DomainException(
                'Câu lạc bộ đang tạm dừng hoạt động.'
            );
        }


        /* Kiểm tra tài khoản sinh viên */

        if ($sinhVien['trang_thai'] !== 'hoat_dong') {

            throw new DomainException(
                'Tài khoản sinh viên không còn hoạt động.'
            );
        }


        /* Không thêm trùng thành viên */

        if (

            $thanhVien &&

            $thanhVien['trang_thai'] === 'hoat_dong'
        ) {

            throw new DomainException(

                'Sinh viên đã là thành viên ' .

                'của câu lạc bộ này.'
            );
        }


        /* Không tự khôi phục thành viên bị tạm dừng */

        if (

            $thanhVien &&

            $thanhVien['trang_thai'] === 'tam_dung'
        ) {

            throw new DomainException(

                'Tư cách thành viên đang bị tạm dừng. ' .

                'Hãy xử lý tại chức năng quản lý thành viên.'
            );
        }


        /* =============================================
           16.1. THÊM THÀNH VIÊN MỚI
           ============================================= */

        if (!$thanhVien) {

            $stmtThemThanhVien = $pdo->prepare("
                INSERT INTO tham_gia_clb
                (
                    nguoi_dung_id,

                    cau_lac_bo_id,

                    vai_tro,

                    ngay_tham_gia,

                    trang_thai
                )

                VALUES
                (
                    :sinh_vien_id,

                    :clb_id,

                    'thanh_vien',

                    CURDATE(),

                    'hoat_dong'
                )
            ");

            $stmtThemThanhVien->execute([

                'sinh_vien_id' => $sinhVienId,

                'clb_id' => $clbId
            ]);


        /* =============================================
           16.2. THÀNH VIÊN ĐÃ RỜI CLB THAM GIA LẠI
           ============================================= */

        } elseif (
            $thanhVien['trang_thai'] === 'da_roi'
        ) {

            /*
             * Không tự động khôi phục vai trò
             * quản trị hoặc chủ nhiệm trước đây.
             */

            $stmtKhoiPhuc = $pdo->prepare("
                UPDATE tham_gia_clb

                SET

                    vai_tro = 'thanh_vien',

                    ngay_tham_gia = CURDATE(),

                    trang_thai = 'hoat_dong'

                WHERE id = :id

                  AND nguoi_dung_id = :sinh_vien_id

                  AND cau_lac_bo_id = :clb_id

                  AND trang_thai = 'da_roi'
            ");

            $stmtKhoiPhuc->execute([

                'id' => (int) $thanhVien['id'],

                'sinh_vien_id' => $sinhVienId,

                'clb_id' => $clbId
            ]);

            if ($stmtKhoiPhuc->rowCount() !== 1) {

                throw new DomainException(
                    'Trạng thái thành viên đã thay đổi.'
                );
            }

        } else {

            throw new DomainException(
                'Không thể thêm sinh viên vào câu lạc bộ.'
            );
        }


        /* =============================================
           16.3. CẬP NHẬT YÊU CẦU ĐÃ DUYỆT
           ============================================= */

        $stmtCapNhat = $pdo->prepare("
            UPDATE yeu_cau_tham_gia_clb

            SET

                trang_thai = 'da_duyet',

                phien_ban = phien_ban + 1,

                nguoi_duyet_id = :nguoi_duyet_id,

                ngay_duyet = NOW(),

                ghi_chu_duyet = :ghi_chu

            WHERE id = :yeu_cau_id

              AND trang_thai = 'cho_duyet'

              AND phien_ban = :phien_ban
        ");

        $stmtCapNhat->execute([

            'nguoi_duyet_id' => $userId,

            'ghi_chu' => $ghiChu !== ''
                ? $ghiChu
                : null,

            'yeu_cau_id' => $yeuCauId,

            'phien_ban' => $phienBan
        ]);

        if ($stmtCapNhat->rowCount() !== 1) {

            throw new DomainException(

                'Yêu cầu đã thay đổi. ' .

                'Vui lòng tải lại trang trước khi xét duyệt.'
            );
        }


        /* =============================================
           16.4. LƯU TOÀN BỘ THAY ĐỔI
           ============================================= */

        $pdo->commit();

        chuyenHuongDuyetYeuCau(

            'success',

            'Đã chấp nhận yêu cầu của ' .

            $sinhVien['ho_ten'] .

            '. Sinh viên đã trở thành thành viên của ' .

            $clb['ten_clb'] . '.',

            $clbId
        );
    }


    /* =================================================
       17. XỬ LÝ TỪ CHỐI YÊU CẦU
       ================================================= */

    if ($hanhDong === 'tu_choi') {

        /*
         * Từ chối chỉ cập nhật bảng yêu cầu.
         * Không thay đổi dữ liệu thành viên.
         */

        $stmtTuChoi = $pdo->prepare("
            UPDATE yeu_cau_tham_gia_clb

            SET

                trang_thai = 'tu_choi',

                phien_ban = phien_ban + 1,

                nguoi_duyet_id = :nguoi_duyet_id,

                ngay_duyet = NOW(),

                ghi_chu_duyet = :ghi_chu

            WHERE id = :yeu_cau_id

              AND trang_thai = 'cho_duyet'

              AND phien_ban = :phien_ban
        ");

        $stmtTuChoi->execute([

            'nguoi_duyet_id' => $userId,

            'ghi_chu' => $ghiChu !== ''
                ? $ghiChu
                : null,

            'yeu_cau_id' => $yeuCauId,

            'phien_ban' => $phienBan
        ]);

        if ($stmtTuChoi->rowCount() !== 1) {

            throw new DomainException(

                'Yêu cầu đã thay đổi. ' .

                'Vui lòng tải lại trang trước khi xét duyệt.'
            );
        }

        $pdo->commit();

        chuyenHuongDuyetYeuCau(

            'success',

            'Đã từ chối yêu cầu tham gia của ' .

            $sinhVien['ho_ten'] . '.',

            $clbId
        );
    }


    throw new DomainException(
        'Hành động xét duyệt không được hỗ trợ.'
    );


/* =====================================================
   18. XỬ LÝ LỖI NGHIỆP VỤ
   ===================================================== */

} catch (DomainException $ex) {

    if ($pdo->inTransaction()) {

        $pdo->rollBack();
    }

    chuyenHuongDuyetYeuCau(

        'error',

        $ex->getMessage(),

        $clbId
    );


/* =====================================================
   19. XỬ LÝ LỖI HỆ THỐNG
   ===================================================== */

} catch (Throwable $ex) {

    if ($pdo->inTransaction()) {

        $pdo->rollBack();
    }

    error_log(

        'ClubManager - Duyet yeu cau: ' .

        $ex->getMessage()
    );

    chuyenHuongDuyetYeuCau(

        'error',

        'Không thể xét duyệt yêu cầu. ' .

        'Vui lòng thử lại sau.',

        $clbId
    );
}
