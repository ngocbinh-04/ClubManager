<?php
/*
 * CLUBMANAGER - XỬ LÝ YÊU CẦU THAM GIA CLB
 *
 * - Gửi yêu cầu tham gia.
 * - Gửi lại yêu cầu.
 * - Hủy yêu cầu đang chờ duyệt.
 * - Kiểm tra trạng thái thành viên.
 * - Ngăn yêu cầu trùng lặp.
 * - Quản lý phiên bản yêu cầu.
 * - Bảo vệ CSRF.
 * - PDO Prepared Statement.
 * - Transaction và khóa bản ghi.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

$userId = (int) $_SESSION['user_id'];


/* =====================================================
   1. HÀM CHUYỂN HƯỚNG
   ===================================================== */

function chuyenHuongYeuCau(
    string $loai,
    string $noiDung,
    string $trang = 'kham-pha-clb.php'
): void {

    $_SESSION['thong_bao_yeu_cau'] = [
        'loai' => $loai,
        'noi_dung' => $noiDung
    ];

    header('Location: ' . $trang, true, 303);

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

$hanhDong = $_POST['hanh_dong'] ?? '';

$clbId = filter_var(
    $_POST['cau_lac_bo_id'] ?? null,
    FILTER_VALIDATE_INT,
    [
        'options' => [
            'min_range' => 1
        ]
    ]
);

$lyDo = $_POST['ly_do'] ?? '';

$nguon = $_POST['nguon'] ?? '';

$trangQuayLai = $nguon === 'yeu-cau-cua-toi'
    ? 'yeu-cau-cua-toi.php'
    : 'kham-pha-clb.php';


/* =====================================================
   5. KIỂM TRA DỮ LIỆU ĐẦU VÀO
   ===================================================== */

if (!in_array(
    $hanhDong,
    ['gui', 'huy'],
    true
)) {

    chuyenHuongYeuCau(
        'error',
        'Hành động không hợp lệ.',
        $trangQuayLai
    );
}

if ($clbId === false || $clbId === null) {

    chuyenHuongYeuCau(
        'error',
        'Câu lạc bộ không hợp lệ.',
        $trangQuayLai
    );
}

if (!is_string($lyDo)) {

    chuyenHuongYeuCau(
        'error',
        'Nội dung lý do không hợp lệ.',
        $trangQuayLai
    );
}

$lyDo = trim($lyDo);

if (mb_strlen($lyDo, 'UTF-8') > 1000) {

    chuyenHuongYeuCau(
        'error',
        'Lý do tham gia không được vượt quá 1000 ký tự.',
        $trangQuayLai
    );
}


/* =====================================================
   6. BẮT ĐẦU TRANSACTION
   ===================================================== */

try {

    $pdo->beginTransaction();


    /* =============================================
       7. KIỂM TRA TÀI KHOẢN
       ============================================= */

    $stmtNguoiDung = $pdo->prepare("
        SELECT id, trang_thai
        FROM nguoi_dung
        WHERE id = :user_id
        FOR UPDATE
    ");

    $stmtNguoiDung->execute([
        'user_id' => $userId
    ]);

    $nguoiDung = $stmtNguoiDung->fetch();

    if (
        !$nguoiDung ||
        $nguoiDung['trang_thai'] !== 'hoat_dong'
    ) {

        throw new DomainException(
            'Tài khoản không còn hoạt động.'
        );
    }


    /* =============================================
       8. KIỂM TRA CÂU LẠC BỘ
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
            'Câu lạc bộ không tồn tại.'
        );
    }


    /* =============================================
       9. KIỂM TRA TRẠNG THÁI THÀNH VIÊN
       ============================================= */

    $stmtThamGia = $pdo->prepare("
        SELECT
            id,
            vai_tro,
            trang_thai

        FROM tham_gia_clb

        WHERE nguoi_dung_id = :user_id
          AND cau_lac_bo_id = :clb_id

        FOR UPDATE
    ");

    $stmtThamGia->execute([
        'user_id' => $userId,
        'clb_id' => $clbId
    ]);

    $thamGia = $stmtThamGia->fetch();


    /* =============================================
       10. KIỂM TRA YÊU CẦU VÀ PHIÊN BẢN
       ============================================= */

    $stmtYeuCau = $pdo->prepare("
        SELECT
            id,
            trang_thai,
            phien_ban

        FROM yeu_cau_tham_gia_clb

        WHERE nguoi_dung_id = :user_id
          AND cau_lac_bo_id = :clb_id

        FOR UPDATE
    ");

    $stmtYeuCau->execute([
        'user_id' => $userId,
        'clb_id' => $clbId
    ]);

    $yeuCau = $stmtYeuCau->fetch();

    // 0 chi danh cho form gui yeu cau lan dau.
    $phienBanForm = filter_var(
        $_POST['phien_ban'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 0]]
    );
    $phienBanHienTai = $yeuCau ? (int) $yeuCau['phien_ban'] : 0;
    if ($phienBanForm === false || $phienBanForm === null ||
        ($hanhDong === 'huy' && $phienBanForm === 0) ||
        $phienBanForm !== $phienBanHienTai) {
        throw new DomainException(
            'Yêu cầu đã thay đổi hoặc phiên bản không hợp lệ. Vui lòng kiểm tra lại thông tin mới.'
        );
    }



    /* =============================================
       11. XỬ LÝ GỬI YÊU CẦU
       ============================================= */

    if ($hanhDong === 'gui') {

        if ($clb['trang_thai'] !== 'hoat_dong') {

            throw new DomainException(
                'Câu lạc bộ đang tạm dừng hoạt động.'
            );
        }


        /* Không đăng ký nếu đã là thành viên */

        if (
            $thamGia &&
            $thamGia['trang_thai'] === 'hoat_dong'
        ) {

            throw new DomainException(
                'Bạn đã là thành viên của câu lạc bộ này.'
            );
        }


        /* Không tự khôi phục thành viên bị tạm dừng */

        if (
            $thamGia &&
            $thamGia['trang_thai'] === 'tam_dung'
        ) {

            throw new DomainException(
                'Tư cách thành viên đang bị tạm dừng. ' .
                'Vui lòng liên hệ ban chủ nhiệm.'
            );
        }


        /* Không cho gửi yêu cầu trùng lặp */

        if (
            $yeuCau &&
            $yeuCau['trang_thai'] === 'cho_duyet'
        ) {

            throw new DomainException(
                'Bạn đã có yêu cầu đang chờ xét duyệt.'
            );
        }


        /* =========================================
           11.1. GỬI YÊU CẦU LẦN ĐẦU
           ========================================= */

        if (!$yeuCau) {

            $stmtThem = $pdo->prepare("
                INSERT INTO yeu_cau_tham_gia_clb
                (
                    nguoi_dung_id,
                    cau_lac_bo_id,
                    ly_do,
                    trang_thai,
                    phien_ban,
                    ngay_gui
                )

                VALUES
                (
                    :user_id,
                    :clb_id,
                    :ly_do,
                    'cho_duyet',
                    1,
                    NOW()
                )
            ");

            $stmtThem->execute([
                'user_id' => $userId,
                'clb_id' => $clbId,
                'ly_do' => $lyDo !== ''
                    ? $lyDo
                    : null
            ]);

        } else {


            /* =====================================
               11.2. GỬI LẠI YÊU CẦU
               ===================================== */

            if (!in_array(
                $yeuCau['trang_thai'],
                [
                    'tu_choi',
                    'da_huy',
                    'da_duyet'
                ],
                true
            )) {

                throw new DomainException(
                    'Không thể gửi lại yêu cầu này.'
                );
            }


            /*
             * Tăng phiên bản mỗi khi gửi lại.
             * Phiên bản cũ sẽ không còn hợp lệ
             * đối với thao tác xét duyệt.
             */

            $stmtCapNhat = $pdo->prepare("
                UPDATE yeu_cau_tham_gia_clb

                SET
                    ly_do = :ly_do,

                    trang_thai = 'cho_duyet',

                    phien_ban = phien_ban + 1,

                    ngay_gui = NOW(),

                    nguoi_duyet_id = NULL,

                    ngay_duyet = NULL,

                    ghi_chu_duyet = NULL

                WHERE id = :id

                  AND nguoi_dung_id = :user_id

                  AND cau_lac_bo_id = :clb_id

                  AND phien_ban = :phien_ban
            ");

            $stmtCapNhat->execute([

                'ly_do' => $lyDo !== ''
                    ? $lyDo
                    : null,

                'id' => (int) $yeuCau['id'],

                'user_id' => $userId,

                'clb_id' => $clbId,

                'phien_ban' =>
                    (int) $yeuCau['phien_ban']
            ]);

            if ($stmtCapNhat->rowCount() !== 1) {

                throw new DomainException(
                    'Yêu cầu đã thay đổi. ' .
                    'Vui lòng tải lại trang.'
                );
            }
        }


        /* Lưu kết quả */

        $pdo->commit();

        chuyenHuongYeuCau(
            'success',

            'Đã gửi yêu cầu tham gia ' .
            $clb['ten_clb'] .
            '. Vui lòng chờ ban chủ nhiệm xét duyệt.',

            $trangQuayLai
        );
    }


    /* =============================================
       12. XỬ LÝ HỦY YÊU CẦU
       ============================================= */

    if ($hanhDong === 'huy') {

        if (!$yeuCau) {

            throw new DomainException(
                'Không tìm thấy yêu cầu tham gia.'
            );
        }

        if ($yeuCau['trang_thai'] !== 'cho_duyet') {

            throw new DomainException(
                'Chỉ có thể hủy yêu cầu đang chờ duyệt.'
            );
        }


        /* Tăng phiên bản khi hủy yêu cầu */

        $stmtHuy = $pdo->prepare("
            UPDATE yeu_cau_tham_gia_clb

            SET

                trang_thai = 'da_huy',

                phien_ban = phien_ban + 1,

                nguoi_duyet_id = NULL,

                ngay_duyet = NULL,

                ghi_chu_duyet = NULL

            WHERE id = :id

              AND nguoi_dung_id = :user_id

              AND cau_lac_bo_id = :clb_id

              AND trang_thai = 'cho_duyet'

              AND phien_ban = :phien_ban
        ");

        $stmtHuy->execute([

            'id' => (int) $yeuCau['id'],

            'user_id' => $userId,

            'clb_id' => $clbId,

            'phien_ban' =>
                (int) $yeuCau['phien_ban']
        ]);

        if ($stmtHuy->rowCount() !== 1) {

            throw new DomainException(
                'Trạng thái yêu cầu đã thay đổi. ' .
                'Vui lòng tải lại trang.'
            );
        }

        $pdo->commit();

        chuyenHuongYeuCau(
            'success',

            'Đã hủy yêu cầu tham gia ' .
            $clb['ten_clb'] . '.',

            $trangQuayLai
        );
    }

    throw new DomainException(
        'Hành động không được hỗ trợ.'
    );


/* =====================================================
   13. XỬ LÝ LỖI NGHIỆP VỤ
   ===================================================== */

} catch (DomainException $ex) {

    if ($pdo->inTransaction()) {

        $pdo->rollBack();
    }

    chuyenHuongYeuCau(
        'error',
        $ex->getMessage(),
        $trangQuayLai
    );


/* =====================================================
   14. XỬ LÝ LỖI HỆ THỐNG
   ===================================================== */

} catch (Throwable $ex) {

    if ($pdo->inTransaction()) {

        $pdo->rollBack();
    }

    error_log(
        'ClubManager - Yeu cau tham gia: ' .
        $ex->getMessage()
    );

    chuyenHuongYeuCau(
        'error',

        'Không thể xử lý yêu cầu. ' .
        'Vui lòng thử lại sau.',

        $trangQuayLai
    );
}
