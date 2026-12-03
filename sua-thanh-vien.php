
<?php
require_once __DIR__ . '/includes/quan-ly-auth.php';
require_once __DIR__ . '/config/database.php';

$userId = (int) $_SESSION['user_id'];

$thamGiaId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

$clbId = filter_input(
    INPUT_GET,
    'clb_id',
    FILTER_VALIDATE_INT
);

function e($value) {
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

if (
    !$thamGiaId ||
    !$clbId ||
    $thamGiaId <= 0 ||
    $clbId <= 0
) {
    http_response_code(400);
    exit('Thông tin không hợp lệ.');
}

/* =====================================================
   1. BẢO MẬT CSRF
   ===================================================== */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* =====================================================
   2. KIỂM TRA QUYỀN QUẢN LÝ CLB
   ===================================================== */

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
    exit('Bạn không có quyền quản lý câu lạc bộ này.');
}

$vaiTroQuanLy = $clb['vai_tro'];

$laQuanTriClb = $vaiTroQuanLy === 'quan_tri';
$laChuNhiemClb = $vaiTroQuanLy === 'chu_nhiem';

/* =====================================================
   3. LẤY THÔNG TIN THÀNH VIÊN
   ===================================================== */

$stmtTV = $pdo->prepare("
    SELECT
        tg.id,
        tg.nguoi_dung_id,
        tg.vai_tro,
        tg.trang_thai,
        nd.ho_ten,
        nd.ten_dang_nhap,
        nd.email

    FROM tham_gia_clb tg

    INNER JOIN nguoi_dung nd
        ON nd.id = tg.nguoi_dung_id

    WHERE tg.id = :tham_gia_id
      AND tg.cau_lac_bo_id = :clb_id

    LIMIT 1
");

$stmtTV->execute([
    'tham_gia_id' => $thamGiaId,
    'clb_id' => $clbId
]);

$thanhVien = $stmtTV->fetch();

if (!$thanhVien) {
    http_response_code(404);
    exit('Không tìm thấy thành viên trong CLB này.');
}

/* =====================================================
   4. KIỂM TRA QUYỀN CHỈNH SỬA THÀNH VIÊN
   ===================================================== */

function coQuyenSuaThanhVien(
    $vaiTroQuanLy,
    $vaiTroThanhVien,
    $nguoiDungId,
    $userId
) {

    /* Không được tự thay đổi quyền của mình */
    if ((int)$nguoiDungId === (int)$userId) {
        return false;
    }

    /* Bảo vệ tài khoản quản trị */
    if ($vaiTroThanhVien === 'quan_tri') {
        return false;
    }

    /* Quản trị được quản lý các vai trò cấp dưới */
    if ($vaiTroQuanLy === 'quan_tri') {
        return in_array(
            $vaiTroThanhVien,
            [
                'chu_nhiem',
                'pho_chu_nhiem',
                'thanh_vien'
            ],
            true
        );
    }

    /* Chủ nhiệm chỉ quản lý phó chủ nhiệm và thành viên */
    if ($vaiTroQuanLy === 'chu_nhiem') {
        return in_array(
            $vaiTroThanhVien,
            [
                'pho_chu_nhiem',
                'thanh_vien'
            ],
            true
        );
    }

    return false;
}

if (!coQuyenSuaThanhVien(
    $vaiTroQuanLy,
    $thanhVien['vai_tro'],
    $thanhVien['nguoi_dung_id'],
    $userId
)) {
    http_response_code(403);
    exit('Bạn không có quyền chỉnh sửa thành viên này.');
}

/* =====================================================
   5. KHỞI TẠO DỮ LIỆU
   ===================================================== */

$error = '';

$vaiTro = $thanhVien['vai_tro'];
$trangThai = $thanhVien['trang_thai'];

/* Vai trò được phép bổ nhiệm */

if ($laQuanTriClb) {

    $vaiTroHopLe = [
        'chu_nhiem',
        'pho_chu_nhiem',
        'thanh_vien'
    ];

} else {

    $vaiTroHopLe = [
        'pho_chu_nhiem',
        'thanh_vien'
    ];
}

$trangThaiHopLe = [
    'hoat_dong',
    'tam_dung',
    'da_roi'
];

$tenVaiTro = [
    'quan_tri' => 'Quản trị',
    'chu_nhiem' => 'Chủ nhiệm',
    'pho_chu_nhiem' => 'Phó chủ nhiệm',
    'thanh_vien' => 'Thành viên'
];

$tenTrangThai = [
    'hoat_dong' => 'Hoạt động',
    'tam_dung' => 'Tạm dừng',
    'da_roi' => 'Đã rời'
];

/* =====================================================
   6. XỬ LÝ CẬP NHẬT THÀNH VIÊN
   ===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {

        $error = 'Phiên biểu mẫu không hợp lệ. Hãy tải lại trang.';

    } else {

        $vaiTro = $_POST['vai_tro'] ?? '';
        $trangThai = $_POST['trang_thai'] ?? '';

        if (
            !is_string($vaiTro) ||
            !is_string($trangThai) ||
            !in_array($vaiTro, $vaiTroHopLe, true) ||
            !in_array($trangThai, $trangThaiHopLe, true)
        ) {

            $error = 'Vai trò hoặc trạng thái không hợp lệ.';

        } else {

            try {

                $pdo->beginTransaction();

                /* Kiểm tra lại quyền người đang đăng nhập */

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

                    throw new RuntimeException(
                        'Bạn không còn quyền quản lý thành viên.'
                    );
                }

                /* Khóa bản ghi thành viên cần cập nhật */

                $stmtLock = $pdo->prepare("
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

                $stmtLock->execute([
                    'tham_gia_id' => $thamGiaId,
                    'clb_id' => $clbId
                ]);

                $tvHienTai = $stmtLock->fetch();

                if (!$tvHienTai) {

                    throw new RuntimeException(
                        'Thành viên không còn tồn tại.'
                    );
                }

                /* Kiểm tra lại quyền sửa thành viên */

                if (!coQuyenSuaThanhVien(
                    $quyenHienTai,
                    $tvHienTai['vai_tro'],
                    $tvHienTai['nguoi_dung_id'],
                    $userId
                )) {

                    throw new RuntimeException(
                        'Bạn không có quyền chỉnh sửa thành viên này.'
                    );
                }

                /* Kiểm tra vai trò được phép bổ nhiệm */

                $vaiTroDuocCap = $quyenHienTai === 'quan_tri'
                    ? [
                        'chu_nhiem',
                        'pho_chu_nhiem',
                        'thanh_vien'
                    ]
                    : [
                        'pho_chu_nhiem',
                        'thanh_vien'
                    ];

                if (!in_array(
                    $vaiTro,
                    $vaiTroDuocCap,
                    true
                )) {

                    throw new RuntimeException(
                        'Bạn không có quyền bổ nhiệm vai trò này.'
                    );
                }

                /* Không kích hoạt thành viên có tài khoản bị khóa */

                if ($trangThai === 'hoat_dong') {

                    $stmtUser = $pdo->prepare("
                        SELECT id

                        FROM nguoi_dung

                        WHERE id = :nguoi_dung_id
                          AND trang_thai = 'hoat_dong'

                        LIMIT 1
                        FOR UPDATE
                    ");

                    $stmtUser->execute([
                        'nguoi_dung_id' =>
                            $tvHienTai['nguoi_dung_id']
                    ]);

                    if (!$stmtUser->fetchColumn()) {

                        throw new RuntimeException(
                            'Không thể kích hoạt tài khoản đang bị khóa.'
                        );
                    }
                }

                /* Cập nhật thành viên */

                $stmtUpdate = $pdo->prepare("
                    UPDATE tham_gia_clb

                    SET
                        vai_tro = :vai_tro,

                        ngay_tham_gia = CASE
                            WHEN trang_thai = 'da_roi'
                             AND :trang_thai_moi = 'hoat_dong'
                            THEN CURDATE()
                            ELSE ngay_tham_gia
                        END,

                        trang_thai = :trang_thai

                    WHERE id = :tham_gia_id
                      AND cau_lac_bo_id = :clb_id
                      AND nguoi_dung_id <> :user_id
                      AND vai_tro <> 'quan_tri'
                ");

                $stmtUpdate->execute([
                    'vai_tro' => $vaiTro,
                    'trang_thai_moi' => $trangThai,
                    'trang_thai' => $trangThai,
                    'tham_gia_id' => $thamGiaId,
                    'clb_id' => $clbId,
                    'user_id' => $userId
                ]);

                $pdo->commit();

                header(
                    'Location: thanh-vien.php?clb_id='
                    . $clbId
                    . '&success=sua'
                );

                exit;

            } catch (PDOException $ex) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log($ex->getMessage());

                $error = 'Không thể cập nhật. Vui lòng thử lại.';

            } catch (RuntimeException $ex) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $error = $ex->getMessage();
            }
        }
    }
}

/* =====================================================
   7. THÔNG TIN TRANG
   ===================================================== */

$pageTitle = 'Cập nhật thành viên';
$activePage = 'thanh-vien';

require_once __DIR__ . '/includes/header.php';
?>

<div class="app-layout">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <section class="page-header">

            <div>

                <h1>Cập nhật thành viên</h1>

                <p>
                    CLB: <?= e($clb['ten_clb']) ?>

                    —

                    <?= e($thanhVien['ho_ten']) ?>
                </p>

                <p>
                    Vai trò của bạn:

                    <span class="badge">
                        <?= e($tenVaiTro[$vaiTroQuanLy]) ?>
                    </span>
                </p>

            </div>

        </section>

        <?php if ($error !== ''): ?>

            <div class="alert-error" role="alert">

                <?= e($error) ?>

            </div>

        <?php endif; ?>

        <div class="card">

            <p>
                <strong>Họ tên:</strong>
                <?= e($thanhVien['ho_ten']) ?>
            </p>

            <p>
                <strong>Tên đăng nhập:</strong>
                <?= e($thanhVien['ten_dang_nhap']) ?>
            </p>

            <p>
                <strong>Email:</strong>
                <?= e($thanhVien['email']) ?>
            </p>

            <p>
                <strong>Vai trò hiện tại:</strong>

                <span class="badge">

                    <?= e(
                        $tenVaiTro[$thanhVien['vai_tro']]
                    ) ?>

                </span>
            </p>

            <hr>

            <form
                method="POST"
                action="sua-thanh-vien.php?id=<?= $thamGiaId ?>&amp;clb_id=<?= $clbId ?>"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_token']) ?>"
                >

                <div class="form-group">

                    <label for="vai_tro">
                        Vai trò
                    </label>

                    <select
                        name="vai_tro"
                        id="vai_tro"
                        required
                    >

                        <option
                            value="thanh_vien"

                            <?= $vaiTro === 'thanh_vien'
                                ? 'selected'
                                : '' ?>
                        >
                            Thành viên
                        </option>

                        <option
                            value="pho_chu_nhiem"

                            <?= $vaiTro === 'pho_chu_nhiem'
                                ? 'selected'
                                : '' ?>
                        >
                            Phó chủ nhiệm
                        </option>

                        <?php if ($laQuanTriClb): ?>

                            <option
                                value="chu_nhiem"

                                <?= $vaiTro === 'chu_nhiem'
                                    ? 'selected'
                                    : '' ?>
                            >
                                Chủ nhiệm
                            </option>

                        <?php endif; ?>

                    </select>

                    <?php if ($laChuNhiemClb): ?>

                        <small style="color:#64748b;">

                            Chủ nhiệm chỉ được bổ nhiệm
                            phó chủ nhiệm và thành viên.

                        </small>

                    <?php endif; ?>

                </div>

                <div class="form-group">

                    <label for="trang_thai">
                        Trạng thái
                    </label>

                    <select
                        name="trang_thai"
                        id="trang_thai"
                        required
                    >

                        <?php foreach (
                            $trangThaiHopLe as $status
                        ): ?>

                            <option
                                value="<?= e($status) ?>"

                                <?= $trangThai === $status
                                    ? 'selected'
                                    : '' ?>
                            >

                                <?= e($tenTrangThai[$status]) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <button
                    type="submit"
                    class="btn btn-primary"
                >
                    Lưu thay đổi
                </button>

                <a
                    class="btn"
                    href="thanh-vien.php?clb_id=<?= $clbId ?>"
                >
                    Hủy
                </a>

            </form>

        </div>

    </main>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
