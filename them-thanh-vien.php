
<?php
require_once __DIR__ . '/includes/quan-ly-auth.php';
require_once __DIR__ . '/config/database.php';

$userId = (int) $_SESSION['user_id'];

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

if (!$clbId || $clbId <= 0) {
    http_response_code(400);
    exit('Mã câu lạc bộ không hợp lệ.');
}

/* =====================================================
   1. KIỂM TRA QUYỀN THÊM THÀNH VIÊN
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
    exit('Bạn không có quyền thêm thành viên cho CLB này.');
}

$vaiTroQuanLy = $clb['vai_tro'];

$laQuanTriClb = $vaiTroQuanLy === 'quan_tri';
$laChuNhiemClb = $vaiTroQuanLy === 'chu_nhiem';

/* =====================================================
   2. BẢO MẬT CSRF
   ===================================================== */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = '';
$nguoiDungId = 0;
$vaiTro = 'thanh_vien';

/* =====================================================
   3. PHÂN QUYỀN BỔ NHIỆM THÀNH VIÊN
   ===================================================== */

/*
 * Quản trị được bổ nhiệm:
 * - Chủ nhiệm
 * - Phó chủ nhiệm
 * - Thành viên
 *
 * Chủ nhiệm được bổ nhiệm:
 * - Phó chủ nhiệm
 * - Thành viên
 */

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

$tenVaiTro = [
    'quan_tri' => 'Quản trị',
    'chu_nhiem' => 'Chủ nhiệm',
    'pho_chu_nhiem' => 'Phó chủ nhiệm',
    'thanh_vien' => 'Thành viên'
];

/* =====================================================
   4. XỬ LÝ THÊM THÀNH VIÊN
   ===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nguoiDungId = filter_var(
        $_POST['nguoi_dung_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $nguoiDungId = $nguoiDungId ?: 0;

    $vaiTro = $_POST['vai_tro'] ?? 'thanh_vien';

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {

        $error = 'Phiên biểu mẫu không hợp lệ. Hãy tải lại trang.';

    } elseif (
        $nguoiDungId <= 0 ||
        !is_string($vaiTro) ||
        !in_array($vaiTro, $vaiTroHopLe, true)
    ) {

        $error = 'Thông tin thành viên hoặc vai trò không hợp lệ.';

    } elseif ($nguoiDungId === $userId) {

        $error = 'Bạn đã là thành viên của câu lạc bộ này.';

    } else {

        try {

            $pdo->beginTransaction();

            /* Kiểm tra lại quyền của người thực hiện */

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
                    'Bạn không còn quyền thêm thành viên.'
                );
            }

            /* Chủ nhiệm không được bổ nhiệm chủ nhiệm khác */

            if (
                $quyenHienTai === 'chu_nhiem'
                && !in_array(
                    $vaiTro,
                    ['pho_chu_nhiem', 'thanh_vien'],
                    true
                )
            ) {

                throw new RuntimeException(
                    'Bạn không có quyền bổ nhiệm vai trò này.'
                );
            }

            /* Kiểm tra tài khoản có hoạt động không */

            $stmtUser = $pdo->prepare("
                SELECT id

                FROM nguoi_dung

                WHERE id = :id
                  AND trang_thai = 'hoat_dong'

                LIMIT 1
                FOR UPDATE
            ");

            $stmtUser->execute([
                'id' => $nguoiDungId
            ]);

            if (!$stmtUser->fetch()) {

                throw new RuntimeException(
                    'Tài khoản không tồn tại hoặc đã bị khóa.'
                );
            }

            /* Kiểm tra bản ghi tham gia hiện có */

            $stmtCheck = $pdo->prepare("
                SELECT
                    id,
                    vai_tro,
                    trang_thai

                FROM tham_gia_clb

                WHERE nguoi_dung_id = :nguoi_dung_id
                  AND cau_lac_bo_id = :clb_id

                LIMIT 1
                FOR UPDATE
            ");

            $stmtCheck->execute([
                'nguoi_dung_id' => $nguoiDungId,
                'clb_id' => $clbId
            ]);

            $daTonTai = $stmtCheck->fetch();

            if ($daTonTai) {

                if ($daTonTai['trang_thai'] !== 'da_roi') {

                    throw new RuntimeException(
                        'Người dùng này đang thuộc câu lạc bộ.'
                    );
                }

                /* Không được thay đổi bản ghi quản trị */

                if ($daTonTai['vai_tro'] === 'quan_tri') {

                    throw new RuntimeException(
                        'Không thể thay đổi tài khoản quản trị.'
                    );
                }

                /* Chủ nhiệm không được thay đổi chủ nhiệm khác */

                if (
                    $quyenHienTai === 'chu_nhiem'
                    && $daTonTai['vai_tro'] === 'chu_nhiem'
                ) {

                    throw new RuntimeException(
                        'Bạn không có quyền thay đổi tài khoản này.'
                    );
                }

                /* Thành viên cũ: kích hoạt lại */

                $stmtUpdate = $pdo->prepare("
                    UPDATE tham_gia_clb

                    SET
                        vai_tro = :vai_tro,
                        trang_thai = 'hoat_dong',
                        ngay_tham_gia = CURDATE()

                    WHERE id = :id
                      AND cau_lac_bo_id = :clb_id
                      AND trang_thai = 'da_roi'
                ");

                $stmtUpdate->execute([
                    'vai_tro' => $vaiTro,
                    'id' => $daTonTai['id'],
                    'clb_id' => $clbId
                ]);

            } else {

                /* Thành viên mới */

                $stmtInsert = $pdo->prepare("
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
                        :nguoi_dung_id,
                        :clb_id,
                        :vai_tro,
                        CURDATE(),
                        'hoat_dong'
                    )
                ");

                $stmtInsert->execute([
                    'nguoi_dung_id' => $nguoiDungId,
                    'clb_id' => $clbId,
                    'vai_tro' => $vaiTro
                ]);
            }

            $pdo->commit();

            header(
                'Location: thanh-vien.php?clb_id='
                . $clbId
                . '&success=them'
            );

            exit;

        } catch (PDOException $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($ex->getMessage());

            $error = 'Không thể thêm thành viên. Vui lòng thử lại.';

        } catch (RuntimeException $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = $ex->getMessage();
        }
    }
}

/* =====================================================
   5. LẤY DANH SÁCH TÀI KHOẢN CÓ THỂ THÊM
   ===================================================== */

$sqlNguoiDung = "
    SELECT
        nd.id,
        nd.ho_ten,
        nd.ten_dang_nhap,
        nd.email,
        tg.trang_thai AS trang_thai_tham_gia

    FROM nguoi_dung nd

    LEFT JOIN tham_gia_clb tg
        ON tg.nguoi_dung_id = nd.id
       AND tg.cau_lac_bo_id = :clb_id

    WHERE nd.trang_thai = 'hoat_dong'
      AND nd.id <> :user_id

      AND (
          tg.id IS NULL
          OR (
              tg.trang_thai = 'da_roi'
              AND tg.vai_tro <> 'quan_tri'
          )
      )
";

/* Chủ nhiệm không được thêm lại chủ nhiệm khác */

if ($laChuNhiemClb) {

    $sqlNguoiDung .= "
        AND (
            tg.id IS NULL
            OR tg.vai_tro <> 'chu_nhiem'
        )
    ";
}

$sqlNguoiDung .= "
    ORDER BY nd.ho_ten ASC
";

$stmtNguoiDung = $pdo->prepare($sqlNguoiDung);

$stmtNguoiDung->execute([
    'clb_id' => $clbId,
    'user_id' => $userId
]);

$danhSachNguoiDung = $stmtNguoiDung->fetchAll();

/* =====================================================
   6. THÔNG TIN TRANG
   ===================================================== */

$pageTitle = 'Thêm thành viên';
$activePage = 'thanh-vien';

require_once __DIR__ . '/includes/header.php';
?>

<div class="app-layout">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <section class="page-header">

            <div>

                <h1>Thêm thành viên</h1>

                <p>
                    Câu lạc bộ:

                    <strong>
                        <?= e($clb['ten_clb']) ?>
                    </strong>
                </p>

                <p>
                    Vai trò của bạn:

                    <span class="badge">
                        <?= e($tenVaiTro[$vaiTroQuanLy]) ?>
                    </span>
                </p>

            </div>

            <a
                href="thanh-vien.php?clb_id=<?= $clbId ?>"
                class="btn"
            >
                Quay lại
            </a>

        </section>

        <?php if ($error !== ''): ?>

            <div class="alert-error" role="alert">

                <?= e($error) ?>

            </div>

        <?php endif; ?>

        <div class="card">

            <?php if ($danhSachNguoiDung): ?>

                <form
                    method="POST"
                    action="them-thanh-vien.php?clb_id=<?= $clbId ?>"
                >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION['csrf_token']) ?>"
                    >

                    <div class="form-group">

                        <label for="nguoi_dung_id">
                            Chọn tài khoản
                        </label>

                        <select
                            name="nguoi_dung_id"
                            id="nguoi_dung_id"
                            required
                        >

                            <option value="">
                                -- Chọn người dùng --
                            </option>

                            <?php foreach ($danhSachNguoiDung as $nd): ?>

                                <option
                                    value="<?= (int)$nd['id'] ?>"

                                    <?= $nguoiDungId === (int)$nd['id']
                                        ? 'selected'
                                        : '' ?>
                                >

                                    <?= e($nd['ho_ten']) ?>

                                    -

                                    <?= e($nd['ten_dang_nhap']) ?>

                                    <?php if ($nd['email']): ?>

                                        (<?= e($nd['email']) ?>)

                                    <?php endif; ?>

                                    <?php if (
                                        $nd['trang_thai_tham_gia'] === 'da_roi'
                                    ): ?>

                                        - Đã từng tham gia

                                    <?php endif; ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="form-group">

                        <label for="vai_tro">
                            Vai trò trong CLB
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

                    <button
                        type="submit"
                        class="btn btn-primary"
                    >
                        Thêm thành viên
                    </button>

                    <a
                        href="thanh-vien.php?clb_id=<?= $clbId ?>"
                        class="btn"
                    >
                        Hủy
                    </a>

                </form>

            <?php else: ?>

                <div class="empty-state">

                    <p>
                        Không có tài khoản phù hợp để thêm.
                    </p>

                    <a
                        href="thanh-vien.php?clb_id=<?= $clbId ?>"
                        class="btn"
                    >
                        Quay lại
                    </a>

                </div>

            <?php endif; ?>

        </div>

    </main>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
