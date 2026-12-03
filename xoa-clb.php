
<?php
require_once __DIR__ . '/includes/quan-ly-auth.php';
require_once __DIR__ . '/config/database.php';

$userId = (int) $_SESSION['user_id'];

$pageTitle = 'Xác nhận xóa câu lạc bộ';
$activePage = 'clb-quan-tri';

function e($value) {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/*
 * GET dùng để mở trang xác nhận.
 * POST dùng để gửi yêu cầu xóa.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $clbId = filter_var(
        $_POST['clb_id'] ?? null,
        FILTER_VALIDATE_INT
    );

} elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {

    $clbId = filter_var(
        $_GET['id'] ?? null,
        FILTER_VALIDATE_INT
    );

} else {

    http_response_code(405);
    exit('Phương thức không được hỗ trợ.');
}

if ($clbId === false || $clbId <= 0) {
    http_response_code(400);
    exit('Mã câu lạc bộ không hợp lệ.');
}

/* Chỉ người có vai trò quản trị tại CLB mới được xóa */
$stmtClb = $pdo->prepare("
    SELECT
        clb.id,
        clb.ten_clb,
        clb.linh_vuc,
        tg.vai_tro

    FROM cau_lac_bo clb

    INNER JOIN tham_gia_clb tg
        ON clb.id = tg.cau_lac_bo_id

    WHERE clb.id = :clb_id
      AND tg.nguoi_dung_id = :user_id
      AND tg.vai_tro = 'quan_tri'
      AND tg.trang_thai = 'hoat_dong'

    LIMIT 1
");

$stmtClb->execute([
    'clb_id' => $clbId,
    'user_id' => $userId
]);

$clb = $stmtClb->fetch();

if (!$clb) {
    http_response_code(403);
    exit('Bạn không có quyền xóa câu lạc bộ này.');
}

$error = '';

/* Thống kê số dữ liệu có thể bị mất */
$stmtCount = $pdo->prepare("
    SELECT
        (SELECT COUNT(*)
         FROM tham_gia_clb
         WHERE cau_lac_bo_id = :clb_members) AS thanh_vien,

        (SELECT COUNT(*)
         FROM su_kien
         WHERE cau_lac_bo_id = :clb_events) AS su_kien,

        (SELECT COUNT(*)
         FROM thu_chi
         WHERE cau_lac_bo_id = :clb_finance) AS giao_dich,

        (SELECT COUNT(*)
         FROM diem_danh dd
         INNER JOIN su_kien sk
             ON sk.id = dd.su_kien_id
         WHERE sk.cau_lac_bo_id = :clb_attendance) AS diem_danh
");

$stmtCount->execute([
    'clb_members' => $clbId,
    'clb_events' => $clbId,
    'clb_finance' => $clbId,
    'clb_attendance' => $clbId
]);

$soLieu = $stmtCount->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $sessionToken = $_SESSION['csrf_token'] ?? '';
    $postToken = $_POST['csrf_token'] ?? '';
    $tenXacNhan = $_POST['ten_xac_nhan'] ?? '';

    if (
        !is_string($sessionToken) ||
        !is_string($postToken) ||
        $sessionToken === '' ||
        !hash_equals($sessionToken, $postToken)
    ) {

        $error = 'Phiên biểu mẫu không hợp lệ. Hãy tải lại trang.';

    } elseif (
        !is_string($tenXacNhan) ||
        trim($tenXacNhan) !== $clb['ten_clb']
    ) {

        $error = 'Tên CLB xác nhận không chính xác.';

    } else {

        try {

            /* Bắt đầu transaction */
            $pdo->beginTransaction();

            /* Khóa bản ghi phân quyền và kiểm tra lại */
            $stmtQuyen = $pdo->prepare("
                SELECT vai_tro

                FROM tham_gia_clb

                WHERE cau_lac_bo_id = :clb_id
                  AND nguoi_dung_id = :user_id
                  AND vai_tro = 'quan_tri'
                  AND trang_thai = 'hoat_dong'

                LIMIT 1
                FOR UPDATE
            ");

            $stmtQuyen->execute([
                'clb_id' => $clbId,
                'user_id' => $userId
            ]);

            $vaiTro = $stmtQuyen->fetchColumn();

            if ($vaiTro !== 'quan_tri') {

                $pdo->rollBack();

                http_response_code(403);
                exit('Bạn không còn quyền xóa câu lạc bộ này.');
            }

            /* Khóa bản ghi CLB */
            $stmtLock = $pdo->prepare("
                SELECT id, ten_clb

                FROM cau_lac_bo

                WHERE id = :clb_id

                FOR UPDATE
            ");

            $stmtLock->execute([
                'clb_id' => $clbId
            ]);

            $clbLocked = $stmtLock->fetch();

            if (
                !$clbLocked ||
                $clbLocked['ten_clb'] !== trim($tenXacNhan)
            ) {

                throw new RuntimeException(
                    'CLB đã thay đổi hoặc không còn tồn tại.'
                );
            }

            /* Xóa CLB sau khi xác nhận quyền quản trị */
            $stmtDelete = $pdo->prepare("
                DELETE FROM cau_lac_bo

                WHERE id = :clb_id
            ");

            $stmtDelete->execute([
                'clb_id' => $clbId
            ]);

            if ($stmtDelete->rowCount() !== 1) {

                throw new RuntimeException(
                    'Không thể xác nhận việc xóa CLB.'
                );
            }

            $pdo->commit();

            /*
             * Quay về trang chủ vì người dùng có thể
             * không còn quản lý CLB nào sau khi xóa.
             */
            header('Location: index.php?success=xoa');
            exit;

        } catch (Throwable $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($ex->getMessage());

            $error = 'Không thể xóa CLB. Có thể còn dữ liệu liên kết '
                   . 'bị ràng buộc hoặc xảy ra lỗi hệ thống.';
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="app-layout">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <section class="page-header">

            <div>

                <h1>Xác nhận xóa câu lạc bộ</h1>

                <p>
                    Kiểm tra kỹ thông tin trước khi thực hiện.
                </p>

            </div>

        </section>

        <?php if ($error !== ''): ?>

            <div class="alert-error" role="alert">
                <?= e($error) ?>
            </div>

        <?php endif; ?>

        <div class="card">

            <h2><?= e($clb['ten_clb']) ?></h2>

            <p>
                <strong>Lĩnh vực:</strong>
                <?= e($clb['linh_vuc']) ?>
            </p>

            <p>
                <strong>Vai trò của bạn:</strong>

                <span class="badge">
                    Quản trị
                </span>
            </p>

            <div class="alert-error">

                <strong>Cảnh báo:</strong>

                Thao tác xóa CLB không thể hoàn tác bằng giao diện.
                Các dữ liệu liên quan có thể bị xóa theo ràng buộc
                khóa ngoại trong MySQL.

            </div>

            <h3>Dữ liệu hiện đang liên kết với CLB</h3>

            <p>
                Thành viên:
                <strong>
                    <?= (int)$soLieu['thanh_vien'] ?>
                </strong>
            </p>

            <p>
                Sự kiện:
                <strong>
                    <?= (int)$soLieu['su_kien'] ?>
                </strong>
            </p>

            <p>
                Lượt điểm danh:
                <strong>
                    <?= (int)$soLieu['diem_danh'] ?>
                </strong>
            </p>

            <p>
                Giao dịch thu–chi:
                <strong>
                    <?= (int)$soLieu['giao_dich'] ?>
                </strong>
            </p>

            <hr>

            <form method="POST" action="xoa-clb.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_token']) ?>"
                >

                <input
                    type="hidden"
                    name="clb_id"
                    value="<?= $clbId ?>"
                >

                <div class="form-group">

                    <label for="ten_xac_nhan">

                        Nhập chính xác tên câu lạc bộ để xác nhận:

                        <strong>
                            <?= e($clb['ten_clb']) ?>
                        </strong>

                    </label>

                    <input
                        type="text"
                        id="ten_xac_nhan"
                        name="ten_xac_nhan"
                        placeholder="Nhập tên CLB"
                        autocomplete="off"
                        required
                    >

                </div>

                <button
                    type="submit"
                    class="btn btn-danger"
                >
                    Xác nhận xóa vĩnh viễn
                </button>

                <a
                    href="clb-quan-tri.php"
                    class="btn"
                >
                    Hủy và quay lại
                </a>

            </form>

        </div>

    </main>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
