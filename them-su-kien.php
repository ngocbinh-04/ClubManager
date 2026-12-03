
<?php
require_once __DIR__ . '/includes/quan-ly-auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/trang-thai-su-kien.php';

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
   1. BẢO MẬT CSRF
   ===================================================== */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* =====================================================
   2. KIỂM TRA QUYỀN THÊM SỰ KIỆN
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
          'chu_nhiem',
          'pho_chu_nhiem'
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
    exit('Bạn không có quyền thêm sự kiện cho CLB này.');
}

$vaiTroClb = $clb['vai_tro'];

$tenVaiTro = [
    'quan_tri' => 'Quản trị',
    'chu_nhiem' => 'Chủ nhiệm',
    'pho_chu_nhiem' => 'Phó chủ nhiệm'
];

/* =====================================================
   3. KHỞI TẠO DỮ LIỆU
   ===================================================== */

$errors = [];

$data = [
    'ten_su_kien' => '',
    'ngay_to_chuc' => '',
    'gio_bat_dau' => '',
    'gio_ket_thuc' => '',
    'dia_diem' => '',
    'mo_ta' => ''
];

/* =====================================================
   4. HÀM KIỂM TRA DỮ LIỆU
   ===================================================== */

function ngayHopLe($ngay) {

    if (
        !is_string($ngay) ||
        !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $ngay)
    ) {
        return false;
    }

    $dt = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $ngay
    );

    return $dt !== false
        && $dt->format('Y-m-d') === $ngay
        && (int)$dt->format('Y') >= 1000;
}

function gioHopLe($gio) {

    return $gio === '' || (
        is_string($gio)
        && preg_match(
            '/^([01][0-9]|2[0-3]):[0-5][0-9]$/D',
            $gio
        ) === 1
    );
}

/* =====================================================
   5. XỬ LÝ THÊM SỰ KIỆN
   ===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /* Kiểm tra CSRF */

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        $errors[] = 'Biểu mẫu không hợp lệ. Hãy tải lại trang.';
    }

    /* Nhận dữ liệu từ biểu mẫu */

    foreach ($data as $key => $value) {

        $incoming = $_POST[$key] ?? '';

        if (!is_string($incoming)) {

            $errors[] = 'Dữ liệu gửi lên không hợp lệ.';

            $incoming = '';
        }

        $data[$key] = trim($incoming);
    }

    /* Kiểm tra tên sự kiện */

    if (
        $data['ten_su_kien'] === '' ||
        mb_strlen($data['ten_su_kien']) > 150
    ) {
        $errors[] = 'Tên sự kiện phải có từ 1 đến 150 ký tự.';
    }

    /* Kiểm tra ngày tổ chức */

    if (!ngayHopLe($data['ngay_to_chuc'])) {
        $errors[] = 'Ngày tổ chức không hợp lệ.';
    }

    /* Kiểm tra giờ bắt đầu và kết thúc */

    if (
        !gioHopLe($data['gio_bat_dau']) ||
        !gioHopLe($data['gio_ket_thuc'])
    ) {

        $errors[] = 'Giờ bắt đầu hoặc kết thúc không hợp lệ.';

    } else {

        $gioBatDauKiemTra =
            $data['gio_bat_dau'] !== ''
                ? $data['gio_bat_dau']
                : '00:00';

        $gioKetThucKiemTra =
            $data['gio_ket_thuc'] !== ''
                ? $data['gio_ket_thuc']
                : '24:00';

        if ($gioKetThucKiemTra <= $gioBatDauKiemTra) {

            $errors[] = 'Giờ kết thúc phải sau giờ bắt đầu.';
        }
    }

    /* Kiểm tra địa điểm */

    if (mb_strlen($data['dia_diem']) > 200) {
        $errors[] = 'Địa điểm không được vượt quá 200 ký tự.';
    }

    /* =================================================
       6. LƯU SỰ KIỆN VÀ TỰ ĐỘNG CẬP NHẬT TRẠNG THÁI
       ================================================= */

    if (empty($errors)) {

        try {

            $pdo->beginTransaction();

            /* Kiểm tra lại quyền trước khi lưu */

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

            $quyenHienTai = $stmtQuyen->fetchColumn();

            if (!$quyenHienTai) {

                $pdo->rollBack();

                http_response_code(403);

                exit('Bạn không còn quyền thêm sự kiện cho CLB này.');
            }

            /*
             * Không nhận trạng thái từ người dùng.
             * Khởi tạo sự kiện với trạng thái mặc định,
             * sau đó cập nhật tự động theo ngày giờ.
             */

            $stmt = $pdo->prepare("
                INSERT INTO su_kien (
                    cau_lac_bo_id,
                    ten_su_kien,
                    mo_ta,
                    ngay_to_chuc,
                    gio_bat_dau,
                    gio_ket_thuc,
                    dia_diem,
                    trang_thai,
                    nguoi_tao_id
                )

                VALUES (
                    :clb_id,
                    :ten,
                    :mo_ta,
                    :ngay,
                    :gio_bat_dau,
                    :gio_ket_thuc,
                    :dia_diem,
                    'sap_dien_ra',
                    :nguoi_tao_id
                )
            ");

            $stmt->execute([
                'clb_id' => $clbId,

                'ten' => $data['ten_su_kien'],

                'mo_ta' => $data['mo_ta'],

                'ngay' => $data['ngay_to_chuc'],

                'gio_bat_dau' =>
                    $data['gio_bat_dau'] ?: null,

                'gio_ket_thuc' =>
                    $data['gio_ket_thuc'] ?: null,

                'dia_diem' => $data['dia_diem'],

                'nguoi_tao_id' => $userId
            ]);

            /* Tự động xác định trạng thái sự kiện */

            capNhatTrangThaiSuKien(
                $pdo,
                $clbId
            );

            $pdo->commit();

            header(
                'Location: su-kien.php?clb_id='
                . $clbId
                . '&success=them'
            );

            exit;

        } catch (Throwable $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($ex->getMessage());

            $errors[] = 'Không thể thêm sự kiện. Hãy thử lại.';
        }
    }
}

/* =====================================================
   7. THÔNG TIN TRANG
   ===================================================== */

$pageTitle = 'Thêm sự kiện';
$activePage = 'su-kien';

require_once __DIR__ . '/includes/header.php';
?>

<div class="app-layout">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <section class="page-header">

            <div>

                <h1>Thêm sự kiện</h1>

                <p>
                    CLB:

                    <strong>
                        <?= e($clb['ten_clb']) ?>
                    </strong>
                </p>

                <p>
                    Vai trò của bạn:

                    <span class="badge">

                        <?= e($tenVaiTro[$vaiTroClb]) ?>

                    </span>
                </p>

            </div>

            <a
                href="su-kien.php?clb_id=<?= $clbId ?>"
                class="btn"
            >
                Quay lại
            </a>

        </section>

        <?php foreach ($errors as $error): ?>

            <div class="alert-error" role="alert">

                <?= e($error) ?>

            </div>

        <?php endforeach; ?>

        <div class="card">

            <form
                method="POST"
                action="them-su-kien.php?clb_id=<?= $clbId ?>"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_token']) ?>"
                >

                <!-- TÊN SỰ KIỆN -->

                <div class="form-group">

                    <label for="ten_su_kien">
                        Tên sự kiện *
                    </label>

                    <input
                        type="text"
                        id="ten_su_kien"
                        name="ten_su_kien"
                        maxlength="150"
                        value="<?= e($data['ten_su_kien']) ?>"
                        required
                    >

                </div>

                <!-- NGÀY TỔ CHỨC -->

                <div class="form-group">

                    <label for="ngay_to_chuc">
                        Ngày tổ chức *
                    </label>

                    <input
                        type="date"
                        id="ngay_to_chuc"
                        name="ngay_to_chuc"
                        min="1000-01-01"
                        max="9999-12-31"
                        value="<?= e($data['ngay_to_chuc']) ?>"
                        required
                    >

                </div>

                <!-- GIỜ BẮT ĐẦU -->

                <div class="form-group">

                    <label for="gio_bat_dau">
                        Giờ bắt đầu
                    </label>

                    <input
                        type="time"
                        id="gio_bat_dau"
                        name="gio_bat_dau"
                        value="<?= e($data['gio_bat_dau']) ?>"
                    >

                    <small style="color:#64748b;">
                        Nếu để trống, hệ thống sẽ tính
                        từ 00:00 của ngày tổ chức.
                    </small>

                </div>

                <!-- GIỜ KẾT THÚC -->

                <div class="form-group">

                    <label for="gio_ket_thuc">
                        Giờ kết thúc
                    </label>

                    <input
                        type="time"
                        id="gio_ket_thuc"
                        name="gio_ket_thuc"
                        value="<?= e($data['gio_ket_thuc']) ?>"
                    >

                    <small style="color:#64748b;">
                        Nếu để trống, sự kiện được tính
                        là kết thúc vào cuối ngày tổ chức.
                    </small>

                </div>

                <!-- ĐỊA ĐIỂM -->

                <div class="form-group">

                    <label for="dia_diem">
                        Địa điểm
                    </label>

                    <input
                        type="text"
                        id="dia_diem"
                        name="dia_diem"
                        maxlength="200"
                        value="<?= e($data['dia_diem']) ?>"
                    >

                </div>

                <!-- TRẠNG THÁI TỰ ĐỘNG -->

                <div class="form-group">

                    <label>
                        Trạng thái sự kiện
                    </label>

                    <div style="
                        padding:15px;
                        background:#edf8f4;
                        border:1px solid #cce8df;
                        border-radius:8px;
                    ">

                        <strong style="color:#23836b;">
                            Tự động cập nhật
                        </strong>

                        <p style="
                            margin:8px 0;
                            color:#64748b;
                            font-size:14px;
                        ">
                            Hệ thống tự xác định trạng thái
                            dựa trên ngày và giờ tổ chức.
                        </p>

                        <div style="
                            display:flex;
                            flex-wrap:wrap;
                            gap:8px;
                        ">

                            <span class="badge badge-warning">
                                Sắp diễn ra
                            </span>

                            <span class="badge badge-success">
                                Đang diễn ra
                            </span>

                            <span class="badge">
                                Đã kết thúc
                            </span>

                        </div>

                    </div>

                </div>

                <!-- MÔ TẢ -->

                <div class="form-group">

                    <label for="mo_ta">
                        Mô tả
                    </label>

                    <textarea
                        id="mo_ta"
                        name="mo_ta"
                        rows="5"
                    ><?= e($data['mo_ta']) ?></textarea>

                </div>

                <!-- NÚT THAO TÁC -->

                <button
                    type="submit"
                    class="btn btn-primary"
                >
                    Thêm sự kiện
                </button>

                <a
                    href="su-kien.php?clb_id=<?= $clbId ?>"
                    class="btn"
                >
                    Hủy
                </a>

            </form>

        </div>

    </main>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
